<?php

namespace Modules\Ecommerce\Services;

use App\Exceptions\ApiException;
use App\Helpers\Helper;
use App\Models\User;
use App\Services\Payments\StripeGateway;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ecommerce\Events\OrderPaymentStatusUpdated;
use Modules\Ecommerce\Models\CartItem;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\OrderItem;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemVariation;
use Modules\Ecommerce\Support\PricingCalculator;

/**
 * Shop checkout.
 *
 * - points: paid in full with points, completed at once.
 * - cash: an unpaid order the shop collects for later.
 * - stripe: the order is saved unpaid first, with one PaymentIntent. It
 *   becomes paid only when Stripe says so, via the app's confirm call or the
 *   webhook, whichever comes first. Stock and points are taken at that moment.
 */
class CheckoutService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly StripeGateway $stripe,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function checkout(User $user, array $data): array
    {
        $method = (string) ($data['payment_method'] ?? '');

        return match ($method) {
            'stripe' => $this->startStripeCheckout($user, $data),
            'points', 'cash' => ['order' => $this->formatOrder($this->placeDirectOrder($user, $method, $data)), 'requires_payment' => false],
            default => throw new ApiException('Choose a payment method.', 422),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function startStripeCheckout(User $user, array $data): array
    {
        if (! $this->stripe->isConfigured()) {
            throw new ApiException('Card payments are temporarily unavailable. Please try again later.', 503);
        }

        return DB::transaction(function () use ($user, $data): array {
            [$items] = $this->resolveCheckoutItems($user, $data);
            $lines = $this->checkAvailability($items);
            $totals = $this->totals($items, $user, (bool) ($data['use_points'] ?? false));

            $order = $this->createOrder($user, 'stripe', $totals, $lines, $data, paid: false);

            if ((float) $totals['total'] <= 0) {
                // Points covered everything, so there is nothing to charge.
                $this->markPaid($order);

                return ['order' => $this->formatOrder($order->fresh()), 'requires_payment' => false];
            }

            $intent = $this->stripe->createPaymentIntent([
                'amount' => (int) round(((float) $totals['total']) * 100),
                'currency' => strtolower((string) config('ecommerce.currency', 'USD')),
                'automatic_payment_methods' => ['enabled' => true],
                'description' => "Race Realm order {$order->uid}",
                'metadata' => [
                    'type' => 'shop_order',
                    'order_uid' => $order->uid,
                    'user_id' => (string) $user->id,
                ],
            ]);

            $order->update(['transaction_id' => $intent->id]);

            return [
                'order' => $this->formatOrder($order->fresh()),
                'requires_payment' => true,
                'client_secret' => $intent->client_secret,
                'payment_intent_id' => $intent->id,
                'publishable_key' => $this->stripe->publishableKey(),
            ];
        });
    }

    /**
     * Called by the app after the payment sheet closes. Stripe is asked
     * directly, so the app cannot mark an order paid on its own.
     *
     * @return array<string, mixed>
     */
    public function confirmPayment(User $user, string $uid): array
    {
        $order = Order::query()->where('uid', $uid)->where('user_id', $user->id)->first();
        if (! $order) {
            throw new ApiException('Order not found.', 404);
        }

        if ($order->payment_status !== 'paid') {
            if ($order->payment_method !== 'stripe' || ! $order->transaction_id) {
                throw new ApiException('This order is not paid by card.', 422);
            }

            $intent = $this->stripe->retrievePaymentIntent($order->transaction_id);
            $expected = (int) round(((float) $order->total) * 100);

            if ($intent->status === 'succeeded' && (int) $intent->amount === $expected) {
                $this->markPaid($order);
            } elseif ($intent->status !== 'processing') {
                throw new ApiException("The payment wasn't completed. You can try again.", 422);
            }
        }

        return $this->formatOrder($order->fresh());
    }

    /**
     * Completes an order once: takes stock and points and clears the bought
     * items from the cart. Safe to call from the confirm call and the webhook
     * at the same time.
     */
    public function markPaid(Order $order): void
    {
        $paid = DB::transaction(function () use ($order): ?Order {
            $order = Order::query()->lockForUpdate()->with('items')->find($order->id);
            if (! $order || $order->payment_status === 'paid') {
                return null;
            }

            foreach ($order->items as $item) {
                $this->takeStock($item->shop_item_id, $item->variation_id, (int) $item->quantity);
            }

            if ($order->points_used > 0 && $order->user_id) {
                $user = User::query()->lockForUpdate()->find($order->user_id);
                $take = min((int) $order->points_used, (int) $user?->points_balance);
                if ($take < $order->points_used) {
                    Log::warning("Order {$order->uid}: only {$take} of {$order->points_used} points were left to deduct.");
                }
                if ($take > 0) {
                    $user->decrement('points_balance', $take);
                }
            }

            $this->removeFromCart($order);

            $order->update([
                'status' => in_array($order->status, ['pending', 'processing'], true) ? 'processing' : $order->status,
                'payment_status' => 'paid',
                'placed_at' => now(),
            ]);

            return $order;
        });

        if ($paid) {
            OrderPaymentStatusUpdated::dispatch($paid->fresh(['user', 'items']), 'unpaid', 'paid');
        }
    }

    /**
     * Stripe webhook events for shop orders (signature already checked).
     */
    public function handleStripeWebhookEvent(mixed $event): void
    {
        $object = $event->data->object ?? null;
        $uid = $object->metadata->order_uid ?? null;
        if (! $uid) {
            return;
        }

        $order = Order::query()->where('uid', $uid)->first();
        if (! $order) {
            return;
        }

        switch ($event->type ?? '') {
            case 'payment_intent.succeeded':
                $expected = (int) round(((float) $order->total) * 100);
                if ((int) ($object->amount ?? 0) === $expected) {
                    $this->markPaid($order);
                } else {
                    Log::error("Stripe webhook: amount mismatch for order {$uid}.");
                }
                break;

            case 'payment_intent.payment_failed':
                Order::query()->whereKey($order->id)->where('payment_status', '!=', 'paid')
                    ->update(['payment_status' => 'failed']);
                break;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function placeDirectOrder(User $user, string $method, array $data): Order
    {
        if ($method === 'points' && ! ecommerce_feature('points_redemption', true)) {
            throw new ApiException('Paying with points is currently turned off.', 422);
        }
        if ($method === 'cash' && ! ecommerce_feature('cash_checkout', true)) {
            throw new ApiException('Cash checkout is currently turned off.', 422);
        }

        return DB::transaction(function () use ($user, $method, $data): Order {
            // Locking the buyer keeps two checkouts from spending the same points.
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            [$items] = $this->resolveCheckoutItems($user, $data);
            $lines = $this->checkAvailability($items);

            if ($method === 'points') {
                foreach ($lines as $line) {
                    if ($line['points_price'] <= 0) {
                        throw new ApiException("\"{$line['name_snapshot']}\" can't be bought with points.", 422);
                    }
                }
                $needed = array_sum(array_map(fn ($l) => $l['points_price'] * $l['quantity'], $lines));
                if ((int) $user->points_balance < $needed) {
                    throw new ApiException("You need {$needed} points and have {$user->points_balance}.", 422);
                }
                $totals = $this->totals($items, $user, false);
                $totals['total'] = '0.00';
                $totals['points_used'] = $needed;
            } else {
                $totals = $this->totals($items, $user, (bool) ($data['use_points'] ?? false));
            }

            $order = $this->createOrder($user, $method, $totals, $lines, $data, paid: false);

            if ($method === 'points') {
                $this->markPaid($order);
            } else {
                // Cash orders reserve the goods straight away.
                foreach ($order->items as $item) {
                    $this->takeStock($item->shop_item_id, $item->variation_id, (int) $item->quantity);
                }
                if ($totals['points_used'] > 0) {
                    $user->decrement('points_balance', $totals['points_used']);
                }
                $this->removeFromCart($order);
            }

            return $order->fresh(['items.product']);
        });
    }

    /**
     * @param  Collection<int, CartItem>  $items
     * @return array{subtotal: string, discount: string, tax: string, shipping: string, point_discount: string, total: string, points_used: int}
     */
    private function totals(Collection $items, User $user, bool $usePoints): array
    {
        $subtotal = PricingCalculator::calculateSubtotal($items);
        $discount = PricingCalculator::calculateDiscount($items);
        $tax = PricingCalculator::calculateTax($items);
        $shipping = PricingCalculator::calculateShipping($items);
        $pointDiscount = $usePoints ? PricingCalculator::calculatePointDiscount($items, $user) : '0.00';

        $pointsUsed = 0;
        if ((float) $pointDiscount > 0) {
            $perDollar = (float) config('ecommerce.points_per_dollar', 10);
            $pointsUsed = min((int) $user->points_balance, (int) ceil(((float) $pointDiscount) * $perDollar));
        }

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'shipping' => $shipping,
            'point_discount' => $pointDiscount,
            'total' => PricingCalculator::calculateGrandTotal($subtotal, $discount, $tax, $shipping, $pointDiscount),
            'points_used' => $pointsUsed,
        ];
    }

    /**
     * Checks every item can still be bought and returns the order lines.
     *
     * @param  Collection<int, CartItem>  $items
     * @return array<int, array<string, mixed>>
     */
    private function checkAvailability(Collection $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            $product = $item->product;
            $variation = $item->variation;

            if (! $product || $product->status !== 'published') {
                throw new ApiException('"'.($product?->name ?? 'An item').'" is no longer available.', 422);
            }

            $available = $this->availableQuantity($product, $variation);
            if ($available !== null && $available < $item->quantity) {
                throw new ApiException($available > 0
                    ? "Only {$available} of \"{$product->name}\" left."
                    : "\"{$product->name}\" is out of stock.", 422);
            }

            $unitPrice = (float) ($variation ? $variation->final_price : $product->final_price);
            $lines[] = [
                'shop_item_id' => $product->id,
                'variation_id' => $variation?->id,
                'name_snapshot' => $product->name.($variation && $variation->attribute_values ? ' ('.implode(', ', $variation->attribute_values).')' : ''),
                'sku_snapshot' => $variation?->sku ?? $product->sku,
                'unit_price' => number_format($unitPrice, 2, '.', ''),
                'points_price' => (int) ($variation ? $variation->points_price : $product->points_price),
                'quantity' => (int) $item->quantity,
                'line_total' => number_format($unitPrice * $item->quantity, 2, '.', ''),
            ];
        }

        return $lines;
    }

    /**
     * How many can be bought: null for unlimited, 0 when out of stock.
     */
    public function availableQuantity(ShopItem $product, ?ShopItemVariation $variation): ?int
    {
        $source = $variation ?? $product;
        if ($source->manage_stock) {
            return max(0, (int) $source->stock_quantity);
        }

        return $source->stock_status === 'out_of_stock' ? 0 : null;
    }

    private function takeStock(?int $productId, ?int $variationId, int $quantity): void
    {
        $row = $variationId
            ? ShopItemVariation::query()->lockForUpdate()->find($variationId)
            : ShopItem::query()->lockForUpdate()->find($productId);

        if (! $row || ! $row->manage_stock) {
            return;
        }

        $left = (int) $row->stock_quantity - $quantity;
        $row->update([
            'stock_quantity' => max(0, $left),
            'stock_status' => $left > 0 ? 'in_stock' : 'out_of_stock',
        ]);

        if ($left < 0) {
            Log::warning("Stock for item {$productId}/{$variationId} went below zero by ".abs($left).'.');
        }
    }

    private function removeFromCart(Order $order): void
    {
        $cart = $this->cartService->getCart($order->user);
        foreach ($order->items as $item) {
            CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('shop_item_id', $item->shop_item_id)
                ->where('variation_id', $item->variation_id)
                ->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $totals
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<string, mixed>  $data
     */
    private function createOrder(User $user, string $method, array $totals, array $lines, array $data, bool $paid): Order
    {
        $order = Order::create([
            'uid' => 'ORD-'.now()->format('Ymd').'-'.strtoupper(Helper::generateUniqueId('orders', 'uid', 6)),
            'user_id' => $user->id,
            'status' => 'pending',
            'payment_method' => $method,
            'payment_status' => $paid ? 'paid' : 'unpaid',
            'subtotal' => $totals['subtotal'],
            'discount_amount' => $totals['discount'],
            'tax_amount' => $totals['tax'],
            'shipping_amount' => $totals['shipping'],
            'total' => $totals['total'],
            'points_used' => $totals['points_used'],
            'shipping_address' => $data['shipping_address'] ?? null,
            'billing_address' => $data['billing_address'] ?? null,
            'note' => $data['notes'] ?? $data['note'] ?? null,
            'placed_at' => now(),
        ]);

        foreach ($lines as $line) {
            OrderItem::create($line + ['order_id' => $order->id]);
        }

        return $order->load('items');
    }

    /**
     * Resolve items for checkout from an sku list ("Buy now") or the cart.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Collection<int, CartItem>}
     */
    private function resolveCheckoutItems(User $user, array $data): array
    {
        $cart = $this->cartService->getCart($user);

        if (empty($data['sku']) || ! is_array($data['sku'])) {
            if ($cart->items->isEmpty()) {
                throw new ApiException('Your cart is empty.', 422);
            }

            return [$cart->items];
        }

        $items = collect();
        foreach ($data['sku'] as $entry) {
            $code = trim((string) ($entry['code'] ?? $entry['sku'] ?? ''));
            if ($code === '') {
                continue;
            }

            $variation = ShopItemVariation::with('product')->where('sku', $code)->first();
            $product = $variation ? $variation->product : ShopItem::query()->where('sku', $code)->first();
            if (! $product) {
                throw new ApiException("We couldn't find the item \"{$code}\".", 422);
            }

            $item = new CartItem([
                'shop_item_id' => $product->id,
                'variation_id' => $variation?->id,
                'quantity' => max(1, (int) ($entry['quantity'] ?? 1)),
                'price_snapshot' => (string) ($variation ? $variation->final_price : $product->final_price),
                'points_snapshot' => (int) ($variation ? $variation->points_price : $product->points_price),
            ]);
            $item->setRelation('product', $product);
            $item->setRelation('variation', $variation);
            $items->push($item);
        }

        if ($items->isEmpty()) {
            throw new ApiException('Choose at least one item.', 422);
        }

        return [$items];
    }

    /**
     * The order as the app shows it.
     *
     * @return array<string, mixed>
     */
    public function formatOrder(Order $order): array
    {
        $order->loadMissing('items.product', 'items.variation');
        $money = fn ($value): string => number_format((float) $value, 2, '.', '');

        return [
            'uid' => $order->uid,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'subtotal' => $money($order->subtotal),
            'discount_amount' => $money($order->discount_amount),
            'tax_amount' => $money($order->tax_amount),
            'shipping_amount' => $money($order->shipping_amount),
            'total' => $money($order->total),
            'points_used' => (int) $order->points_used,
            'shipping_address' => $order->shipping_address,
            'note' => $order->note,
            'placed_at' => ($order->placed_at ?? $order->created_at)?->toIso8601String(),
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'name' => $item->name_snapshot,
                'sku' => $item->sku_snapshot,
                'slug' => $item->product?->slug,
                'unit_price' => $money($item->unit_price),
                'points_price' => (int) $item->points_price,
                'quantity' => (int) $item->quantity,
                'line_total' => $money($item->line_total),
                'image_url' => $item->variation?->image_full_url ?: $item->product?->featured_image_full_url,
            ])->values()->all(),
        ];
    }
}
