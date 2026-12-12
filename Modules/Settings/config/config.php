<?php

return [
    'name' => 'Settings',

    'deeplink' => [
        'android' => [
            'google_play_package_name' => env('GOOGLE_PLAY_PACKAGE_NAME', 'com.somtalk.app'),
            'google_play_cert_fingerprint' => env('GOOGLE_PLAY_CERT_FINGERPRINT', ''),
        ],

        'apple' => [
            'app_id' => env('APPLE_APP_ID', 'ABCDE12345.com.somtalk.app'),
            'store_id' => env('APPLE_STORE_ID', '123456789'),
        ],
    ],
];
