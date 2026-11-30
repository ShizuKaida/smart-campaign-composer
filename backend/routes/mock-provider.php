<?php

use App\MockProvider\Http\InboxController;
use App\MockProvider\Http\MockProviderController;
use Illuminate\Support\Facades\Route;

// The mock provider's routes (D-44, D-83). Only the mock-provider container (and the test suite) loads this file. It
// is an external service, so there is no session, CSRF or login here.

Route::post('/v1/sms', [MockProviderController::class, 'sms']);
Route::post('/v1/email', [MockProviderController::class, 'email']);
Route::get('/v1/messages/{key}', [MockProviderController::class, 'show'])->where('key', '.{1,191}');

Route::post('/mock/scenarios', [MockProviderController::class, 'queueScenario']);
Route::delete('/mock/scenarios', [MockProviderController::class, 'clearScenarios']);

Route::get('/', InboxController::class);
