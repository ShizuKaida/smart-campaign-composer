<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CampaignContentController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignLinkController;
use App\Http\Controllers\CampaignSegmentController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\SegmentPreviewController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

// Every other API endpoint requires a logged-in user (D-60).
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/catalog', CatalogController::class);
    Route::post('/segments/preview', SegmentPreviewController::class);

    Route::get('/campaigns', [CampaignController::class, 'index']);
    Route::post('/campaigns', [CampaignController::class, 'store']);
    Route::get('/campaigns/{campaign}', [CampaignController::class, 'show']);
    Route::post('/campaigns/{campaign}/segment/generate', [CampaignSegmentController::class, 'generate']);
    Route::put('/campaigns/{campaign}/segment', [CampaignSegmentController::class, 'update']);
    Route::put('/campaigns/{campaign}/link', [CampaignLinkController::class, 'update']);

    Route::get('/campaigns/{campaign}/contents/email/preview', [CampaignContentController::class, 'emailPreview']);
    Route::post('/campaigns/{campaign}/contents/{channel}/generate', [CampaignContentController::class, 'generate'])->whereIn('channel', ['sms', 'email']);
    Route::post('/campaigns/{campaign}/contents/{channel}/preview', [CampaignContentController::class, 'preview'])->whereIn('channel', ['sms', 'email']);
    Route::put('/campaigns/{campaign}/contents/{channel}', [CampaignContentController::class, 'update'])->whereIn('channel', ['sms', 'email']);
});
