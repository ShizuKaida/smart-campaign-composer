<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Message provider
    |--------------------------------------------------------------------------
    |
    | Where SMS and email are sent. By default the mock provider (D-44); a real provider only needs another URL.
    |
    */

    'provider' => [
        'url' => rtrim((string) env('PROVIDER_URL', 'http://nginx:8081'), '/'),
        'timeout' => (float) env('PROVIDER_TIMEOUT', 5),
        'connect_timeout' => (float) env('PROVIDER_CONNECT_TIMEOUT', 2),
    ],

];
