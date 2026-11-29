<?php

namespace App\Domain\Campaign;

use App\Domain\Generation\SegmentGeneration;
use App\Domain\Generation\SegmentGenerator;
use App\Domain\Llm\LlmUnavailable;
use App\Domain\Segment\SegmentRuleValidator;
use App\Domain\Segment\ValidationResult;
use App\Enums\CampaignStatus;
use App\Enums\Channel;
use App\Enums\RuleSource;
use App\Models\Campaign;
use App\Models\User;

/**
 * Campaign lifecycle operations (D-50). Controllers only translate HTTP to these calls (rule 3).
 */
final class CampaignService
{
    public function __construct(
        private readonly SegmentGenerator $generator,
        private readonly SegmentRuleValidator $validator,
    ) {}

    /**
     * @param  list<Channel>  $channels  the channels chosen before any content is generated (D-06)
     */
    public function create(User $creator, string $brief, array $channels, ?string $name = null): Campaign
    {
        return Campaign::query()->create([
            'name' => $name,
            'brief' => $brief,
            'channels' => array_values(array_unique(array_map(fn (Channel $channel) => $channel->value, $channels))),
            'status' => CampaignStatus::Draft,
            'created_by' => $creator->id,
        ]);
    }

    /**
     * Asks the LLM for a rule and stores it when it is valid.
     *
     * @throws LlmUnavailable
     */
    public function generateSegment(Campaign $campaign): SegmentGeneration
    {
        $generation = $this->generator->generate($campaign);

        if ($generation->isSuccessful()) {
            $campaign->update([
                'segment_rule' => $generation->rule,
                'segment_rule_source' => RuleSource::Llm,
                'segment_assumptions' => $generation->assumptions,
                'segment_generated_by' => $generation->driver,
                'status' => CampaignStatus::AudienceReady,
            ]);
        }

        return $generation;
    }

    /**
     * Stores a rule the marketer edited, after the same validation a generated rule gets (D-05, D-29).
     *
     * @param  string|object|array<string, mixed>  $rule
     */
    public function updateSegment(Campaign $campaign, string|object|array $rule): ValidationResult
    {
        $result = $this->validator->validate($rule);

        if ($result->isValid()) {
            $campaign->update([
                'segment_rule' => $result->rule(),
                'segment_rule_source' => RuleSource::Manual,
                'status' => CampaignStatus::AudienceReady,
            ]);
        }

        return $result;
    }
}
