<?php

namespace App\Http\Controllers;

use App\Domain\Campaign\CampaignService;
use App\Http\Requests\StoreCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Http\Resources\CampaignSummaryResource;
use App\Models\Campaign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CampaignController extends Controller
{
    /**
     * Newest first, 20 per page (D-76).
     */
    public function index(): AnonymousResourceCollection
    {
        return CampaignSummaryResource::collection(Campaign::query()->latest()->latest('id')->paginate(20));
    }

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
