<?php

use App\Http\Controllers\Web\UserController;
use App\Http\Controllers\Web\UserSearchController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:admin|super-admin'])
    ->controller(UserController::class)
    ->prefix('users')
    ->name('users.')
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{user}', 'show')->name('show');
        Route::match(['patch', 'post'], '{user}', 'update')->name('update');
        Route::post('{user}/soft-delete', 'softDelete')->name('soft-delete');
        Route::delete('{user}', 'forceDelete')->name('force-delete');
    });

Route::middleware(['auth', 'verified', 'role:admin|super-admin'])
    ->get('user-search', [UserSearchController::class, 'search'])
    ->name('user-search');
