<?php

use App\Http\Controllers\Web\ClubController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:super-admin|admin'])
    ->prefix('clubs')
    ->name('clubs.')
    ->controller(ClubController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/{club}', 'show')->whereNumber('club')->withTrashed()->name('show');
        Route::patch('/{club}', 'update')->whereNumber('club')->name('update');
        Route::delete('/{club}', 'destroy')->whereNumber('club')->name('destroy');
        Route::post('/{club}/restore', 'restore')->whereNumber('club')->withTrashed()->name('restore');
        Route::post('/{club}/requests/{member}', 'decideRequest')->whereNumber(['club', 'member'])->name('requests.decide');
        Route::delete('/{club}/members/{member}', 'removeMember')->whereNumber(['club', 'member'])->name('members.destroy');
        Route::patch('/{club}/posts/{post}/pin', 'pinPost')->whereNumber(['club', 'post'])->name('posts.pin');
    });
