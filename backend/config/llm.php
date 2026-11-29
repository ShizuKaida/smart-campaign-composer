<?php

return [

    /*
    |--------------------------------------------------------------------------
    | LLM Driver
    |--------------------------------------------------------------------------
    |
    | "fake" runs everything without an API key (D-03, D-75); "anthropic" calls Claude through the official SDK (D-72).
    |
    */

    'driver' => env('LLM_DRIVER', 'fake'),

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
        'effort' => env('ANTHROPIC_EFFORT', 'medium'),
        'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 16000),
        // Server-side fallback: a refused request is retried on another model (D-73).
        'fallbacks' => (bool) env('ANTHROPIC_FALLBACKS', true),
        'timeout' => (float) env('ANTHROPIC_TIMEOUT', 120),
        'max_retries' => (int) env('ANTHROPIC_MAX_RETRIES', 2),
    ],

    'fake' => [
        // Pause between streamed chunks, so the stream is visible in development; tests set it to 0.
        'stream_delay_ms' => (int) env('LLM_FAKE_STREAM_DELAY_MS', 15),
    ],

];
