<?php

namespace Modules\Ecommerce\Services;

use App\Helpers\Helper;
use App\Models\User;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ecommerce\Models\CartItem;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\OrderItem;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemVariation;
use Modules\Ecommerce\Support\PricingCalculator;
use Stripe\StripeClient;

class CheckoutService
{
    public function __construct(
        private readonly CartService $cartService
    ) {}

    /**
     * Resolve items for checkout from sku list or active user cart.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Collection<int, CartItem>, 1: array<int>}
     */
    private function resolveCheckoutItems(User $user, array $data): array
    {
        $cart = $this->cartService->getCart($user);
        $checkoutItems = collect();
        $cartItemIdsToRemove = [];

        // 1. Resolve items to checkout (from sku payload or from cart)
        if (! empty($data['sku']) && is_array($data['sku'])) {
            foreach ($data['sku'] as $skuEntry) {
                $skuCode = trim((string) ($skuEntry['code'] ?? $skuEntry['sku'] ?? ''));
                $qty = max(1, (int) ($skuEntry['quantity'] ?? 1));

                if ($skuCode === '') {
                    continue;
                }

                // Check if in user's cart
                $matchedCartItem = $cart->items->first(function ($cItem) use ($skuCode) {
                    $code = $cItem->variation ? $cItem->variation->sku : $cItem->product?->sku;

                    return strcasecmp((string) $code, $skuCode) === 0;
                });

                if ($matchedCartItem) {
                    $matchedCartItem->quantity = $qty;
                    $checkoutItems->push($matchedCartItem);
                    $cartItemIdsToRemove[] = $matchedCartItem->id;
                } else {
                    // Resolve from database
                    $variation = ShopItemVariation::with('product.attributes')->where('sku', $skuCode)->first();
                    $product = $variation ? $variation->product : ShopItem::with('attributes')->where('sku', $skuCode)->first();

                    if (! $product) {
                        throw new Exception("Product or variation with SKU '{$skuCode}' not found.");
                    }

                    $tempItem = new CartItem([
                        'shop_item_id' => $product->id,
                        'variation_id' => $variation?->id,
                        'quantity' => $qty,
                        'price_snapshot' => (string) ($variation ? $variation->final_price : $product->final_price),
                        'points_snapshot' => (int) ($variation ? $variation->points_price : $product->points_price),
                    ]);
                    $tempItem->setRelation('product', $product);
                    if ($variation) {
                        $tempItem->setRelation('variation', $variation);
                    }
                    $checkoutItems->push($tempItem);
                }
            }
        } else {
            if ($cart->items->isEmpty()) {
                throw new Exception('Your shopping cart is empty.');
            }
            $checkoutItems = $cart->items;
            $cartItemIdsToRemove = $cart->items->pluck('id')->all();
        }

        if ($checkoutItems->isEmpty()) {
            throw new Exception('No valid items selected for checkout.');
        }

        return [$checkoutItems, $cartItemIdsToRemove];
    }

