<?php

use App\Http\Controllers\Api\V1\ActivityController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:api')->prefix('v1/activities')->group(function (): void {
    Route::get('/', [ActivityController::class, 'index']);
    Route::get('/current-tracking', [ActivityController::class, 'currentTracking']);
    Route::post('/', [ActivityController::class, 'store']);
    // Route::get('/{id}', [ActivityController::class, 'show']);
    Route::match(['put', 'patch'], '/{id}', [ActivityController::class, 'update']);
    // Route::delete('/{id}', [ActivityController::class, 'destroy']);
});
