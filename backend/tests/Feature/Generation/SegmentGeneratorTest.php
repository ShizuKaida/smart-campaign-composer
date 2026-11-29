<?php

namespace Tests\Feature\Generation;

use App\Domain\Generation\SegmentGeneration;
use App\Domain\Generation\SegmentGenerator;
use App\Domain\Llm\Fake\FakeLlmClient;
use App\Domain\Llm\LlmUnavailable;
use App\Models\Campaign;
use App\Models\LlmCall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSegmentRules;
use Tests\TestCase;

class SegmentGeneratorTest extends TestCase
{
    use BuildsSegmentRules, RefreshDatabase;

    private FakeLlmClient $llm;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->llm = $this->app->make(FakeLlmClient::class);
        $this->campaign = Campaign::factory()->create();
    }

    public function test_a_valid_answer_is_accepted_and_logged(): void
    {
        $this->llm->queue(FakeLlmClient::answer(['rule' => $this->istanbul('istanbul'), 'assumptions' => ['Varsayım']]));

        $generation = $this->generate();

        $this->assertTrue($generation->isSuccessful());
        $this->assertSame(['İstanbul'], $generation->rule['children'][0]['value'], 'the rule is normalized');
        $this->assertSame(['Varsayım'], $generation->assumptions);
        $this->assertSame('fake', $generation->driver);

        $call = LlmCall::query()->sole();
        $this->assertTrue($call->valid);
        $this->assertSame(1, $call->attempt);
        $this->assertSame($this->campaign->id, $call->campaign_id);
    }

    public function test_the_request_carries_the_catalog_the_brief_and_the_unrolled_schema(): void
    {
        $this->llm->queue(FakeLlmClient::answer(['rule' => $this->istanbul(), 'assumptions' => []]));

        $this->generate();

        $request = $this->llm->requests()[0];
        $this->assertStringContainsString('<catalog>', $request->system);
        $this->assertStringContainsString('"days_since_signup"', $request->system);
        $this->assertStringContainsString("<brief>\n{$this->campaign->brief}\n</brief>", $request->messages[0]['content']);
        $this->assertSame(['rule', 'assumptions'], $request->schema['required']);
        $this->assertSame(['group_level_1', 'group_level_2', 'group_level_3', 'condition', 'attribute', 'event', 'sequence', 'filters'],
            array_keys($request->schema['$defs']));
    }

    public function test_an_invalid_answer_gets_one_repair_attempt(): void
    {
        $this->llm->queue(
            FakeLlmClient::answer(['rule' => $this->group('all', $this->attribute('gender', 'in', ['female'])), 'assumptions' => []]),
            FakeLlmClient::answer(['rule' => $this->istanbul(), 'assumptions' => ['Düzeltildi']]),
        );

        $generation = $this->generate();

        $this->assertTrue($generation->isSuccessful());
        $this->assertSame(['Düzeltildi'], $generation->assumptions);

        [$first, $second] = LlmCall::query()->orderBy('id')->get()->all();
        $this->assertFalse($first->valid);
        $this->assertSame('rule.children[0].field', $first->errors[0]['path']);
        $this->assertSame('unknown_field', $first->errors[0]['code']);
        $this->assertTrue($second->valid);
        $this->assertSame(2, $second->attempt);

        $repair = $this->llm->requests()[1]->messages;
        $this->assertSame(['user', 'assistant', 'user'], array_column($repair, 'role'));
        $this->assertStringContainsString('unknown_field', $repair[2]['content']);
    }

    public function test_it_gives_up_after_the_repair_attempt(): void
    {
        $bad = FakeLlmClient::answer(['rule' => $this->group('all', $this->attribute('gender', 'in', ['female'])), 'assumptions' => []]);
        $this->llm->queue($bad, $bad);

        $generation = $this->generate();

        $this->assertFalse($generation->isSuccessful());
        $this->assertSame('segment_generation_failed', $generation->failure);
        $this->assertSame('unknown_field', $generation->errors[0]['code']);
        $this->assertSame(2, LlmCall::query()->count());
    }

    public function test_text_that_is_not_json_is_repaired(): void
    {
        $this->llm->queue(
            FakeLlmClient::answer('Sorry, here is the rule: ...'),
            FakeLlmClient::answer(['rule' => $this->istanbul(), 'assumptions' => []]),
        );

        $this->assertTrue($this->generate()->isSuccessful());
        $this->assertSame('invalid_json', LlmCall::query()->orderBy('id')->first()->errors[0]['code']);
    }

    public function test_a_refusal_is_not_retried(): void
    {
        $this->llm->queue(FakeLlmClient::answer('', 'refusal'));

        $generation = $this->generate();

        $this->assertSame('llm_refused', $generation->failure);
        $this->assertSame(1, LlmCall::query()->count());
    }

    public function test_an_unavailable_llm_is_logged_and_reported(): void
    {
        $this->llm->queue(new LlmUnavailable('rate_limited'));

        try {
            $this->generate();
            $this->fail('Expected LlmUnavailable');
        } catch (LlmUnavailable $e) {
            $this->assertSame('rate_limited', $e->reason);
        }

        $call = LlmCall::query()->sole();
        $this->assertFalse($call->valid);
        $this->assertSame('rate_limited', $call->errors[0]['params']['reason']);
    }

    private function generate(): SegmentGeneration
    {
        return $this->app->make(SegmentGenerator::class)->generate($this->campaign);
    }

    /**
     * @return array<string, mixed>
     */
    private function istanbul(string $spelling = 'İstanbul'): array
    {
        return $this->group('all', $this->attribute('city', 'in', [$spelling]));
    }
}
