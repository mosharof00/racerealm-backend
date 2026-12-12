<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Models\Cart;
use Modules\Ecommerce\Models\CartItem;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemVariation;
use Modules\Ecommerce\Services\CartService;
use Modules\Ecommerce\Support\PricingCalculator;

class CartApiController extends Controller
{
    public function __construct(private readonly CartService $cartService) {}

    /**
     * Get active shopping cart.
     */
    public function index(Request $request): JsonResponse
    {
        $cart = $this->cartService->getCart($request->user());

        $responseData = $this->mapCartResponse($cart);

        return $this->success($responseData, 'Cart retrieved successfully.');
    }

    private function mapCartResponse(Cart $cart): array
    {
        $mappedItems = $cart->items->map(function ($cartItem) {
            $item = $cartItem->product;
            if (! $item) {
                return null;
            }

            $attributes = null;
            if ($cartItem->variation && ! empty($cartItem->variation->attribute_values)) {
                $attributes = $cartItem->variation->attribute_values;
            } elseif ($item->attributes && $item->attributes->isNotEmpty()) {
                $attributes = $item->attributes->mapWithKeys(function ($attr) {
                    $val = is_array($attr->values)
                        ? (count($attr->values) === 1 ? ($attr->values[0] ?? '') : implode(', ', $attr->values))
                        : (string) $attr->values;

                    return [$attr->name => $val];
                })->filter(fn ($v) => $v !== '')->all();
            }

            return [
                // 'cart_item_id' => $cartItem->id,
                'name' => $item->name,
                'slug' => $item->slug,
                'sku' => $cartItem->variation ? $cartItem->variation->sku : $item->sku,
                'regular_price' => $cartItem->variation ? $cartItem->variation->regular_price : $item->regular_price,
                'sale_price' => $cartItem->variation ? $cartItem->variation->sale_price : $item->sale_price,
                'points_price' => $cartItem->points_snapshot,
                'quantity' => $cartItem->quantity,
                'total_tax_amount' => PricingCalculator::calculateItemTax($cartItem),
                'shipping_fee' => PricingCalculator::calculateItemShipping($cartItem),
                'featured_image_full_url' => $item->featured_image_full_url,
                'attributes' => ! empty($attributes) ? $attributes : null,
            ];
        })->filter()->values();

        return [
            // 'id' => $cart->id,
            'items' => $mappedItems,
            'order_info' => [
                'sub_total_amount' => $cart->sub_total_amount ?? '0.00',
                'discount_amount' => $cart->discount_amount ?? '0.00',
                'total_tax_amount' => $cart->total_tax_amount ?? '0.00',
                'total_point_discount_amount' => $cart->total_point_discount_amount ?? '0.00',
                'total_shipping_fee_amount' => $cart->total_shipping_fee_amount ?? '0.00',
                'grand_total_amount' => $cart->grand_total_amount ?? '0.00',
            ],
        ];
    }

    /**
     * Add item to shopping cart.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'sku' => ['required', 'string'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        $sku = $request->input('sku');
        $variation = ShopItemVariation::where('sku', $sku)->first();
        $shopItem = null;
        $variationId = null;

        if ($variation) {
            $shopItem = ShopItem::find($variation->shop_item_id);
            $variationId = $variation->id;
        } else {
            $shopItem = ShopItem::where('sku', $sku)->first();
        }

        if (! $shopItem) {
            return $this->error('Product not found for the given SKU.', 404);
        }

        $cart = $this->cartService->addItem(
            $request->user(),
            $shopItem->id,
            $variationId,
            (int) $request->input('quantity', 1)
        );

        return $this->success($this->mapCartResponse($cart), 'Item added to cart successfully.');
    }

    /**
     * Update item quantity in cart.
     */
    public function update(Request $request, string $sku): JsonResponse
    {
        $request->validate([
            'quantity' => ['required', 'integer', 'min:0'],
        ]);

        $variation = ShopItemVariation::where('sku', $sku)->first();
        $shopItem = null;
        $variationId = null;

        if ($variation) {
            $shopItem = ShopItem::find($variation->shop_item_id);
            $variationId = $variation->id;
        } else {
            $shopItem = ShopItem::where('sku', $sku)->first();
        }

        if (! $shopItem) {
            return $this->error('Product not found for the given SKU.', 404);
        }

        $cart = $this->cartService->getCart($request->user());
        $cartItem = CartItem::where('cart_id', $cart->id)
            ->where('shop_item_id', $shopItem->id)
            ->where('variation_id', $variationId)
            ->first();

        if (! $cartItem) {
            return $this->error('Item not found in cart.', 404);
        }

        $cart = $this->cartService->updateItem(
            $request->user(),
            $cartItem->id,
            (int) $request->input('quantity')
        );

        return $this->success($this->mapCartResponse($cart), 'Cart item updated successfully.');
    }

    /**
     * Remove item from cart.
     */
    public function destroy(Request $request, string $sku): JsonResponse
    {
        $variation = ShopItemVariation::where('sku', $sku)->first();
        $shopItem = null;
        $variationId = null;

        if ($variation) {
            $shopItem = ShopItem::find($variation->shop_item_id);
            $variationId = $variation->id;
        } else {
            $shopItem = ShopItem::where('sku', $sku)->first();
        }

        if (! $shopItem) {
            return $this->error('Product not found for the given SKU.', 404);
        }

        $cart = $this->cartService->getCart($request->user());
        $cartItem = CartItem::where('cart_id', $cart->id)
            ->where('shop_item_id', $shopItem->id)
            ->where('variation_id', $variationId)
            ->first();

        if (! $cartItem) {
            return $this->error('Item not found in cart.', 404);
        }

        $cart = $this->cartService->removeItem($request->user(), $cartItem->id);

        return $this->success($this->mapCartResponse($cart), 'Item removed from cart successfully.');
    }
}
