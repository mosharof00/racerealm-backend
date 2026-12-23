<?php

use App\Http\Controllers\Api\User\DeviceController;
use App\Http\Controllers\Api\User\UserController;
use App\Http\Controllers\Api\V1\FollowController;
use App\Http\Controllers\Api\V1\ModerationController;
use Illuminate\Support\Facades\Route;

Route::prefix('user')->group(function () {

    Route::post('/update-password', [UserController::class, 'changePassword'])->middleware('auth:api');
    Route::get('/user-info', [UserController::class, 'userInfo'])->middleware('auth:api');
    Route::post('/update-profile', [UserController::class, 'updateProfile'])->middleware('auth:api');

    // delete user
    Route::delete('/delete-account', [UserController::class, 'deleteAccount'])->middleware('auth:api');

    // notification preferences & list
    Route::get('/notifications', [UserController::class, 'notifications'])->middleware('auth:api');
    Route::post('/notifications/{id}/read', [UserController::class, 'markNotificationAsRead'])->middleware('auth:api');
    Route::post('/notifications/read-all', [UserController::class, 'markAllNotificationsAsRead'])->middleware('auth:api');
    Route::delete('/notifications/{id}', [UserController::class, 'deleteNotification'])->middleware('auth:api');
    Route::get('/notification-preferences', [UserController::class, 'getNotificationPrefs'])->middleware('auth:api');
    Route::post('/notification-preferences/toggle', [UserController::class, 'toggleNotificationPref'])->middleware('auth:api');

    // orders & invoices
    Route::get('/orders', [UserController::class, 'orders'])->middleware('auth:api');
    Route::get('/invoices/{orderNumber}', [UserController::class, 'invoiceDetails'])->middleware('auth:api');

    // signed-in devices
    Route::get('/devices', [DeviceController::class, 'index'])->middleware('auth:api');
    Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->whereNumber('device')->middleware('auth:api');
    Route::post('/devices/sign-out-all', [DeviceController::class, 'destroyAll'])->middleware('auth:api');

    // Blocked users
    Route::get('/blocked-users', [ModerationController::class, 'blockedUsers'])->middleware('auth:api');

    // statistics
    Route::get('/statistics', [UserController::class, 'statistics'])->middleware('auth:api');
    Route::get('/activity-summary', [UserController::class, 'activitySummary'])->middleware('auth:api');
});

Route::prefix('v1/users/{username}')->middleware('auth:api')->group(function () {
    Route::post('/follow', [FollowController::class, 'toggle']);
    Route::post('/block', [ModerationController::class, 'block']);
    Route::delete('/block', [ModerationController::class, 'unblock']);
    // Route::get('/follow-status', [FollowController::class, 'status']); // dont delete
    // Route::get('/followers', [FollowController::class, 'followers']); // dont delete
    // Route::get('/following', [FollowController::class, 'following']); // dont delete
});