    /**
     * Initiate Stripe Checkout without creating an Order row in DB.
     * All checkout details are passed inside Stripe metadata.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function initiateStripeCheckout(User $user, array $data): array
    {
        [$checkoutItems, $cartItemIdsToRemove] = $this->resolveCheckoutItems($user, $data);

        $totalPointsNeeded = 0;
        $itemsPayload = [];

        // Validate stock & prepare items payload
        foreach ($checkoutItems as $item) {
            $product = $item->product;
            $variation = $item->variation;

            if (! $product || $product->status !== 'published') {
                throw new Exception("Product '{$product?->name}' is no longer available.");
            }

            $manageStock = $variation ? $variation->manage_stock : $product->manage_stock;
            $stockQty = $variation ? $variation->stock_quantity : $product->stock_quantity;
            $stockStatus = $variation ? $variation->stock_status : $product->stock_status;

            if ($manageStock && $stockQty < $item->quantity) {
                throw new Exception("Insufficient stock for '{$product->name}'. Available: {$stockQty}.");
            }
            if (! $manageStock && $stockStatus === 'out_of_stock') {
                throw new Exception("Item '{$product->name}' is currently out of stock.");
            }

            $unitPrice = (float) ($variation ? $variation->final_price : $product->final_price);
            $pointsPrice = (int) ($variation ? $variation->points_price : $product->points_price);
            $totalPointsNeeded += ($pointsPrice * $item->quantity);

            $itemsPayload[] = [
                'shop_item_id' => $product->id,
                'variation_id' => $variation?->id,
                'name' => $product->name.($variation ? ' ('.implode(', ', $variation->attribute_values ?? []).')' : ''),
                'sku' => $variation?->sku ?? $product->sku,
                'unit_price' => (string) $unitPrice,
                'points_price' => $pointsPrice,
                'quantity' => $item->quantity,
                'line_total' => number_format($unitPrice * $item->quantity, 2, '.', ''),
            ];
        }

        // Compute totals
        $subtotal = PricingCalculator::calculateSubtotal($checkoutItems);
        $discount = PricingCalculator::calculateDiscount($checkoutItems);
        $tax = PricingCalculator::calculateTax($checkoutItems);
        $shipping = PricingCalculator::calculateShipping($checkoutItems);
        $pointDiscount = PricingCalculator::calculatePointDiscount($checkoutItems, $user);
        $grandTotal = PricingCalculator::calculateGrandTotal($subtotal, $discount, $tax, $shipping, $pointDiscount);

        $userPoints = (int) ($user->points_balance ?? $user->points ?? 0);
        $pointsUsed = 0;
        if ((float) $pointDiscount > 0) {
            $pointsPerDollar = (float) config('ecommerce.points_per_dollar', 10);
            $pointsToDeduct = (int) ceil(((float) $pointDiscount) * $pointsPerDollar);
            $pointsToDeduct = min($userPoints, $pointsToDeduct);
            if ($pointsToDeduct > 0) {
                $pointsUsed = $pointsToDeduct;
            }
        }

        $stripeSecret = config('services.stripe.secret') ?? env('STRIPE_SECRET');
        $publishableKey = config('services.stripe.key') ?? env('STRIPE_KEY');

        if (! $stripeSecret) {
            throw new Exception('Stripe is not configured on the server.');
        }

        $checkoutToken = 'CHK-'.now()->format('Ymd').'-'.strtoupper(Helper::generateUniqueId('orders', 'uid', 8));
        $amountInCents = (int) round(((float) $grandTotal) * 100);

        $compactSkus = array_map(function ($it) {
            return [
                'id' => $it['shop_item_id'],
                'vid' => $it['variation_id'],
                'q' => $it['quantity'],
                'p' => $it['unit_price'],
                'pts' => $it['points_price'],
                'sku' => $it['sku'],
                'name' => $it['name'],
            ];
        }, $itemsPayload);

        $metadata = [
            'type' => 'shop_order',
            'checkout_token' => $checkoutToken,
            'user_id' => (string) $user->id,
            'subtotal' => (string) $subtotal,
            'discount_amount' => (string) $discount,
            'tax_amount' => (string) $tax,
            'shipping_amount' => (string) $shipping,
            'total' => (string) $grandTotal,
            'points_used' => (string) $pointsUsed,
            'shipping_address' => json_encode($data['shipping_address'] ?? []),
            'billing_address' => json_encode($data['billing_address'] ?? []),
            'note' => substr((string) ($data['notes'] ?? $data['note'] ?? ''), 0, 500),
            'cart_item_ids' => implode(',', $cartItemIdsToRemove),
            'skus_json' => json_encode($compactSkus),
        ];

        $stripe = new StripeClient($stripeSecret);

        // 1. Create PaymentIntent for Mobile / SDKs
        $paymentIntent = $stripe->paymentIntents->create([
            'amount' => $amountInCents,
            'currency' => 'usd',
            'automatic_payment_methods' => ['enabled' => true],
            'metadata' => $metadata,
            'description' => "Checkout Token #{$checkoutToken}",
        ]);

        // 2. Create Hosted Checkout Session
        $session = $stripe->checkout->sessions->create([
            'line_items' => [[
                'price_data' => [
                    'currency' => 'usd',
                    'product_data' => [
                        'name' => 'Checkout #'.$checkoutToken,
                        'description' => count($itemsPayload).' item(s)',
                    ],
                    'unit_amount' => $amountInCents,
                ],
                'quantity' => 1,
            ]],
            'mode' => 'payment',
            'success_url' => url('/ecommerce/orders'),
            'cancel_url' => url('/ecommerce/orders'),
            'metadata' => $metadata,
            'payment_intent_data' => [
                'metadata' => $metadata,
            ],
        ]);

        return [
            'checkout_token' => $checkoutToken,
            'payment_method' => 'stripe',
            'subtotal' => (string) $subtotal,
            'discount_amount' => (string) $discount,
            'tax_amount' => (string) $tax,
            'shipping_amount' => (string) $shipping,
            'total' => (string) $grandTotal,
            'points_used' => $pointsUsed,
            'client_secret' => $paymentIntent->client_secret,
            'payment_intent_id' => $paymentIntent->id,
            'publishable_key' => $publishableKey,
            'checkout_url' => $session->url,
            'session_id' => $session->id,
            'shipping_address' => $data['shipping_address'] ?? null,
            'billing_address' => $data['billing_address'] ?? null,
            'note' => $data['notes'] ?? $data['note'] ?? null,
            'items' => $itemsPayload,
        ];
    }

    /**
     * Process checkout and create Order inside a DB transaction (for direct methods: cash, points).
     *
     * @param  array<string, mixed>  $data
     */
    public function processCheckout(User $user, array $data): Order
    {
        return DB::transaction(function () use ($user, $data) {
            [$checkoutItems, $cartItemIdsToRemove] = $this->resolveCheckoutItems($user, $data);

            $paymentMethod = $data['payment_method'] ?? 'points';
            if ($paymentMethod === 'points' && ! ecommerce_feature('points_redemption', true)) {
                throw new Exception('Points redemption checkout is currently disabled.');
            }
            if ($paymentMethod === 'cash' && ! ecommerce_feature('cash_checkout', true)) {
                throw new Exception('Cash checkout is currently disabled.');
            }

            $totalPointsNeeded = 0;
            $orderItemsData = [];

            // 2. Validate stock & prepare order items
            foreach ($checkoutItems as $item) {
                $product = $item->product;
                $variation = $item->variation;

                if (! $product || $product->status !== 'published') {
                    throw new Exception("Product '{$product?->name}' is no longer available.");
                }

                // Check Stock
                $manageStock = $variation ? $variation->manage_stock : $product->manage_stock;
                $stockQty = $variation ? $variation->stock_quantity : $product->stock_quantity;
                $stockStatus = $variation ? $variation->stock_status : $product->stock_status;

                if ($manageStock && $stockQty < $item->quantity) {
                    throw new Exception("Insufficient stock for '{$product->name}'. Available: {$stockQty}.");
                }
                if (! $manageStock && $stockStatus === 'out_of_stock') {
                    throw new Exception("Item '{$product->name}' is currently out of stock.");
                }

                $unitPrice = (float) ($variation ? $variation->final_price : $product->final_price);
                $pointsPrice = (int) ($variation ? $variation->points_price : $product->points_price);
                $totalPointsNeeded += ($pointsPrice * $item->quantity);

                $orderItemsData[] = [
                    'shop_item_id' => $product->id,
                    'variation_id' => $variation?->id,
                    'name_snapshot' => $product->name.($variation ? ' ('.implode(', ', $variation->attribute_values ?? []).')' : ''),
                    'sku_snapshot' => $variation?->sku ?? $product->sku,
                    'unit_price' => (string) $unitPrice,
                    'points_price' => $pointsPrice,
                    'quantity' => $item->quantity,
                    'line_total' => number_format($unitPrice * $item->quantity, 2, '.', ''),
                ];

                // Decrement Stock
                if ($manageStock) {
                    if ($variation) {
                        $variation->decrement('stock_quantity', $item->quantity);
                        if ($variation->fresh()->stock_quantity <= 0) {
                            $variation->update(['stock_status' => 'out_of_stock']);
                        }
                    } else {
                        $product->decrement('stock_quantity', $item->quantity);
                        if ($product->fresh()->stock_quantity <= 0) {
                            $product->update(['stock_status' => 'out_of_stock']);
                        }
                    }
                }
            }

            // 3. Compute totals with PricingCalculator
            $subtotal = PricingCalculator::calculateSubtotal($checkoutItems);
            $discount = PricingCalculator::calculateDiscount($checkoutItems);
            $tax = PricingCalculator::calculateTax($checkoutItems);
            $shipping = PricingCalculator::calculateShipping($checkoutItems);
            $pointDiscount = PricingCalculator::calculatePointDiscount($checkoutItems, $user);
            $grandTotal = PricingCalculator::calculateGrandTotal($subtotal, $discount, $tax, $shipping, $pointDiscount);

            // 4. Points Balance & Deduction Check
            $userPoints = (int) ($user->points_balance ?? $user->points ?? 0);
            $pointsUsed = 0;

            if ($paymentMethod === 'points') {
                if ($userPoints < $totalPointsNeeded) {
                    throw new Exception("Insufficient points balance. Required: {$totalPointsNeeded} pts, Available: {$userPoints} pts.");
                }
                $pointsUsed = $totalPointsNeeded;
                $grandTotal = '0.00';
            } else {
                if ((float) $pointDiscount > 0) {
                    $pointsPerDollar = (float) config('ecommerce.points_per_dollar', 10);
                    $pointsToDeduct = (int) ceil(((float) $pointDiscount) * $pointsPerDollar);
                    $pointsToDeduct = min($userPoints, $pointsToDeduct);
                    if ($pointsToDeduct > 0) {
                        $pointsUsed = $pointsToDeduct;
                    }
                }
            }

            // 5. Create Order
            $orderUid = 'ORD-'.now()->format('Ymd').'-'.strtoupper(Helper::generateUniqueId('orders', 'uid', 6));
            $order = Order::create([
                'uid' => $orderUid,
                'user_id' => $user->id,
                'status' => $paymentMethod === 'points' ? 'processing' : 'pending',
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentMethod === 'points' ? 'paid' : 'unpaid',
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'tax_amount' => $tax,
                'shipping_amount' => $shipping,
                'total' => $grandTotal,
                'points_used' => $pointsUsed,
                'promo_code_id' => $data['promo_code_id'] ?? null,
                'shipping_address' => $data['shipping_address'] ?? null,
                'billing_address' => $data['billing_address'] ?? null,
                'note' => $data['notes'] ?? $data['note'] ?? null,
                'placed_at' => now(),
            ]);

            // 6. Create Order Items
            foreach ($orderItemsData as $itemRow) {
                $itemRow['order_id'] = $order->id;
                OrderItem::create($itemRow);
            }

            // Deduct Points
            if ($pointsUsed > 0) {
                if (array_key_exists('points_balance', $user->getAttributes())) {
                    $user->decrement('points_balance', $pointsUsed);
                }
                if (array_key_exists('points', $user->getAttributes())) {
                    $user->decrement('points', $pointsUsed);
                }
            }

            // 7. Remove checked-out items from cart
            if (! empty($cartItemIdsToRemove)) {
                CartItem::whereIn('id', $cartItemIdsToRemove)->delete();
            }

            return $order->fresh(['items.product', 'user']);
        });
    }

