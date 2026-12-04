<?php

namespace Tests\Feature\Generation;

use App\Domain\Content\Offers\Offer;
use App\Domain\Generation\SegmentGeneration;
use App\Domain\Generation\SegmentGenerator;
use App\Domain\Llm\Fake\FakeLlmClient;
use App\Domain\Llm\LlmUnavailable;
use App\Enums\LinkType;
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
        $this->llm->queue(FakeLlmClient::answer($this->segmentAnswer($this->istanbul('istanbul'), ['Varsayım'])));

        $generation = $this->generate();

        $this->assertTrue($generation->isSuccessful());
        $this->assertSame(['İstanbul'], $generation->rule['children'][0]['value'], 'the rule is normalized');
        $this->assertSame(['Varsayım'], $generation->assumptions);
        $this->assertSame(LinkType::Home, $generation->link->type);
        $this->assertSame('fake', $generation->driver);

        $call = LlmCall::query()->sole();
        $this->assertTrue($call->valid);
        $this->assertSame(1, $call->attempt);
        $this->assertSame($this->campaign->id, $call->campaign_id);
    }

    public function test_the_request_carries_the_catalog_the_brief_and_the_unrolled_schema(): void
    {
        $this->llm->queue(FakeLlmClient::answer($this->segmentAnswer($this->istanbul())));

        $this->generate();

        $request = $this->llm->requests()[0];
        $this->assertStringContainsString('<catalog>', $request->system);
        $this->assertStringContainsString('"days_since_signup"', $request->system);
        $this->assertStringContainsString("<brief>\n{$this->campaign->brief}\n</brief>", $request->messages[0]['content']);
        $this->assertSame(['rule', 'assumptions', 'link', 'offer'], $request->schema['required']);
        $this->assertSame(['product', 'cart', 'category', 'home'], $request->schema['properties']['link']['properties']['type']['enum']);
        $this->assertSame(['none', 'percent', 'buy_x_pay_y'], $request->schema['properties']['offer']['properties']['type']['enum']);
        $this->assertSame(['group_level_1', 'group_level_2', 'group_level_3', 'condition', 'attribute', 'event', 'sequence', 'filters'],
            array_keys($request->schema['$defs']));
    }

    public function test_a_category_link_keeps_its_category_and_other_links_drop_it(): void
    {
        $this->llm->queue(
            FakeLlmClient::answer($this->segmentAnswer($this->istanbul(), [], ['type' => 'category', 'category' => 'electronics'])),
            FakeLlmClient::answer($this->segmentAnswer($this->istanbul(), [], ['type' => 'product', 'category' => 'electronics'])),
        );

        $category = $this->generate()->link;
        $product = $this->generate()->link;

        $this->assertSame([LinkType::Category, 'electronics'], [$category->type, $category->category]);
        $this->assertSame([LinkType::Product, null], [$product->type, $product->category]);
    }

    public function test_an_invalid_link_is_repaired_like_the_rule(): void
    {
        $this->llm->queue(
            FakeLlmClient::answer($this->segmentAnswer($this->istanbul(), [], ['type' => 'category', 'category' => null])),
            FakeLlmClient::answer($this->segmentAnswer($this->istanbul(), [], ['type' => 'custom', 'category' => null])),
        );

        $generation = $this->generate();

        $this->assertSame('segment_generation_failed', $generation->failure);
        [$first, $second] = LlmCall::query()->orderBy('id')->get()->all();
        $this->assertEquals(['path' => 'link.category', 'code' => 'missing_category', 'params' => []], $first->errors[0]);
        $this->assertSame('link.type', $second->errors[0]['path'], 'only the marketer can choose a custom link');
    }

    public function test_an_answer_without_a_link_is_invalid(): void
    {
        $answer = FakeLlmClient::answer($this->segmentAnswer($this->istanbul(), [], null));
        $this->llm->queue($answer, $answer);

        $this->assertSame('missing_link', $this->generate()->errors[0]['code']);
    }

    public function test_the_offer_keeps_only_the_numbers_of_its_type(): void
    {
        $this->llm->queue(
            FakeLlmClient::answer($this->segmentAnswer($this->istanbul(), [], offer: ['type' => 'percent', 'percent' => 15, 'buy' => 3, 'pay' => 2])),
            FakeLlmClient::answer($this->segmentAnswer($this->istanbul(), [], offer: ['type' => 'buy_x_pay_y', 'percent' => null, 'buy' => 3, 'pay' => 2])),
        );

        $this->assertEquals(Offer::percent(15), $this->generate()->offer);
        $this->assertEquals(Offer::buyXPayY(3, 2), $this->generate()->offer);
    }

    public function test_an_invalid_offer_is_repaired_like_the_rule(): void
    {
        $this->llm->queue(
            FakeLlmClient::answer($this->segmentAnswer($this->istanbul(), [], offer: ['type' => 'percent', 'percent' => 95, 'buy' => null, 'pay' => null])),
            FakeLlmClient::answer($this->segmentAnswer($this->istanbul(), [], offer: ['type' => 'buy_x_pay_y', 'percent' => null, 'buy' => 2, 'pay' => 3])),
        );

        $this->assertSame('segment_generation_failed', $this->generate()->failure);
        [$first, $second] = LlmCall::query()->orderBy('id')->get()->all();
        $this->assertSame(['offer.percent', 'invalid_offer_percent'], [$first->errors[0]['path'], $first->errors[0]['code']]);
        $this->assertSame('invalid_offer_quantities', $second->errors[0]['code']);
    }

    public function test_an_answer_without_an_offer_is_invalid(): void
    {
        $answer = FakeLlmClient::answer($this->segmentAnswer($this->istanbul(), [], offer: null));
        $this->llm->queue($answer, $answer);

        $this->assertSame('missing_offer', $this->generate()->errors[0]['code']);
    }

    public function test_an_invalid_answer_gets_one_repair_attempt(): void
    {
        $this->llm->queue(
            FakeLlmClient::answer($this->segmentAnswer($this->group('all', $this->attribute('income', 'in', ['high'])))),
            FakeLlmClient::answer($this->segmentAnswer($this->istanbul(), ['Düzeltildi'])),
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
        $bad = FakeLlmClient::answer($this->segmentAnswer($this->group('all', $this->attribute('income', 'in', ['high']))));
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
            FakeLlmClient::answer($this->segmentAnswer($this->istanbul())),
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
