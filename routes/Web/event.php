<?php

use App\Http\Controllers\Web\EventController;
use App\Http\Controllers\Web\EventRegistrationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:super-admin|admin'])
    ->prefix('events')
    ->group(function () {
        Route::get('/', [EventController::class, 'index'])
            ->name('events.index');

        Route::get('/registrations', [EventRegistrationController::class, 'index'])
            ->name('events.registrations.index');

        Route::get('/registrations/{attendee}', [EventRegistrationController::class, 'show'])
            ->name('events.registrations.show');

        Route::patch('/registrations/{attendee}/status', [EventRegistrationController::class, 'updateStatus'])
            ->name('events.registrations.status');

        Route::patch('/registrations/{attendee}/bib', [EventRegistrationController::class, 'updateBib'])
            ->name('events.registrations.bib');

        Route::delete('/registrations/{attendee}', [EventRegistrationController::class, 'destroy'])
            ->name('events.registrations.destroy');

        Route::get('/{event}', [EventController::class, 'show'])
            ->name('events.show');

        Route::patch('/{ticket}/points', [EventController::class, 'assignPoints'])
            ->name('events.tickets.points');

        Route::patch('/{event}/status', [EventController::class, 'toggleStatus'])
            ->name('events.status');

        Route::patch('/{event}/feature', [EventController::class, 'toggleFeature'])
            ->name('events.feature');

        Route::delete('/{event}', [EventController::class, 'destroy'])
            ->name('events.destroy');
    });
