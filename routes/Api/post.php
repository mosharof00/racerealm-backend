<?php

use App\Http\Controllers\Api\V1\ModerationController;
use App\Http\Controllers\Api\V1\PostController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/posts')->group(function () {
    Route::get('/', [PostController::class, 'list'])->middleware('auth:api');
    Route::get('/report-reasons', [ModerationController::class, 'reasons'])->middleware('auth:api');
    Route::post('/', [PostController::class, 'store'])->middleware('auth:api');
    Route::get('/{slug}', [PostController::class, 'show'])->middleware('auth:api');
    Route::match(['put', 'post'], '/{slug}', [PostController::class, 'update'])->middleware('auth:api');
    Route::delete('/{slug}', [PostController::class, 'delete'])->middleware('auth:api');
    Route::post('/{slug}/like', [PostController::class, 'toggleLike'])->middleware('auth:api');
    Route::post('/{slug}/comments', [PostController::class, 'storeComment'])->middleware('auth:api');
    Route::get('/{slug}/comments', [PostController::class, 'listComments'])->middleware('auth:api');
    Route::post('/comments/{commentId}/like', [PostController::class, 'toggleCommentLike'])->middleware('auth:api');
    Route::delete('/comments/{commentId}', [PostController::class, 'deleteComment'])->whereNumber('commentId')->middleware('auth:api');
    Route::post('/{slug}/report', [ModerationController::class, 'reportPost'])->middleware(['auth:api', 'throttle:20,1']);
    Route::post('/{slug}/pin', [PostController::class, 'pin'])->middleware('auth:api');
    Route::delete('/{slug}/pin', [PostController::class, 'unpin'])->middleware('auth:api');
    Route::post('/{slug}/hide', [ModerationController::class, 'hidePost'])->middleware('auth:api');
    Route::delete('/{slug}/hide', [ModerationController::class, 'unhidePost'])->middleware('auth:api');
    Route::post('/comments/{commentId}/report', [ModerationController::class, 'reportComment'])->whereNumber('commentId')->middleware(['auth:api', 'throttle:20,1']);
});
