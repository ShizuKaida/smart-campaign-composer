<?php

namespace App\Http\Controllers;

use App\Domain\Campaign\CampaignService;
use App\Http\Requests\StoreCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use Illuminate\Http\JsonResponse;

class CampaignController extends Controller
{
    public function store(StoreCampaignRequest $request, CampaignService $campaigns): JsonResponse
    {
        $campaign = $campaigns->create(
            $request->user(),
            $request->validated('brief'),
            $request->channels(),
            $request->validated('name'),
        );

        return (new CampaignResource($campaign))->response()->setStatusCode(201);
    }

    public function show(Campaign $campaign): CampaignResource
    {
        return new CampaignResource($campaign);
    }
}
