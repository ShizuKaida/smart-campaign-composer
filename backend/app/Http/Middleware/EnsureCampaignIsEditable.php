<?php

namespace App\Http\Middleware;

use App\Http\ApiError;
use App\Models\Campaign;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After approval a campaign's rule, content and link are fixed (D-41, D-84); changing them answers `campaign_locked`.
 */
class EnsureCampaignIsEditable
{
    public function handle(Request $request, Closure $next): Response
    {
        $campaign = $request->route('campaign');

        if ($campaign instanceof Campaign && $campaign->isLocked()) {
            return ApiError::response('campaign_locked', ['status' => $campaign->status->value], 409);
        }

        return $next($request);
    }
}
