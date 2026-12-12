<?php

use App\Http\Controllers\Web\ClubController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('clubs')->group(function () {
    Route::get('/', [ClubController::class, 'index'])->name('clubs.index');
});
