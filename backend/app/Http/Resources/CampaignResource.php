<?php

namespace App\Http\Resources;

use App\Domain\Content\Links\LinkTarget;
use App\Domain\Content\Offers\Offer;
use App\Domain\Segment\AudienceCounter;
use App\Models\Campaign;
use App\Models\CampaignContent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Campaign
 */
class CampaignResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'brief' => $this->brief,
            'channels' => $this->channels,
            'status' => $this->status->value,
            'segment' => $this->segment_rule === null ? null : [
                'rule' => $this->segment_rule,
                'source' => $this->segment_rule_source?->value,
                'assumptions' => $this->segment_assumptions ?? [],
                'generated_by' => $this->segment_generated_by,
                'audience' => app(AudienceCounter::class)->count($this->segment_rule),
            ],
            'link' => LinkTarget::of($this->resource)->toArray(),
            'offer' => Offer::of($this->resource)->toArray(),
            'contents' => (object) $this->contents()->get()->mapWithKeys(fn (CampaignContent $content) => [
                $content->channel->value => [
                    'fields' => $content->fields,
                    'source' => $content->source->value,
                    'generated_by' => $content->generated_by,
                    'template_version' => $content->template_version,
                    'updated_at' => $content->updated_at?->toIso8601String(),
                    // Saved before the brief last changed, so it was written for the old brief (D-87).
                    'brief_changed' => $this->brief_updated_at !== null && $content->updated_at?->lt($this->brief_updated_at) === true,
                ],
            ])->all(),
            // How the campaign was approved and sent (D-84); null before approval.
            'sending' => $this->approved_at === null ? null : [
                'mode' => $this->send_mode?->value,
                'starts_at' => $this->starts_at?->toIso8601String(),
                'quiet_start' => $this->quiet_start,
                'quiet_end' => $this->quiet_end,
                'approved_at' => $this->approved_at->toIso8601String(),
                'cancelled_at' => $this->cancelled_at?->toIso8601String(),
                'completed_at' => $this->completed_at?->toIso8601String(),
                // Fixed at approval (D-41); the live audience may have changed since.
                'recipients' => $this->recipients()->count(),
                'messages' => (object) $this->deliveries()->toBase()->selectRaw('channel, count(*) as count')->groupBy('channel')->orderBy('channel')
                    ->pluck('count', 'channel')->map(fn ($count) => (int) $count)->all(),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