    /**
     * Create Stripe PaymentIntent and Checkout Session for an existing order (fallback/legacy).
     *
     * @return array<string, mixed>
     */
    public function createStripePayment(Order $order): array
    {
        $stripeSecret = config('services.stripe.secret') ?? env('STRIPE_SECRET');
        $publishableKey = config('services.stripe.key') ?? env('STRIPE_KEY');

        $result = [
            'client_secret' => null,
            'payment_intent_id' => null,
            'checkout_url' => null,
            'session_id' => null,
            'publishable_key' => $publishableKey,
        ];

        if (! $stripeSecret || (float) $order->total <= 0) {
            return $result;
        }

        try {
            $stripe = new StripeClient($stripeSecret);
            $amountInCents = (int) round(((float) $order->total) * 100);

            // 1. Create PaymentIntent (for mobile SDKs / Elements client_secret)
            $paymentIntent = $stripe->paymentIntents->create([
                'amount' => $amountInCents,
                'currency' => 'usd',
                'automatic_payment_methods' => ['enabled' => true],
                'metadata' => [
                    'order_uid' => (string) $order->uid,
                    'order_id' => (string) $order->id,
                    'user_id' => (string) $order->user_id,
                    'type' => 'shop_order',
                ],
                'description' => "Order #{$order->uid}",
            ]);

            // 2. Create Checkout Session (for web redirection / hosted checkout)
            $session = $stripe->checkout->sessions->create([
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'usd',
                        'product_data' => [
                            'name' => 'Order #'.$order->uid,
                            'description' => 'Payment for Order #'.$order->uid,
                        ],
                        'unit_amount' => $amountInCents,
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                'success_url' => url('/api/v1/orders/'.$order->uid),
                'cancel_url' => url('/api/v1/orders/'.$order->uid),
                'metadata' => [
                    'order_uid' => (string) $order->uid,
                    'order_id' => (string) $order->id,
                    'user_id' => (string) $order->user_id,
                    'type' => 'shop_order',
                ],
                'payment_intent_data' => [
                    'metadata' => [
                        'order_uid' => (string) $order->uid,
                        'order_id' => (string) $order->id,
                        'user_id' => (string) $order->user_id,
                        'type' => 'shop_order',
                    ],
                ],
            ]);

            $result['client_secret'] = $paymentIntent->client_secret;
            $result['payment_intent_id'] = $paymentIntent->id;
            $result['checkout_url'] = $session->url;
            $result['session_id'] = $session->id;
        } catch (Exception $e) {
            Log::error('Stripe Payment Creation Error for Order '.$order->uid.': '.$e->getMessage());
        }

        return $result;
    }

