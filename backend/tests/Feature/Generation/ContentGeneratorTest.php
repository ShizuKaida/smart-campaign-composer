<?php

namespace Tests\Feature\Generation;

use App\Domain\Generation\ContentGeneration;
use App\Domain\Generation\ContentGenerator;
use App\Domain\Generation\GenerationEvent;
use App\Domain\Llm\Fake\FakeLlmClient;
use App\Domain\Llm\LlmUnavailable;
use App\Enums\Channel;
use App\Enums\LinkType;
use App\Enums\LlmPurpose;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\LlmCall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsContent;
use Tests\Concerns\BuildsSegmentRules;
use Tests\TestCase;

class ContentGeneratorTest extends TestCase
{
    use BuildsContent, BuildsSegmentRules, RefreshDatabase;

    private FakeLlmClient $llm;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->llm = $this->app->make(FakeLlmClient::class);
        $this->campaign = Campaign::factory()->create([
            'segment_rule' => $this->group('all', $this->attribute('city', 'in', ['İstanbul'])),
            'segment_assumptions' => ['Son 30 gün baz alındı.'],
            'link_type' => LinkType::Cart,
        ]);
        Customer::factory()->create(['first_name' => 'Abdurrahmangazi', 'city' => 'İstanbul']);
    }

    public function test_the_answer_is_streamed_validated_and_logged(): void
    {
        $answer = $this->smsContent();
        $this->llm->queue(FakeLlmClient::answer($answer));

        [$events, $generation] = $this->generate(Channel::Sms);

        $this->assertSame('attempt', $events[0]->name);
        $deltas = array_filter($events, fn (GenerationEvent $event) => $event->name === 'delta');
        $this->assertGreaterThan(1, count($deltas), 'the text arrives in pieces');
        $this->assertSame(json_encode($answer, JSON_UNESCAPED_UNICODE), implode('', array_map(fn (GenerationEvent $event) => $event->data['text'], $deltas)));

        $this->assertTrue($generation->isSuccessful());
        $this->assertSame($answer, $generation->fields);
        $this->assertSame('fake', $generation->driver);

        $call = LlmCall::query()->sole();
        $this->assertSame(LlmPurpose::ContentSms, $call->purpose);
        $this->assertTrue($call->valid);
    }

    public function test_the_request_describes_the_campaign_the_audience_and_the_link(): void
    {
        $this->llm->queue(FakeLlmClient::answer($this->emailContent()));

        $this->generate(Channel::Email);

        $request = $this->llm->requests()[0];
        $this->assertStringContainsString('{{first_name}}, {{last_name}}, {{city}}', $request->system);
        $this->assertStringNotContainsString('{{link}}', $request->system, 'email texts do not contain the link');
        $this->assertStringContainsString("<brief>\n{$this->campaign->brief}\n</brief>", $request->messages[0]['content']);
        $this->assertStringContainsString('- Son 30 gün baz alındı.', $request->messages[0]['content']);
        $this->assertStringContainsString('Recipients: 1 customers who accept email.', $request->messages[0]['content']);
        $this->assertStringContainsString('{{first_name}} 15 characters', $request->messages[0]['content']);
        $this->assertStringContainsString("The button opens the customer's shopping cart.", $request->messages[0]['content']);
        $this->assertSame(['subject', 'preheader', 'headline', 'paragraphs', 'button_text'], $request->schema['required']);
        $this->assertArrayNotHasKey('$id', $request->schema);
    }

    public function test_a_text_too_long_for_some_recipients_gets_one_repair_attempt(): void
    {
        $this->llm->queue(
            FakeLlmClient::answer($this->smsContent(str_repeat('a', 150).'{{first_name}}')),
            FakeLlmClient::answer($this->smsContent('{{first_name}}, fırsat seni bekliyor: {{link}}')),
        );

        [$events, $generation] = $this->generate(Channel::Sms);

        $this->assertTrue($generation->isSuccessful());
        $attempts = array_values(array_filter($events, fn (GenerationEvent $event) => $event->name === 'attempt'));
        $this->assertSame([1, 2], array_map(fn (GenerationEvent $event) => $event->data['attempt'], $attempts));

        $repair = $this->llm->requests()[1]->messages[2]['content'];
        $this->assertStringContainsString('"code":"text_too_long"', $repair);
        $this->assertStringContainsString('"shorten_by":5', $repair);
    }

    public function test_it_gives_up_after_the_repair_attempt(): void
    {
        $bad = FakeLlmClient::answer($this->smsContent('<b>Merhaba</b> {{first_name}}'));
        $this->llm->queue($bad, $bad);

        [, $generation] = $this->generate(Channel::Sms);

        $this->assertSame('content_generation_failed', $generation->failure);
        $this->assertSame('html_not_allowed', $generation->errors[0]['code']);
        $this->assertSame(2, LlmCall::query()->count());
    }

    public function test_a_refusal_and_an_unavailable_llm(): void
    {
        $this->llm->queue(FakeLlmClient::answer('', 'refusal'), new LlmUnavailable('timeout'));

        $this->assertSame('llm_refused', $this->generate(Channel::Sms)[1]->failure);

        try {
            $this->generate(Channel::Sms);
            $this->fail('Expected LlmUnavailable');
        } catch (LlmUnavailable $e) {
            $this->assertSame('timeout', $e->reason);
        }

        $this->assertSame(2, LlmCall::query()->where('valid', false)->count());
    }

    public function test_the_fake_writes_valid_content_for_both_channels(): void
    {
        $this->assertTrue($this->generate(Channel::Sms)[1]->isSuccessful());
        $this->assertTrue($this->generate(Channel::Email)[1]->isSuccessful());
    }

    /**
     * @return array{0: list<GenerationEvent>, 1: ContentGeneration}
     */
    private function generate(Channel $channel): array
    {
        $stream = $this->app->make(ContentGenerator::class)->generate($this->campaign, $channel);
        $events = iterator_to_array($stream, false);

        return [$events, $stream->getReturn()];
    }
}
