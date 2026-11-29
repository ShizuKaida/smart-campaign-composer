<?php

namespace App\Http\Controllers;

use App\Domain\Campaign\CampaignService;
use App\Domain\Content\Links\LinkBuilder;
use App\Enums\LinkType;
use App\Http\ApiError;
use App\Http\Requests\UpdateCampaignLinkRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use Illuminate\Http\JsonResponse;

class CampaignLinkController extends Controller
{
    /**
     * Changes the page the campaign's {{link}} opens (D-79). A custom address must be on an allowed host (D-32).
     */
    public function update(UpdateCampaignLinkRequest $request, Campaign $campaign, CampaignService $campaigns, LinkBuilder $links): CampaignResource|JsonResponse
    {
        $target = $request->target();

        if ($target->type === LinkType::Custom && ! $links->allows((string) $target->url)) {
            return ApiError::response('link_not_allowed', ['host' => (string) parse_url((string) $target->url, PHP_URL_HOST)]);
        }

        $campaigns->updateLink($campaign, $target);

        return new CampaignResource($campaign->refresh());
    }
}
