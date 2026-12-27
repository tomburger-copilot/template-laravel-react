<?php

return [
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => '/auth/google/callback',
    ],
    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        'redirect' => '/auth/microsoft/callback',
    ],
    'seznam' => [
        'client_id' => env('SEZNAM_CLIENT_ID'),
        'client_secret' => env('SEZNAM_CLIENT_SECRET'),
        'redirect' => '/auth/seznam/callback',
    ],
];
