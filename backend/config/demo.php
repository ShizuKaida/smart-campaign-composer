<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Demo Marketer Account
    |--------------------------------------------------------------------------
    |
    | There is no registration screen; the seeder creates this account (D-61).
    |
    */

    'user' => [
        'name' => env('DEMO_USER_NAME', 'Demo Marketer'),
        'email' => env('DEMO_USER_EMAIL', 'marketer@example.com'),
        'password' => env('DEMO_USER_PASSWORD', 'password'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Seed Data
    |--------------------------------------------------------------------------
    |
    | Fake customers and their behavior (D-64). The fixed random seed makes every machine get the same data.
    |
    */

    'seed' => [
        'customers' => (int) env('SEED_CUSTOMERS', 5000),
        'random_seed' => (int) env('SEED_RANDOM_SEED', 20261129),
    ],

];
