<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Metrics
    |--------------------------------------------------------------------------
    |
    | `/metrics` answers only requests that send this token as a bearer token; Prometheus sends it (D-46, D-61). Without
    | a token the endpoint answers nobody.
    |
    */

    'metrics_token' => (string) env('METRICS_TOKEN', ''),

    /*
    |--------------------------------------------------------------------------
    | Health
    |--------------------------------------------------------------------------
    |
    | The dispatcher runs every second (D-84); when its last run is older than this, the scheduler counts as stopped.
    |
    */

    'scheduler_max_age_seconds' => 10,

    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    |
    | The sending speed is measured over this window; the dashboard lists this many approved campaigns (D-14).
    |
    */

    'throughput_window_seconds' => 10,
    'dashboard_campaigns' => 20,

];
