<?php

$latency = array_map('intval', explode('-', (string) env('MOCK_PROVIDER_LATENCY_MS', '30-200')) + [1 => 0]);

return [

    /*
    |--------------------------------------------------------------------------
    | Mock SMS and email provider
    |--------------------------------------------------------------------------
    |
    | A fake external provider that runs as its own compose service (D-44, D-83). Only the container with
    | MOCK_PROVIDER=true serves its routes (bootstrap/app.php); the application talks to it over HTTP like to a real
    | provider.
    |
    */

    // "off" turns every simulated failure off, for demos: every message is accepted.
    'failures' => env('MOCK_PROVIDER_FAILURES', 'on') !== 'off',

    'latency_ms' => ['min' => $latency[0], 'max' => max($latency[0], $latency[1])],

    // Chance of each failure per request. "Before store" means the message was not taken; "after store" means it
    // was taken but the answer did not reach the client, so the outcome is uncertain for the client (D-83).
    'rates' => [
        'rate_limited' => 0.01,
        'unavailable' => 0.005,
        'server_error_before_store' => 0.01,
        'server_error_after_store' => 0.01,
        'timeout_before_store' => 0.0025,
        'timeout_after_store' => 0.0025,
    ],

    // Share of addresses the provider treats as invalid. Chosen by the address, so a recipient always gets the same answer.
    'invalid_recipient_rate' => 0.01,

    // How long a "timeout" takes to answer; longer than the application's PROVIDER_TIMEOUT.
    'slow_response_seconds' => (float) env('MOCK_PROVIDER_SLOW_SECONDS', 6),

    'retry_after_seconds' => 1,

];
