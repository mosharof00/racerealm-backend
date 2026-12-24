<?php

use Illuminate\Support\Facades\Route;
use Modules\Ecommerce\Http\Controllers\Api\V1\CartApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\CheckoutApiController;
// use Modules\Ecommerce\Http\Controllers\Api\V1\DownloadApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\OrderApiController;
// use Modules\Ecommerce\Http\Controllers\Api\V1\ReviewApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\RewardTierApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\ShopCategoryApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\ShopItemApiController;
// use Modules\Ecommerce\Http\Controllers\Api\V1\ShopPromoCodeApiController;
// use Modules\Ecommerce\Http\Controllers\Api\V1\ShopTagApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\WishlistApiController;

Route::prefix('v1/shop')->group(function (): void {
    Route::get('/categories', [ShopCategoryApiController::class, 'index'])->middleware('auth:api');
    Route::get('/reward-tiers', [RewardTierApiController::class, 'index'])->middleware('auth:api');
    // Route::get('/tags', [ShopTagApiController::class, 'index']);
    Route::get('/items', [ShopItemApiController::class, 'index']);
    Route::get('/items/{slug}', [ShopItemApiController::class, 'show']);
    // Route::get('/items/{slug}/reviews', [ReviewApiController::class, 'index']);
});

Route::middleware(['auth:api'])->prefix('v1')->group(function (): void {
    // Participant Cart
    Route::get('/cart', [CartApiController::class, 'index']);
    Route::post('/cart/items', [CartApiController::class, 'store']);
    Route::put('/cart/items/{sku}', [CartApiController::class, 'update']);
    Route::delete('/cart/items/{sku}', [CartApiController::class, 'destroy']);

    // Checkout
    Route::post('/checkout', [CheckoutApiController::class, 'store'])->middleware('throttle:20,1');
    Route::post('/orders/{uid}/confirm-payment', [CheckoutApiController::class, 'confirmPayment'])->middleware('throttle:30,1');

    // Participant Orders
    Route::get('/orders', [OrderApiController::class, 'index']);
    Route::get('/orders/{uid}', [OrderApiController::class, 'show']);

    // Digital Downloads
    // Route::get('/downloads/{orderItemId}', [DownloadApiController::class, 'show']);

    // Wishlist
    Route::get('/wishlist', [WishlistApiController::class, 'index']);
    Route::post('/wishlist/{sku}', [WishlistApiController::class, 'toggle']);

    // Reviews Submission
    // Route::post('/shop/items/{slug}/reviews', [ReviewApiController::class, 'store']);

    // Promo Code Validation
    // Route::post('/promo-codes/validate', [ShopPromoCodeApiController::class, 'validatePromo']);
});
