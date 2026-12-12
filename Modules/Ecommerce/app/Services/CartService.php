<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Modules\Ecommerce\Models\Cart;
use Modules\Ecommerce\Models\CartItem;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemVariation;

class CartService
{
    /**
     * Get or create active shopping cart for user.
     */
    public function getCart(User $user): Cart
    {
        $cart = Cart::firstOrCreate(['user_id' => $user->id]);

        $cart->load([
            'items.product',
            'items.product.attributes',
            'items.variation',
            'user',
        ]);

        return $cart;
    }

    /**
     * Add a product or variation to user cart.
     */
    public function addItem(User $user, int $productId, ?int $variationId = null, int $quantity = 1): Cart
    {
        $cart = $this->getCart($user);
        $product = ShopItem::findOrFail($productId);

        $price = (float) $product->final_price;
        $points = (int) $product->points_price;

        if ($variationId) {
            $variation = ShopItemVariation::where('shop_item_id', $product->id)->findOrFail($variationId);
            $price = (float) $variation->final_price;
            $points = (int) $variation->points_price;
        }

        $existingItem = CartItem::where('cart_id', $cart->id)
            ->where('shop_item_id', $product->id)
            ->where('variation_id', $variationId)
            ->first();

        if ($existingItem) {
            $existingItem->update([
                'quantity' => $existingItem->quantity + max(1, $quantity),
                'price_snapshot' => (string) $price,
                'points_snapshot' => $points,
            ]);
        } else {
            CartItem::create([
                'cart_id' => $cart->id,
                'shop_item_id' => $product->id,
                'variation_id' => $variationId,
                'quantity' => max(1, $quantity),
                'price_snapshot' => (string) $price,
                'points_snapshot' => $points,
            ]);
        }

        return $this->getCart($user);
    }

    /**
     * Update quantity of a cart item.
     */
    public function updateItem(User $user, int $cartItemId, int $quantity): Cart
    {
        $cart = $this->getCart($user);
        $item = CartItem::where('cart_id', $cart->id)->findOrFail($cartItemId);

        if ($quantity <= 0) {
            $item->delete();
        } else {
            $item->update(['quantity' => $quantity]);
        }

        return $this->getCart($user);
    }

    /**
     * Remove item from cart.
     */
    public function removeItem(User $user, int $cartItemId): Cart
    {
        $cart = $this->getCart($user);
        CartItem::where('cart_id', $cart->id)->where('id', $cartItemId)->delete();

        return $this->getCart($user);
    }

    /**
     * Clear all items in user cart.
     */
    public function clearCart(User $user): void
    {
        $cart = Cart::where('user_id', $user->id)->first();
        if ($cart) {
            CartItem::where('cart_id', $cart->id)->delete();
        }
    }
}
