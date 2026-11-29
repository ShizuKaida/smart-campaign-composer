<?php

namespace Tests\Feature\Llm;

use App\Domain\Llm\Fake\FakeSegmentWriter;
use App\Domain\Segment\SegmentRuleValidator;
use Tests\TestCase;

class FakeSegmentWriterTest extends TestCase
{
    public function test_the_sample_brief_becomes_a_valid_abandoned_cart_rule(): void
    {
        $answer = $this->write("Son 30 günde sepetine ürün ekleyip alışveriş yapmayan İstanbul'daki kullanıcılara %30 indirim hatırlatması gönder.");

        $this->assertSame([
            ['type' => 'attribute', 'field' => 'city', 'op' => 'in', 'value' => ['İstanbul']],
            ['type' => 'event', 'event' => 'cart_add', 'within_days' => 30, 'aggregate' => 'count', 'op' => 'gte', 'value' => 1],
            ['type' => 'event', 'event' => 'purchase', 'within_days' => 30, 'aggregate' => 'count', 'op' => 'eq', 'value' => 0],
        ], $answer['rule']['children']);
        $this->assertStringContainsString('sahte LLM', $answer['assumptions'][0]);
    }

    public function test_cities_ages_windows_and_purchases_are_recognized(): void
    {
        $answer = $this->write('Son 7 günde sipariş veren Ankara ve izmir’deki 25-40 yaş arası müşterilere teşekkür mesajı.');

        $this->assertSame([
            ['type' => 'attribute', 'field' => 'city', 'op' => 'in', 'value' => ['Ankara', 'İzmir']],
            ['type' => 'attribute', 'field' => 'age', 'op' => 'between', 'value' => [25, 40]],
            ['type' => 'event', 'event' => 'purchase', 'within_days' => 7, 'aggregate' => 'count', 'op' => 'gte', 'value' => 1],
        ], $answer['rule']['children']);
    }

    public function test_a_brief_without_behavior_falls_back_to_recent_product_views(): void
    {
        $answer = $this->write('Yeni sezon ürünlerimizi duyuralım.');

        $this->assertSame(
            [['type' => 'event', 'event' => 'product_view', 'within_days' => 30, 'aggregate' => 'count', 'op' => 'gte', 'value' => 1]],
            $answer['rule']['children'],
        );
    }

    public function test_the_link_follows_the_brief(): void
    {
        $this->assertSame(['type' => 'product', 'category' => null], $this->write('Sepetinde ürün unutanlara hatırlatma.')['link']);
        $this->assertSame(['type' => 'category', 'category' => 'electronics'], $this->write('Elektronik ürünlerde kış indirimi.')['link']);
        $this->assertSame(['type' => 'home', 'category' => null], $this->write('Yeni sezon ürünlerimizi duyuralım.')['link']);
    }

    /**
     * @return array{rule: array<string, mixed>, assumptions: list<string>, link: array{type: string, category: ?string}}
     */
    private function write(string $brief): array
    {
        $answer = $this->app->make(FakeSegmentWriter::class)->write($brief);
        $result = $this->app->make(SegmentRuleValidator::class)->validate($answer['rule']);

        $this->assertTrue($result->isValid(), json_encode($result->errors()));

        return $answer;
    }
}
