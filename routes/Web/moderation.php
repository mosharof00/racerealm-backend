<?php

use App\Http\Controllers\Web\ModerationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:super-admin|admin'])
    ->prefix('moderation')
    ->name('moderation.')
    ->group(function (): void {
        Route::get('/', [ModerationController::class, 'index'])->name('index');
        Route::post('/posts/{post}', [ModerationController::class, 'resolvePost'])->whereNumber('post')->name('posts.resolve');
        Route::post('/comments/{comment}', [ModerationController::class, 'resolveComment'])->whereNumber('comment')->name('comments.resolve');
    });
