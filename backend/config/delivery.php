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

    /*
    |--------------------------------------------------------------------------
    | Sending rate
    |--------------------------------------------------------------------------
    |
    | Messages per second per channel, shared by all campaigns (D-12, D-84). Sends are spaced evenly, so no second ever
    | carries more than this. The case allows at most 100 per channel.
    |
    */

    'rate_per_second' => max(1, min(100, (int) env('DELIVERY_RATE_PER_SECOND', 50))),

    /*
    |--------------------------------------------------------------------------
    | Retries
    |--------------------------------------------------------------------------
    |
    | Waits before the 2nd to 5th attempt, in seconds, each varied by up to 20% (D-18, D-42).
    |
    */

    'max_attempts' => 5,
    'retry_backoff_seconds' => [5, 20, 60, 180, 600],
    'retry_jitter' => 0.2,

    // A message claimed this long ago without an answer is treated as uncertain; one queued this long ago is queued again.
    'stuck_sending_seconds' => 120,
    'stuck_queued_seconds' => 300,

    /*
    |--------------------------------------------------------------------------
    | Quiet hours
    |--------------------------------------------------------------------------
    |
    | Nothing is sent between these hours, Turkey time (D-22, D-25). The marketer can change them at approval.
    |
    */

    'timezone' => 'Europe/Istanbul',
    'quiet_start' => '22:00',
    'quiet_end' => '09:00',

];
