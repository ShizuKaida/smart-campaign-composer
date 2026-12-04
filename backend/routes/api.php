<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CampaignContentController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignLinkController;
use App\Http\Controllers\CampaignOfferController;
use App\Http\Controllers\CampaignSegmentController;
use App\Http\Controllers\CampaignSendController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\SegmentPreviewController;
use App\Http\Middleware\EnsureCampaignIsEditable;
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

    // The rule, content, link and offer change only until approval (D-84, D-92).
    Route::middleware(EnsureCampaignIsEditable::class)->group(function () {
        Route::post('/campaigns/{campaign}/segment/generate', [CampaignSegmentController::class, 'generate']);
        Route::put('/campaigns/{campaign}/segment', [CampaignSegmentController::class, 'update']);
        Route::put('/campaigns/{campaign}/link', [CampaignLinkController::class, 'update']);
        Route::put('/campaigns/{campaign}/offer', [CampaignOfferController::class, 'update']);
        Route::post('/campaigns/{campaign}/contents/{channel}/generate', [CampaignContentController::class, 'generate'])->whereIn('channel', ['sms', 'email']);
        Route::put('/campaigns/{campaign}/contents/{channel}', [CampaignContentController::class, 'update'])->whereIn('channel', ['sms', 'email']);
    });

    Route::get('/campaigns/{campaign}/contents/email/preview', [CampaignContentController::class, 'emailPreview']);
    Route::post('/campaigns/{campaign}/contents/{channel}/preview', [CampaignContentController::class, 'preview'])->whereIn('channel', ['sms', 'email']);

    Route::post('/campaigns/{campaign}/plan', [CampaignSendController::class, 'plan']);
    Route::post('/campaigns/{campaign}/approve', [CampaignSendController::class, 'approve']);
    Route::post('/campaigns/{campaign}/cancel', [CampaignSendController::class, 'cancel']);
    Route::post('/campaigns/{campaign}/retry-failed', [CampaignSendController::class, 'retryFailed']);
    Route::get('/campaigns/{campaign}/deliveries/summary', [CampaignSendController::class, 'summary']);
    Route::get('/campaigns/{campaign}/deliveries/not-sent', [CampaignSendController::class, 'notSent']);

    Route::get('/dashboard', [MonitoringController::class, 'dashboard']);
});
