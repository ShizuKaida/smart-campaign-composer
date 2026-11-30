<?php

namespace Tests\Concerns;

use App\Enums\CampaignStatus;
use App\Enums\ContentSource;
use App\Enums\LinkType;
use App\Models\Campaign;
use App\Models\CampaignContent;

/**
 * A campaign ready for approval: an İstanbul audience, a link to the shop's home page and valid content for each
 * selected channel (D-80).
 */
trait BuildsReadyCampaigns
{
    /**
     * @param  list<string>  $channels
     * @param  array<string, array<string, mixed>>  $fields  content fields per channel, replacing the defaults
     */
    protected function readyCampaign(array $channels = ['sms', 'email'], array $fields = []): Campaign
    {
        $campaign = Campaign::factory()->create([
            'channels' => $channels,
            'status' => CampaignStatus::ContentReady,
            'segment_rule' => ['type' => 'group', 'match' => 'all', 'children' => [
                ['type' => 'attribute', 'field' => 'city', 'op' => 'in', 'value' => ['İstanbul']],
            ]],
            'link_type' => LinkType::Home,
        ]);
        $wave = $campaign->waves()->create(['position' => 1]);

        $defaults = [
            'sms' => ['text' => '{{first_name}}, sepetin seni bekliyor: {{link}}'],
            'email' => [
                'subject' => '{{first_name}}, sepetin seni bekliyor',
                'preheader' => 'Kısa bir süre için.',
                'headline' => 'Sepetin seni bekliyor',
                'paragraphs' => ['Merhaba {{first_name}}, ürünlerin hâlâ sepetinde.'],
                'button_text' => 'Sepete git',
            ],
        ];

        foreach ($channels as $channel) {
            CampaignContent::query()->create([
                'campaign_id' => $campaign->id,
                'campaign_wave_id' => $wave->id,
                'channel' => $channel,
                'fields' => $fields[$channel] ?? $defaults[$channel],
                'source' => ContentSource::Llm,
                'generated_by' => 'fake',
                'template_version' => "{$channel}-v1",
            ]);
        }

        return $campaign;
    }
}