    /**
     * Handle Stripe webhook events for shop orders.
     * Supports both existing order updates and metadata-based order creations.
     */
    public function handleStripeWebhookEvent(mixed $event): void
    {
        $type = $event->type ?? '';
        $dataObject = $event->data->object ?? null;

        if (! $dataObject) {
            return;
        }

        $meta = $dataObject->metadata ?? null;
        if (! $meta) {
            return;
        }

        $checkoutToken = $meta->checkout_token ?? null;
        $skusJson = $meta->skus_json ?? null;

        // 1. Metadata-based order creation (when no Order existed prior to payment)
        if ($checkoutToken && $skusJson) {
            if (in_array($type, ['checkout.session.completed', 'payment_intent.succeeded', 'charge.succeeded'])) {
                $lock = Cache::lock("stripe_checkout_{$checkoutToken}", 20);
                $lock->get(function () use ($dataObject, $checkoutToken, $skusJson, $meta) {
                    $existingOrder = Order::where('checkout_token', $checkoutToken)
                        ->orWhere('note', 'like', "%[Token: {$checkoutToken}]%")
                        ->first();
                    if ($existingOrder) {
                        if ($existingOrder->payment_status !== 'paid') {
                            $existingOrder->update([
                                'status' => in_array($existingOrder->status, ['pending', 'processing']) ? 'processing' : $existingOrder->status,
                                'payment_status' => 'paid',
                                'transaction_id' => $existingOrder->transaction_id ?? $dataObject->id ?? null,
                            ]);
                        }

                        return;
                    }

                    $userId = (int) ($meta->user_id ?? 0);
                    $user = User::find($userId);
                    if (! $user) {
                        Log::error("Stripe Webhook: User {$userId} not found for Token {$checkoutToken}");

                        return;
                    }

                    DB::transaction(function () use ($dataObject, $checkoutToken, $skusJson, $user, $meta) {
                        $items = json_decode($skusJson, true) ?? [];
                        $orderUid = 'ORD-'.now()->format('Ymd').'-'.strtoupper(Helper::generateUniqueId('orders', 'uid', 6));
                        $pointsUsed = (int) ($meta->points_used ?? 0);

                        $rawNote = (string) ($meta->note ?? '');
                        $cleanNote = trim(preg_replace('/\[(Token|Stripe):[^\]]+\]/i', '', $rawNote));

                        $order = Order::create([
                            'uid' => $orderUid,
                            'user_id' => $user->id,
                            'status' => 'processing',
                            'payment_method' => 'stripe',
                            'payment_status' => 'paid',
                            'subtotal' => $meta->subtotal ?? '0.00',
                            'discount_amount' => $meta->discount_amount ?? '0.00',
                            'tax_amount' => $meta->tax_amount ?? '0.00',
                            'shipping_amount' => $meta->shipping_amount ?? '0.00',
                            'total' => $meta->total ?? '0.00',
                            'points_used' => $pointsUsed,
                            'checkout_token' => $checkoutToken,
                            'transaction_id' => $dataObject->id ?? null,
                            'shipping_address' => json_decode($meta->shipping_address ?? '[]', true),
                            'billing_address' => json_decode($meta->billing_address ?? '[]', true),
                            'note' => $cleanNote !== '' ? $cleanNote : null,
                            'placed_at' => now(),
                        ]);

                        // Create Order Items and Decrement Stock
                        foreach ($items as $itemData) {
                            $productId = $itemData['id'] ?? null;
                            $variationId = $itemData['vid'] ?? null;
                            $quantity = (int) ($itemData['q'] ?? 1);
                            $unitPrice = (string) ($itemData['p'] ?? '0.00');
                            $pointsPrice = (int) ($itemData['pts'] ?? 0);
                            $sku = $itemData['sku'] ?? null;
                            $name = $itemData['name'] ?? 'Product';

                            OrderItem::create([
                                'order_id' => $order->id,
                                'shop_item_id' => $productId,
                                'variation_id' => $variationId,
                                'name_snapshot' => $name,
                                'sku_snapshot' => $sku,
                                'unit_price' => $unitPrice,
                                'points_price' => $pointsPrice,
                                'quantity' => $quantity,
                                'line_total' => number_format(((float) $unitPrice) * $quantity, 2, '.', ''),
                            ]);

                            if ($variationId) {
                                $variation = ShopItemVariation::find($variationId);
                                if ($variation && $variation->manage_stock) {
                                    $variation->decrement('stock_quantity', $quantity);
                                    if ($variation->fresh()->stock_quantity <= 0) {
                                        $variation->update(['stock_status' => 'out_of_stock']);
                                    }
                                }
                            } elseif ($productId) {
                                $product = ShopItem::find($productId);
                                if ($product && $product->manage_stock) {
                                    $product->decrement('stock_quantity', $quantity);
                                    if ($product->fresh()->stock_quantity <= 0) {
                                        $product->update(['stock_status' => 'out_of_stock']);
                                    }
                                }
                            }
                        }

                        // Deduct points
                        if ($pointsUsed > 0) {
                            if (array_key_exists('points_balance', $user->getAttributes())) {
                                $user->decrement('points_balance', $pointsUsed);
                            }
                            if (array_key_exists('points', $user->getAttributes())) {
                                $user->decrement('points', $pointsUsed);
                            }
                        }

                        // Clear checked-out items from cart
                        $cartItemIds = $meta->cart_item_ids ?? '';
                        if ($cartItemIds) {
                            $ids = array_filter(explode(',', $cartItemIds));
                            if (! empty($ids)) {
                                CartItem::whereIn('id', $ids)->delete();
                            }
                        }

                        Log::info("Order {$order->uid} created successfully via Stripe metadata webhook for user {$user->id}");
                    });
                });
            }

            return;
        }

        // 2. Legacy / Existing order status update
        $orderUid = $meta->order_uid ?? null;
        $orderId = $meta->order_id ?? null;

        $order = null;
        if ($orderUid) {
            $order = Order::where('uid', $orderUid)->first();
        } elseif ($orderId) {
            $order = Order::find($orderId);
        }

        if (! $order) {
            return;
        }

        $lockKey = $orderUid ? "stripe_order_{$orderUid}" : "stripe_order_id_{$orderId}";
        $lock = Cache::lock($lockKey, 20);
        $lock->get(function () use ($order, $type) {
            $order->refresh();

            switch ($type) {
                case 'checkout.session.completed':
                case 'payment_intent.succeeded':
                case 'charge.succeeded':
                    if ($order->payment_status !== 'paid') {
                        if ($order->points_used > 0 && $order->user) {
                            $user = $order->user;
                            if (array_key_exists('points_balance', $user->getAttributes())) {
                                $user->decrement('points_balance', $order->points_used);
                            }
                            if (array_key_exists('points', $user->getAttributes())) {
                                $user->decrement('points', $order->points_used);
                            }
                        }

                        $order->update([
                            'status' => in_array($order->status, ['pending', 'processing']) ? 'processing' : $order->status,
                            'payment_status' => 'paid',
                        ]);
                    }
                    break;

                case 'payment_intent.payment_failed':
                case 'charge.failed':
                    $order->update([
                        'payment_status' => 'failed',
                    ]);
                    break;
            }
        });
    }
}
