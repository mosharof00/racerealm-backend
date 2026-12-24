<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Services\Payments\StripeGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Models\Cart;
use Modules\Ecommerce\Models\CartItem;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemVariation;
use Modules\Ecommerce\Services\CartService;
use Modules\Ecommerce\Services\CheckoutService;
use Modules\Ecommerce\Support\PricingCalculator;

class CartApiController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly CheckoutService $checkoutService,
        private readonly StripeGateway $stripe,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->success($this->mapCartResponse($this->cartService->getCart($request->user())), 'Cart retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'sku' => ['required', 'string'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);

        [$product, $variation] = $this->resolveSku((string) $request->input('sku'));
        $quantity = (int) $request->input('quantity', 1);

        $inCart = (int) CartItem::query()
            ->where('cart_id', $this->cartService->getCart($request->user())->id)
            ->where('shop_item_id', $product->id)
            ->where('variation_id', $variation?->id)
            ->value('quantity');
        $this->ensureAvailable($product, $variation, $inCart + $quantity);

        $cart = $this->cartService->addItem($request->user(), $product->id, $variation?->id, $quantity);

        return $this->success($this->mapCartResponse($cart), 'Item added to cart successfully.');
    }

    public function update(Request $request, string $sku): JsonResponse
    {
        $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:99']]);

        [$product, $variation] = $this->resolveSku($sku);
        $cartItem = $this->findCartItem($request, $product, $variation);
        $quantity = (int) $request->input('quantity');

        if ($quantity > 0) {
            $this->ensureAvailable($product, $variation, $quantity);
        }

        $cart = $this->cartService->updateItem($request->user(), $cartItem->id, $quantity);

        return $this->success($this->mapCartResponse($cart), 'Cart item updated successfully.');
    }

    public function destroy(Request $request, string $sku): JsonResponse
    {
        [$product, $variation] = $this->resolveSku($sku);
        $cartItem = $this->findCartItem($request, $product, $variation);

        $cart = $this->cartService->removeItem($request->user(), $cartItem->id);

        return $this->success($this->mapCartResponse($cart), 'Item removed from cart successfully.');
    }

    /**
     * @return array{0: ShopItem, 1: ShopItemVariation|null}
     */
    private function resolveSku(string $sku): array
    {
        $variation = ShopItemVariation::query()->where('sku', $sku)->first();
        $product = $variation
            ? ShopItem::query()->find($variation->shop_item_id)
            : ShopItem::query()->where('sku', $sku)->first();

        if (! $product) {
            throw new ApiException('Product not found for the given SKU.', 404);
        }

        return [$product, $variation];
    }

    private function findCartItem(Request $request, ShopItem $product, ?ShopItemVariation $variation): CartItem
    {
        $cartItem = CartItem::query()
            ->where('cart_id', $this->cartService->getCart($request->user())->id)
            ->where('shop_item_id', $product->id)
            ->where('variation_id', $variation?->id)
            ->first();

        if (! $cartItem) {
            throw new ApiException('Item not found in cart.', 404);
        }

        return $cartItem;
    }

    private function ensureAvailable(ShopItem $product, ?ShopItemVariation $variation, int $wanted): void
    {
        if ($product->status !== 'published') {
            throw new ApiException("\"{$product->name}\" is no longer available.", 422);
        }

        $available = $this->checkoutService->availableQuantity($product, $variation);
        if ($available === 0) {
            throw new ApiException("\"{$product->name}\" is out of stock.", 422);
        }
        if ($available !== null && $wanted > $available) {
            throw new ApiException("Only {$available} of \"{$product->name}\" left.", 422);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function mapCartResponse(Cart $cart): array
    {
        $items = $cart->items->map(function (CartItem $cartItem) {
            $item = $cartItem->product;
            if (! $item) {
                return null;
            }

            $variation = $cartItem->variation;
            $attributes = $variation && ! empty($variation->attribute_values) ? $variation->attribute_values : null;
            $available = $this->checkoutService->availableQuantity($item, $variation);

            return [
                'name' => $item->name,
                'slug' => $item->slug,
                'sku' => $variation ? $variation->sku : $item->sku,
                'regular_price' => $variation ? $variation->regular_price : $item->regular_price,
                'sale_price' => $variation ? $variation->sale_price : $item->sale_price,
                'final_price' => $variation ? $variation->final_price : $item->final_price,
                'points_price' => (int) ($variation ? $variation->points_price : $item->points_price),
                'quantity' => (int) $cartItem->quantity,
                'available_quantity' => $available,
                'is_available' => $item->status === 'published' && $available !== 0,
                'total_tax_amount' => PricingCalculator::calculateItemTax($cartItem),
                'shipping_fee' => PricingCalculator::calculateItemShipping($cartItem),
                'featured_image_full_url' => $variation?->image_full_url ?: $item->featured_image_full_url,
                'attributes' => $attributes,
            ];
        })->filter()->values();

        $pointsNeeded = $items->sum(fn ($i) => $i['points_price'] * $i['quantity']);
        $everyItemHasPoints = $items->isNotEmpty() && $items->every(fn ($i) => $i['points_price'] > 0);
        $pointDiscount = (float) $cart->total_point_discount_amount;
        $balance = (int) ($cart->user?->points_balance ?? 0);
        $perDollar = (float) config('ecommerce.points_per_dollar', 10);

        return [
            'items' => $items,
            'order_info' => [
                'sub_total_amount' => $cart->sub_total_amount,
                'discount_amount' => $cart->discount_amount,
                'total_tax_amount' => $cart->total_tax_amount,
                'total_shipping_fee_amount' => $cart->total_shipping_fee_amount,
                // Without points; the buyer chooses at checkout whether to use them.
                'grand_total_amount' => number_format((float) $cart->grand_total_amount + $pointDiscount, 2, '.', ''),
                'point_discount_available' => number_format($pointDiscount, 2, '.', ''),
                'points_for_discount' => min($balance, (int) ceil($pointDiscount * $perDollar)),
                'grand_total_with_points' => $cart->grand_total_amount,
                'total_points_price' => (int) $pointsNeeded,
            ],
            'points_balance' => $balance,
            'payment_options' => [
                'card' => $this->stripe->isConfigured(),
                'points' => (bool) ecommerce_feature('points_redemption', true) && $everyItemHasPoints,
                'points_affordable' => $everyItemHasPoints && $balance >= $pointsNeeded,
            ],
            'needs_address' => (bool) config('ecommerce.delivery_enabled', true),
        ];
    }
}
