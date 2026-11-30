<?php

namespace Tests\Feature\Content;

use App\Domain\Content\ContentCheck;
use App\Domain\Content\ContentCheckResult;
use App\Enums\Channel;
use App\Enums\LinkType;
use App\Models\Campaign;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsContent;
use Tests\Concerns\BuildsSegmentRules;
use Tests\TestCase;

class ContentCheckTest extends TestCase
{
    use BuildsContent, BuildsSegmentRules, RefreshDatabase;

    private Campaign $campaign;

    private Customer $longName;

    protected function setUp(): void
    {
        parent::setUp();

        $this->campaign = Campaign::factory()->create([
            'segment_rule' => $this->group('all', $this->attribute('city', 'in', ['İstanbul'])),
            'link_type' => LinkType::Home,
        ]);

        Customer::factory()->create(['first_name' => 'Ali', 'last_name' => 'Kaya', 'city' => 'İstanbul']);
        $this->longName = Customer::factory()->create(['first_name' => 'Abdurrahmangazi', 'last_name' => 'Karamustafapaşaoğlu', 'city' => 'İstanbul']);
        // Neither of these is a recipient: one accepts no channel, the other is outside the rule.
        Customer::factory()->withoutConsent()->create(['first_name' => str_repeat('Ö', 40), 'city' => 'İstanbul']);
        Customer::factory()->create(['first_name' => str_repeat('Ü', 40), 'city' => 'Ankara']);
    }

    public function test_the_sms_is_measured_for_every_recipient_after_personalization(): void
    {
        // 145 characters plus the first name: 148 for "Ali", 160 for the long name with its 15 characters.
        $fits = $this->check(Channel::Sms, $this->smsContent(str_repeat('a', 145).'{{first_name}}'));
        $tooLong = $this->check(Channel::Sms, $this->smsContent(str_repeat('a', 150).'{{first_name}}'));

        $this->assertTrue($fits->passed());
        $this->assertSame(2, $fits->recipients);
        $this->assertSame(['text' => ['limit' => 160, 'longest' => 160]], $fits->limits, 'the longest is known even when it fits');
        $this->assertSame([['path' => 'text', 'code' => 'text_too_long', 'params' => [
            'limit' => 160,
            'recipients' => 1,
            'longest' => 165,
            'shorten_by' => 5,
        ]]], $tooLong->problems);
    }

    public function test_the_email_subject_has_its_own_limit_and_the_sample_has_the_longest_name(): void
    {
        $result = $this->check(Channel::Email, $this->emailContent(['subject' => str_repeat('a', 70).'{{last_name}}']));

        $this->assertSame('subject', $result->problems[0]['path']);
        $this->assertSame(['limit' => 80, 'recipients' => 1, 'longest' => 89, 'shorten_by' => 9], $result->problems[0]['params']);
        $this->assertSame($this->longName->id, $result->sample->customerId);
    }

    public function test_the_audience_summary_gives_the_longest_value_of_each_placeholder(): void
    {
        $this->assertSame([
            'recipients' => 2,
            'longest' => ['first_name' => 15, 'last_name' => 19, 'city' => 8, 'link' => 24],
        ], $this->app->make(ContentCheck::class)->audience($this->campaign, Channel::Sms));
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function check(Channel $channel, array $fields): ContentCheckResult
    {
        return $this->app->make(ContentCheck::class)->run($this->campaign, $channel, $fields);
    }
}
