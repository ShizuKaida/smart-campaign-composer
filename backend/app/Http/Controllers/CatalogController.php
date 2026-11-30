<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Catalog;
use App\Domain\Content\Variables;
use App\Enums\Channel;
use App\Enums\LinkType;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    /**
     * What the rule and content editors can offer (D-70). Keys only; the frontend adds the Turkish labels (D-56).
     * Variables and link types are for content (D-79, D-80), so they are not part of the segment catalog Claude reads.
     */
    public function __invoke(Catalog $catalog, Variables $variables): JsonResponse
    {
        return response()->json(['data' => $catalog->toArray() + [
            'variables' => [
                Channel::Sms->value => $variables->forChannel(Channel::Sms),
                Channel::Email->value => $variables->forChannel(Channel::Email),
            ],
            'link_types' => array_map(fn (LinkType $type) => $type->value, LinkType::cases()),
            // Defaults for the approval form (D-22, D-84).
            'sending' => [
                'timezone' => config('delivery.timezone'),
                'quiet_start' => config('delivery.quiet_start'),
                'quiet_end' => config('delivery.quiet_end'),
                'rate_per_second' => (int) config('delivery.rate_per_second'),
            ],
        ]]);
    }
}
