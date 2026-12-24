<?php

/*
 * Login accounts created by ShowcaseDemoSeeder. They are read from .env so no
 * demo password is ever committed.
 */
return [
    'accounts' => [
        'participant' => [
            'email' => env('DEMO_PARTICIPANT_EMAIL'),
            'password' => env('DEMO_PARTICIPANT_PASSWORD'),
        ],
        'organizer' => [
            'email' => env('DEMO_ORGANIZER_EMAIL'),
            'password' => env('DEMO_ORGANIZER_PASSWORD'),
        ],
        'admin' => [
            'email' => env('DEMO_ADMIN_EMAIL'),
            'password' => env('DEMO_ADMIN_PASSWORD'),
        ],
    ],
];
