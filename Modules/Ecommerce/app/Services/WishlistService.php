<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\Wishlist;

class WishlistService
{
    /**
     * Toggle item in user wishlist.
     *
     * @return array{is_wishlisted: bool}
     */
    public function toggle(User $user, ShopItem $product): array
    {
        if (! ecommerce_feature('wishlist', true)) {
            throw new Exception('Wishlist feature is currently disabled.');
        }

        $existing = Wishlist::where('user_id', $user->id)
            ->where('shop_item_id', $product->id)
            ->first();

        if ($existing) {
            $existing->delete();

            return ['is_wishlisted' => false];
        }

        Wishlist::create([
            'user_id' => $user->id,
            'shop_item_id' => $product->id,
        ]);

        return ['is_wishlisted' => true];
    }

    /**
     * Get user wishlisted products.
     */
    public function getUserWishlist(User $user, int $perPage = 15, ?string $search = null): LengthAwarePaginator
    {
        return Wishlist::query()
            ->where('user_id', $user->id)
            ->when(! empty($search), function ($q) use ($search) {
                $q->whereHas('product', function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('short_description', 'like', "%{$search}%");
                });
            })
            ->with(['product.category', 'product.tags', 'product.variations:id,shop_item_id,sku'])
            ->paginate($perPage);
    }
}
