<?php

use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\SharePageController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::get('/', function () {
    if (! Auth::check()) {
        return inertia('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => session('status'),
        ]);
    }

    return Auth::user()->hasAnyRole(['admin', 'super-admin'])
        ? redirect()->route('dashboard')
        : redirect('/users');
})->name('home');

Route::middleware(['auth', 'verified', 'role:admin|super-admin'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

// require __DIR__.'/Web/cicd.php';

require __DIR__.'/Web/settings.php';
require __DIR__.'/Web/auth.php';

require __DIR__.'/Web/users.php';

// core application
require __DIR__.'/Web/event.php';
require __DIR__.'/Web/club.php';
require __DIR__.'/Web/withdraw.php';
require __DIR__.'/Web/moderation.php';

Route::get('app/{type}/share/{identifier}', [SharePageController::class, 'show'])
    ->whereIn('type', ['post', 'club', 'challenge', 'event'])
    ->name('share.show');
