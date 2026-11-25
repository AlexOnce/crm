<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter([
        'https://www.tamep.bo',
        'https://tamep.bo',
        'https://testing.tamep.bo',
        'http://testing.tamep.bo',
        ...(env('APP_ENV') === 'production' ? [] : [
            'http://localhost:4200',
            'http://127.0.0.1:4200',
            'http://localhost:5173',
            'http://127.0.0.1:5173',
            'http://localhost:8080',
            'http://localhost:3000',
            'http://localhost',
            'http://tamep.bo',
        ]),
    ])),

    'allowed_origins_patterns' => env('APP_ENV') === 'production' ? [] : [
        '#^https?://localhost:\d+$#',
        '#^https?://127\.0\.0\.1:\d+$#',
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 86400,

    'supports_credentials' => true,

];

