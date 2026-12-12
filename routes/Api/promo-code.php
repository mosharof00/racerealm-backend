<?php

use App\Http\Controllers\Api\V1\PromoCodeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/promo-codes')->middleware('auth:api')->group(function () {
    Route::get('/', [PromoCodeController::class, 'list']);
    Route::post('/', [PromoCodeController::class, 'store']);
    Route::post('/validate', [PromoCodeController::class, 'validate']);
    Route::post('/apply', [PromoCodeController::class, 'apply']);
    Route::get('/{slug}', [PromoCodeController::class, 'show']);
    Route::put('/{slug}', [PromoCodeController::class, 'update']);
    Route::delete('/{slug}', [PromoCodeController::class, 'delete']);
});
