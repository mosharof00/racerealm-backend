<?php

use App\Http\Controllers\Api\V1\EventController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:api')->group(function (): void {
    Route::post('/broadcasting/auth', function (Request $request) {
        return Broadcast::auth($request);
    });
});

require __DIR__.'/Api/auth.php';
require __DIR__.'/Api/user.php';
require __DIR__.'/Api/settings.php';

// core
require __DIR__.'/Api/home.php';
require __DIR__.'/Api/event.php';
require __DIR__.'/Api/club.php';
require __DIR__.'/Api/post.php';
require __DIR__.'/Api/promo-code.php';
require __DIR__.'/Api/activity.php';
require __DIR__.'/Api/saved-route.php';
require __DIR__.'/Api/badge.php';
require __DIR__.'/Api/organizer.php';

// Stripe Webhook aliases
Route::post('/v1/stripe/webhook', [EventController::class, 'stripeWebhook']);

// command: stripe listen --forward-to https://aarongonzales01_backend.test/api/v1/stripe/webhook --skip-verify
