<?php

use App\Http\Controllers\Api\V1\SavedRouteController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:api')->prefix('v1/routes')->group(function (): void {
    Route::get('/', [SavedRouteController::class, 'index']);
    Route::post('/', [SavedRouteController::class, 'store'])->middleware('throttle:30,1');
    Route::post('/path', [SavedRouteController::class, 'path'])->middleware('throttle:60,1');
    Route::get('/{id}', [SavedRouteController::class, 'show'])->whereNumber('id');
    Route::patch('/{id}', [SavedRouteController::class, 'update'])->whereNumber('id');
    Route::delete('/{id}', [SavedRouteController::class, 'destroy'])->whereNumber('id');
});
