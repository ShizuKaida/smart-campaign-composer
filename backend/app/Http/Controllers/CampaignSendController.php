<?php

namespace App\Http\Controllers;

use App\Domain\Campaign\CampaignApproval;
use App\Domain\Campaign\CampaignService;
use App\Domain\Delivery\DeliveryCounts;
use App\Domain\Delivery\NotSentMessages;
use App\Enums\Channel;
use App\Http\Requests\SendPlanRequest;
use App\Http\Resources\CampaignResource;
use App\Http\Resources\NotSentMessageResource;
use App\Models\Campaign;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Approval and sending (D-84). A blocked operation comes back as its error code through the exception handler (D-56).
 */
class CampaignSendController extends Controller
{
    /**
     * When the messages would go out with these settings, before approving (D-25): whether quiet hours move the start.
     */
    public function plan(SendPlanRequest $request, CampaignApproval $approval): JsonResponse
    {
        return response()->json(['data' => $approval->plan($request->mode(), $request->startsAt(), $request->quietHours())->toArray()]);
    }

    /**
     * Approves the campaign: final check, recipients and messages fixed, campaign locked (D-41, D-84). Approving again
     * returns the campaign unchanged.
     */
    public function approve(SendPlanRequest $request, Campaign $campaign, CampaignApproval $approval): CampaignResource
    {
        $approved = $approval->approve($campaign, $request->user(), $request->mode(), $request->startsAt(), $request->quietHours());

        return new CampaignResource($approved->refresh());
    }

    public function cancel(Campaign $campaign, CampaignService $campaigns): CampaignResource
    {
        return new CampaignResource($campaigns->cancel($campaign)->refresh());
    }

    /**
     * Tries again the messages that ran out of attempts (D-18, D-85).
     */
    public function retryFailed(Campaign $campaign, CampaignService $campaigns): JsonResponse
    {
        return response()->json(['data' => ['retried' => $campaigns->retryFailed($campaign)]]);
    }

    /**
     * Who did not get the campaign and why, 20 per page, optionally for one channel (D-90).
     */
    public function notSent(Request $request, Campaign $campaign, NotSentMessages $messages): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'channel' => ['nullable', Rule::enum(Channel::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return NotSentMessageResource::collection($messages->page(
            $campaign,
            isset($validated['channel']) ? Channel::from($validated['channel']) : null,
            (int) ($validated['page'] ?? 1),
        ));
    }

    /**
     * Message counts by status, polled every second by the sending card (D-14).
     */
    public function summary(Campaign $campaign, DeliveryCounts $counts): JsonResponse
    {
        $time = fn (?string $value) => $value === null ? null : CarbonImmutable::parse($value)->toIso8601String();

        return response()->json(['data' => [
            'status' => $campaign->status->value,
            'deliveries' => $counts->byStatus([$campaign])[$campaign->id],
            'retryable' => $counts->retryable([$campaign->id])[$campaign->id],
            'send_at' => $time($campaign->deliveries()->min('send_at')),
            'last_sent_at' => $time($campaign->deliveries()->max('sent_at')),
            'rate_per_second' => (int) config('delivery.rate_per_second'),
        ]]);
    }
}
