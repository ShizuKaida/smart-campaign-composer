<?php

namespace App\Http\Controllers;

use App\Domain\Campaign\CampaignService;
use App\Http\Requests\UpdateCampaignOfferRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;

class CampaignOfferController extends Controller
{
    /**
     * Changes the offer the email's product cards show (D-92).
     */
    public function update(UpdateCampaignOfferRequest $request, Campaign $campaign, CampaignService $campaigns): CampaignResource
    {
        $campaigns->updateOffer($campaign, $request->offer());

        return new CampaignResource($campaign->refresh());
    }
}
