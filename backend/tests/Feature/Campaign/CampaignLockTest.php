<?php

namespace Tests\Feature\Campaign;

use App\Domain\Campaign\CampaignApproval;
use App\Domain\Campaign\CampaignBlocked;
use App\Domain\Campaign\CampaignService;
use App\Domain\Content\Links\LinkTarget;
use App\Domain\Content\Offers\Offer;
use App\Domain\Llm\Fake\FakeLlmClient;
use App\Domain\Scheduling\QuietHours;
use App\Enums\CampaignStatus;
use App\Enums\Channel;
use App\Enums\LinkType;
use App\Enums\SendMode;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsContent;
use Tests\Concerns\BuildsReadyCampaigns;
use Tests\Concerns\BuildsSegmentRules;
use Tests\TestCase;

/**
 * Changes that started before approval and finish after it are refused, so they can neither change what was approved
 * nor move the campaign back to an editable status (D-84). The routes already refuse changes to an approved campaign;
 * these cover the moment in between.
 */
class CampaignLockTest extends TestCase
{
    use BuildsContent, BuildsReadyCampaigns, BuildsSegmentRules, RefreshDatabase;

    private Campaign $campaign;

    private CampaignService $campaigns;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'Europe/Istanbul'));
        Customer::factory()->create(['city' => 'İstanbul']);
        $this->campaign = $this->readyCampaign(['sms']);
        $this->campaigns = $this->app->make(CampaignService::class);
    }

    public function test_a_generation_that_finishes_after_approval_is_not_stored(): void
    {
        $this->app->make(FakeLlmClient::class)->queue(FakeLlmClient::answer($this->smsContent('{{first_name}}, yeni fırsat: {{link}}')));
        $approved = $this->campaign->contents()->sole()->fields;

        $events = $this->campaigns->generateContent($this->campaign, Channel::Sms);
        $events->current();
        $this->approveElsewhere();

        $this->assertBlocked(function () use ($events) {
            foreach ($events as $event) {
                // Claude keeps writing; storing the result is what is refused.
            }
        });

        $this->assertSame(CampaignStatus::Scheduled, $this->campaign->refresh()->status);
        $this->assertSame($approved, $this->campaign->contents()->sole()->fields);
    }

    public function test_rule_content_and_link_changes_from_before_approval_are_refused(): void
    {
        $this->approveElsewhere();

        $this->assertBlocked(fn () => $this->campaigns->updateSegment($this->campaign, $this->group('all', $this->attribute('city', 'in', ['Ankara']))));
        $this->assertBlocked(fn () => $this->campaigns->updateContent($this->campaign, Channel::Sms, $this->smsContent()));
        $this->assertBlocked(fn () => $this->campaigns->updateLink($this->campaign, new LinkTarget(LinkType::Cart)));
        $this->assertBlocked(fn () => $this->campaigns->updateOffer($this->campaign, Offer::percent(20)));

        $campaign = $this->campaign->refresh();
        $this->assertSame([CampaignStatus::Scheduled, ['İstanbul'], LinkType::Home, null], [$campaign->status, $campaign->segment_rule['children'][0]['value'], $campaign->link_type, $campaign->offer_type]);
    }

    /**
     * Approves through another instance, as a request in another tab would, leaving `$this->campaign` stale.
     */
    private function approveElsewhere(): void
    {
        $this->app->make(CampaignApproval::class)->approve(
            Campaign::query()->findOrFail($this->campaign->id),
            User::factory()->create(),
            SendMode::Immediate,
            null,
            QuietHours::defaults(),
        );
    }

    private function assertBlocked(callable $change): void
    {
        try {
            $change();
            $this->fail('The change was not refused.');
        } catch (CampaignBlocked $e) {
            $this->assertSame(['campaign_locked', 409], [$e->errorCode, $e->status]);
        }
    }
}
