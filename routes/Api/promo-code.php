<?php

use App\Http\Controllers\Api\V1\PromoCodeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/promo-codes')->middleware('auth:api')->group(function () {
    Route::get('/', [PromoCodeController::class, 'list']);
    Route::post('/', [PromoCodeController::class, 'store']);
    // Limited so promo codes cannot be guessed by trying many in a row.
    Route::post('/validate', [PromoCodeController::class, 'validate'])->middleware('throttle:20,1');
    Route::post('/apply', [PromoCodeController::class, 'apply'])->middleware('throttle:20,1');
    Route::get('/{slug}', [PromoCodeController::class, 'show']);
    Route::put('/{slug}', [PromoCodeController::class, 'update']);
    Route::delete('/{slug}', [PromoCodeController::class, 'delete']);
});
