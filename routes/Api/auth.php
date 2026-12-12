<?php

use App\Http\Controllers\Api\Auth\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {

    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/refresh', [AuthController::class, 'refresh']); // No strict throttle needed

    Route::post('/forget-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password_reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password_reset');
    
    // Combining auth and throttle middlewares using an array
    Route::post('/change-password', [AuthController::class, 'changePassword'])
        ->middleware(['auth:api', 'throttle:password_reset']);

    Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp_verification');
    Route::post('/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:otp_resend');

    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:api');

    Route::post('/social-login', [AuthController::class, 'socialiteLogin'])->middleware('throttle:social_login');
});

