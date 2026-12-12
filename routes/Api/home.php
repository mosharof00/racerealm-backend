<?php

use App\Http\Controllers\Api\V1\HomeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/home')->middleware('auth:api')->controller(HomeController::class)->group(function () {
    Route::get('/', 'home');
});

