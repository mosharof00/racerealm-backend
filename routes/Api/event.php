<?php

use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\RaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/events')->controller(EventController::class)->group(function () {
    Route::get('/categories', 'categories');
    // Route::get('/payment/success', 'stripeSuccess')->name('events.payment.success');
    // Route::post('/payment/webhook', 'stripeWebhook')->name('events.payment.webhook');
    Route::post('/', 'create')->middleware('auth:api');
    Route::get('/', 'list')->middleware('auth:api');
    Route::get('/leaderboard', 'leaderboardEvents')->middleware('auth:api');
    Route::get('/organizer/participants', 'organizerParticipants')->middleware('auth:api');
    Route::get('/{slug}', 'show')->middleware('auth:api');
    Route::get('/{slug}/leaderboard', 'leaderboard')->middleware('auth:api');
    Route::get('/{slug}/participant', 'participantShow')->middleware('auth:api');
    Route::post('/{slug}/join', 'join')->middleware(['auth:api', 'role:participant']);
    Route::post('/{slug}/leave', 'leave')->middleware('auth:api');
    Route::delete('/{slug}/remove-participant', 'removeParticipant')->middleware('auth:api');
    Route::put('/{slug}', 'update')->middleware('auth:api');
    Route::delete('/{slug}', 'delete')->middleware('auth:api');
});

Route::prefix('v1/events')->middleware(['auth:api', 'role:organizer'])->controller(RaceController::class)->group(function () {
    Route::post('/{slug}/race/start', 'start');
    Route::post('/{slug}/race/timing-plan', 'prepareTiming');
    Route::post('/{slug}/race/timing-start', 'startPrepared');
    Route::post('/{slug}/race/timing-ready', 'markTimingReady');
    Route::post('/{slug}/race/stop', 'stop');
    Route::post('/{slug}/race/record', 'record');
    Route::post('/{slug}/race/finish-captures', 'syncCaptures');
    Route::patch('/{slug}/race/finish-captures/{operationId}', 'assignCapture')->whereUuid('operationId');
    Route::get('/{slug}/race/participants', 'participants');
    Route::get('/{slug}/race/results', 'results');
    Route::post('/{slug}/race/results/actions', 'applyResultsAction');
});
