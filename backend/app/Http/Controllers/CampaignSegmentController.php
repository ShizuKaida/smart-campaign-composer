<?php

namespace App\Http\Controllers;

use App\Domain\Campaign\CampaignService;
use App\Domain\Llm\LlmUnavailable;
use App\Http\ApiError;
use App\Http\Requests\GenerateSegmentRequest;
use App\Http\Resources\CampaignResource;
use App\Http\RuleInput;
use App\Models\Campaign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CampaignSegmentController extends Controller
{
    /**
     * Turns the brief into a segment rule with the LLM (D-74); a changed brief is stored with the new rule (D-87).
     */
    public function generate(GenerateSegmentRequest $request, Campaign $campaign, CampaignService $campaigns): CampaignResource|JsonResponse
    {
        try {
            $generation = $campaigns->generateSegment($campaign, $request->validated('brief'));
        } catch (LlmUnavailable $e) {
            return ApiError::response('llm_unavailable', ['reason' => $e->reason], 503);
        }

        if (! $generation->isSuccessful()) {
            return ApiError::response($generation->failure, $generation->errors === [] ? [] : ['errors' => $generation->errors]);
        }

        return new CampaignResource($campaign->refresh());
    }

    /**
     * Stores a manually edited rule (D-05).
     */
    public function update(Request $request, Campaign $campaign, CampaignService $campaigns): CampaignResource|JsonResponse
    {
        $rule = RuleInput::from($request);

        if ($rule === null) {
            return RuleInput::missing();
        }

        $result = $campaigns->updateSegment($campaign, $rule);

        if (! $result->isValid()) {
            return RuleInput::invalid($result->errors());
        }

        return new CampaignResource($campaign->refresh());
    }
}
