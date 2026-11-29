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

];
