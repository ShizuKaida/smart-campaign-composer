<?php

use App\Http\Controllers\MonitoringController;
use Illuminate\Support\Facades\Route;

// Read by Docker, Prometheus and operators without a session (D-46, D-61, D-85); `/health` itself is Laravel's.
Route::get('/health/ready', [MonitoringController::class, 'ready']);
Route::get('/metrics', [MonitoringController::class, 'metrics']);
