<?php

use App\Http\Controllers\Api\V1\ChallengeController;
use App\Http\Controllers\Api\V1\ClubController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/clubs')->group(function () {
    Route::get('/categories', [ClubController::class, 'categories']);
    Route::get('/browse', [ClubController::class, 'participantList'])->middleware('auth:api');
    Route::get('/browse/{slug}', [ClubController::class, 'participantShow'])->middleware('auth:api');
    Route::get('/browse/{clubSlug}/challenges', [ChallengeController::class, 'participantList'])->middleware('auth:api');

    // ---- Clubs ----
    Route::post('/', [ClubController::class, 'create'])->middleware(['auth:api']);
    Route::get('/', [ClubController::class, 'list'])->middleware('auth:api');
    Route::get('/{slug}', [ClubController::class, 'show'])->middleware('auth:api');
    Route::put('/{slug}', [ClubController::class, 'update'])->middleware('auth:api');
    Route::delete('/{slug}', [ClubController::class, 'delete'])->middleware('auth:api');
    Route::post('/{slug}/join', [ClubController::class, 'join'])->middleware('auth:api');
    
    // ---- Club Join Requests ----
    Route::get('/{slug}/members', [ClubController::class, 'members'])->middleware('auth:api');
    Route::delete('/{slug}/members/{username}/delete', [ClubController::class, 'removeMember'])->middleware('auth:api');
    Route::post('/{slug}/join-requests/{username}/accept', [ClubController::class, 'acceptRequest'])->middleware('auth:api');
    Route::post('/{slug}/join-requests/{username}/reject', [ClubController::class, 'rejectRequest'])->middleware('auth:api');

    Route::get('/{clubSlug}/challenges', [ChallengeController::class, 'list'])->middleware('auth:api');
    Route::post('/{clubSlug}/challenges', [ChallengeController::class, 'store'])->middleware('auth:api');
});

Route::prefix('v1/challenges')->middleware('auth:api')->group(function () {
    Route::get('/{slug}', [ChallengeController::class, 'show']);
    Route::put('/{slug}', [ChallengeController::class, 'update']);
    Route::delete('/{slug}', [ChallengeController::class, 'delete']);
    Route::post('/{slug}/join', [ChallengeController::class, 'join']);
    Route::post('/{slug}/leave', [ChallengeController::class, 'leave']);
    Route::get('/{slug}/leaderboard', [ChallengeController::class, 'leaderboard']);
});
