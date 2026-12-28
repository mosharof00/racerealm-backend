<?php

use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\RaceController;
use App\Http\Controllers\Api\V1\RaceResultSubmissionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/events')->controller(EventController::class)->group(function () {
    Route::get('/categories', 'categories');
    Route::post('/', 'create')->middleware('auth:api');
    Route::get('/', 'list')->middleware('auth:api');
    Route::get('/leaderboard', 'leaderboardEvents')->middleware('auth:api');
    Route::get('/organizer/participants', 'organizerParticipants')->middleware('auth:api');
    Route::post('/{slug}/duplicate', 'duplicate')->middleware(['auth:api', 'throttle:20,1']);
    Route::get('/{slug}/participants/export', 'exportParticipants')->middleware(['auth:api', 'throttle:20,1']);
    Route::get('/{slug}', 'show')->middleware('auth:api');
    Route::get('/{slug}/leaderboard', 'leaderboard')->middleware('auth:api');
    Route::get('/{slug}/participant', 'participantShow')->middleware('auth:api');
    // Joining accepts promo codes and creates Stripe payments, so it is limited.
    Route::post('/{slug}/join', 'join')->middleware(['auth:api', 'role:participant', 'throttle:20,1']);
    Route::post('/{slug}/payment/confirm', 'confirmPayment')->middleware(['auth:api', 'role:participant', 'throttle:30,1']);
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
    Route::get('/{slug}/race/settings', 'settings');
    Route::put('/{slug}/race/settings', 'saveSettings');
    Route::patch('/{slug}/race/runners/{attendeeId}', 'saveRunner')->whereNumber('attendeeId');
    Route::get('/{slug}/race/results', 'results');
    Route::post('/{slug}/race/results/actions', 'applyResultsAction');
});

// Virtual and hybrid races: runners send their own result, the organizer reviews it.
Route::prefix('v1/events')->middleware('auth:api')->controller(RaceResultSubmissionController::class)->group(function () {
    Route::get('/{slug}/my-result', 'mine');
    Route::post('/{slug}/my-result', 'submit')->middleware(['role:participant', 'throttle:20,1']);
    Route::get('/{slug}/submitted-results', 'index')->middleware('role:organizer');
    Route::post('/{slug}/submitted-results/{id}/review', 'review')->middleware('role:organizer')->whereNumber('id');
});
