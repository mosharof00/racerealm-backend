<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemVariation;
use Modules\Ecommerce\Services\CartService;
use Modules\Ecommerce\Services\ProductService;
use Modules\Ecommerce\Services\WishlistService;
use Modules\Ecommerce\Support\PricingCalculator;

class WishlistApiController extends Controller
{
    public function __construct(
        private readonly WishlistService $wishlistService,
        private readonly ProductService $productService
    ) {}

    /**
     * Get user wishlist.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min((int) $request->query('per_page', 15), 50);
        $search = $request->query('search');
        $user = $request->user();
        $wishlist = $this->wishlistService->getUserWishlist($user, $perPage, $search);

        $cartService = app(CartService::class);
        $cart = $cartService->getCart($user);
        $cartItems = $cart->items;

        $mappedItems = collect($wishlist->items())->map(function ($wishlistItem) use ($cartItems) {
            $item = $wishlistItem->product;
            if (! $item) {
                return null;
            }

            $productCartItems = $cartItems->where('shop_item_id', $item->id);
            $isInCart = $productCartItems->isNotEmpty();
            $cartQuantity = $productCartItems->sum('quantity');

            $firstVariantSku = $item->variations->first()?->sku ?? $item->sku;

            if ($isInCart) {
                $topCartItem = $productCartItems->sortByDesc('quantity')->first();
                $firstVariantSku = $topCartItem->variation ? $topCartItem->variation->sku : $item->sku;
            }

            return [
                'name' => $item->name,
                'slug' => $item->slug,
                'first_variant_sku' => $firstVariantSku,
                'regular_price' => $item->regular_price,
                'sale_price' => $item->sale_price,
                'final_price' => PricingCalculator::calculateFinalPrice($item->regular_price, $item->sale_price, $item->sale_end_date),
                'points_price' => $item->points_price,
                'featured_image_full_url' => $item->featured_image_full_url,
                'is_wishlisted' => true,
                'is_in_cart' => $isInCart,
                'cart_quantity' => $cartQuantity,
            ];
        })->filter()->values();

        $returnData = [
            'data' => $mappedItems,
            'total' => $wishlist->total(),
            'has_more_pages' => $wishlist->hasMorePages(),
        ];

        return $this->success($returnData, 'Wishlist retrieved successfully.');
    }

    /**
     * Toggle product in user wishlist by product SKU or Variation SKU.
     */
    public function toggle(Request $request, string $sku): JsonResponse
    {
        $variation = ShopItemVariation::where('sku', $sku)->first();
        $product = null;

        if ($variation) {
            $product = ShopItem::find($variation->shop_item_id);
        } else {
            // The app may send the product slug instead of an SKU.
            $product = ShopItem::where('sku', $sku)->first()
                ?? ShopItem::where('slug', $sku)->first();
        }

        if (! $product) {
            return $this->error('Product not found for the given SKU.', 404);
        }

        try {
            $result = $this->wishlistService->toggle($request->user(), $product);
            $msg = $result['is_wishlisted'] ? 'Product added to wishlist.' : 'Product removed from wishlist.';

            return $this->success($result, $msg);
        } catch (Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }
}
