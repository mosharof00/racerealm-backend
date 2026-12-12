<?php

use App\Http\Controllers\Api\V1\BadgeController;
use App\Http\Controllers\Api\V1\CertificateController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:api')->prefix('v1')->group(function (): void {
    // Badges (Achievements)
    Route::get('/badges', [BadgeController::class, 'index'])->name('api.v1.badges.index');

    // Certificates
    Route::get('/certificates', [CertificateController::class, 'index'])->name('api.v1.certificates.index');
    Route::get('/certificates/{id}', [CertificateController::class, 'show'])->name('api.v1.certificates.show');
});
