<?php

namespace App\Http\Resources;

use App\Domain\Content\Links\LinkTarget;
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
            'contents' => (object) $this->contents()->get()->mapWithKeys(fn (CampaignContent $content) => [
                $content->channel->value => [
                    'fields' => $content->fields,
                    'source' => $content->source->value,
                    'generated_by' => $content->generated_by,
                    'template_version' => $content->template_version,
                    'updated_at' => $content->updated_at?->toIso8601String(),
                ],
            ])->all(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
