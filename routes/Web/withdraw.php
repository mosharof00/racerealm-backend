<?php

use App\Http\Controllers\Web\WithdrawalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:super-admin|admin'])
    ->prefix('withdrawals')
    ->group(function () {
        Route::get('/', [WithdrawalController::class, 'index'])->name('withdrawals.index');
        Route::get('/settings', [WithdrawalController::class, 'settings'])->name('withdrawals.settings');
        Route::post('/settings', [WithdrawalController::class, 'updateSettings'])->name('withdrawals.settings.update');
        Route::get('/{withdrawal}', [WithdrawalController::class, 'show'])->name('withdrawals.show');
        Route::patch('/{withdrawal}/status', [WithdrawalController::class, 'updateStatus'])->name('withdrawals.status');
    });
