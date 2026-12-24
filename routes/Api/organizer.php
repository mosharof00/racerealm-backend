<?php

use App\Http\Controllers\Api\V1\OrganizerController;
use App\Http\Controllers\Api\V1\OrganizerEmailController;
use App\Http\Controllers\Api\V1\WalletController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:api', 'role:organizer'])->prefix('v1/organizer')->group(function (): void {
    Route::get('/dashboard', [OrganizerController::class, 'metrics'])->name('api.v1.organizer.dashboard');
    Route::get('/metrics', [OrganizerController::class, 'metrics'])->name('api.v1.organizer.metrics');
    Route::get('/achievements', [OrganizerController::class, 'badges'])->name('api.v1.organizer.badges');

    // Wallet & Withdrawals
    Route::get('/wallet', [WalletController::class, 'overview'])->name('api.v1.organizer.wallet');
    Route::get('/wallet/transactions', [WalletController::class, 'transactions'])->name('api.v1.organizer.wallet.transactions');
    Route::post('/wallet/withdraw', [WalletController::class, 'withdraw'])->name('api.v1.organizer.wallet.withdraw');
    Route::post('/wallet/withdrawals/{withdrawal}/cancel', [WalletController::class, 'cancel'])
        ->whereNumber('withdrawal')
        ->name('api.v1.organizer.wallet.cancel');

    // Emails / Broadcasts
    Route::prefix('emails')->group(function (): void {
        Route::get('/', [OrganizerEmailController::class, 'index'])->name('api.v1.organizer.emails.index');
        Route::post('/send', [OrganizerEmailController::class, 'send'])->name('api.v1.organizer.emails.send');
        Route::get('/{id}', [OrganizerEmailController::class, 'show'])->name('api.v1.organizer.emails.show');
    });
});
