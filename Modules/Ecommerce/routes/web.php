<?php

use Illuminate\Support\Facades\Route;
use Modules\Ecommerce\Http\Controllers\Web\DownloadController;
use Modules\Ecommerce\Http\Controllers\Web\OrderController;
use Modules\Ecommerce\Http\Controllers\Web\ProductController;
use Modules\Ecommerce\Http\Controllers\Web\PromoCodeController;
use Modules\Ecommerce\Http\Controllers\Web\ReviewController;
use Modules\Ecommerce\Http\Controllers\Web\ShopCategoryController;
use Modules\Ecommerce\Http\Controllers\Web\ShopSettingController;
use Modules\Ecommerce\Http\Controllers\Web\ShopTagController;
use Modules\Ecommerce\Http\Controllers\Web\VariationController;

Route::middleware(['auth', 'verified', 'role:admin|super-admin'])
    ->prefix('ecommerce')
    ->name('ecommerce.')
    ->group(function (): void {
        // Orders Management
        Route::controller(OrderController::class)
            ->prefix('orders')
            ->name('orders.')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('/{uid}', 'show')->name('show');
                Route::patch('/{order}/status', 'updateStatus')->name('update-status');
                Route::patch('/{order}/payment-status', 'updatePaymentStatus')->name('update-payment-status');
            });

        // Products CRUD
        Route::controller(ProductController::class)
            ->prefix('products')
            ->name('products.')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{product}/edit', 'edit')->name('edit');
                Route::post('/{product}', 'update')->name('update');
                Route::delete('/{product}', 'destroy')->name('destroy');
            });

        // Variations, Attributes & Downloads
        Route::post('/products/{product}/attributes', [VariationController::class, 'saveAttributes'])->name('products.attributes.save');
        Route::post('/products/{product}/variations/generate', [VariationController::class, 'generateVariations'])->name('products.variations.generate');
        Route::post('/products/{product}/variations/store', [VariationController::class, 'storeManualVariation'])->name('products.variations.store');
        Route::post('/variations/{variation}', [VariationController::class, 'updateVariation'])->name('variations.update');
        Route::delete('/variations/{variation}', [VariationController::class, 'destroyVariation'])->name('variations.destroy');
        Route::post('/products/{product}/downloads', [DownloadController::class, 'store'])->name('products.downloads.store');
        Route::delete('/downloads/{download}', [DownloadController::class, 'destroy'])->name('downloads.destroy');

        // Promo Codes CRUD
        Route::controller(PromoCodeController::class)
            ->prefix('promo-codes')
            ->name('promo-codes.')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::patch('/{promoCode}', 'update')->name('update');
                Route::delete('/{promoCode}', 'destroy')->name('destroy');
            });

        // Reviews Moderation Queue
        Route::controller(ReviewController::class)
            ->prefix('reviews')
            ->name('reviews.')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::patch('/{review}/status', 'updateStatus')->name('update-status');
            });

        // Shop Settings (Points, Delivery & Reward Tiers)
        Route::controller(ShopSettingController::class)
            ->prefix('settings')
            ->name('settings.')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/points', 'updatePointsConfig')->name('update-points');
                Route::post('/delivery', 'updateDeliveryConfig')->name('update-delivery');
                Route::post('/reward-tiers', 'storeRewardTier')->name('reward-tiers.store');
                Route::patch('/reward-tiers/{rewardTier}', 'updateRewardTier')->name('reward-tiers.update');
                Route::delete('/reward-tiers/{rewardTier}', 'destroyRewardTier')->name('reward-tiers.destroy');
            });

        // Categories CRUD
        Route::controller(ShopCategoryController::class)
            ->prefix('categories')
            ->name('categories.')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::post('/{category}', 'update')->name('update');
                Route::delete('/{category}', 'destroy')->name('destroy');
            });

        // Tags CRUD
        Route::controller(ShopTagController::class)
            ->prefix('tags')
            ->name('tags.')
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::patch('/{tag}', 'update')->name('update');
                Route::delete('/{tag}', 'destroy')->name('destroy');
            });
    });
