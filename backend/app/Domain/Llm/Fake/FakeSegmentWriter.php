<?php

namespace App\Domain\Llm\Fake;

use App\Domain\Catalog\Cities;
use App\Enums\CustomerEventType;

/**
 * Writes a plausible segment answer from simple patterns in a Turkish brief, so the app works without an API key
 * (D-75). It recognizes city names, "son N gün", age ranges, carts and purchases; anything else falls back to
 * "viewed a product recently". The assumptions say the rule came from the fake.
 */
final class FakeSegmentWriter
{
    private const DEFAULT_WINDOW_DAYS = 30;

    /**
     * @return array{rule: array<string, mixed>, assumptions: list<string>}
     */
    public function write(string $brief): array
    {
        $text = mb_strtolower($brief);
        $days = preg_match('/son\s+(\d{1,3})\s+gün/u', $text, $match) === 1 ? max(1, min(365, (int) $match[1])) : self::DEFAULT_WINDOW_DAYS;

        $children = [];
        $assumptions = ['Bu kural sahte LLM tarafından basit kalıplarla üretildi; gerçek Claude brief\'i farklı yorumlayabilir.'];

        $cities = $this->cities($brief);

        if ($cities !== []) {
            $children[] = ['type' => 'attribute', 'field' => 'city', 'op' => 'in', 'value' => $cities];
        }

        if (preg_match('/(\d{2})\s*[-–]\s*(\d{2})\s*yaş/u', $text, $age) === 1) {
            $children[] = ['type' => 'attribute', 'field' => 'age', 'op' => 'between', 'value' => [(int) $age[1], (int) $age[2]]];
        }

        if (str_contains($text, 'sepet')) {
            $children[] = $this->event(CustomerEventType::CartAdd->value, $days, 'gte', 1);
            $children[] = $this->event('purchase', $days, 'eq', 0);
            $assumptions[] = "\"Alışveriş yapmayan\" ifadesi son {$days} günde hiç sipariş vermemiş olarak yorumlandı.";
        } elseif (preg_match('/satın al|sipariş ver|alışveriş yap/u', $text) === 1) {
            $children[] = $this->event('purchase', $days, 'gte', 1);
            $assumptions[] = "Son {$days} günde en az bir sipariş vermiş müşteriler seçildi.";
        }

        if (count($children) === count(array_filter($children, fn (array $child) => $child['type'] === 'attribute'))) {
            $children[] = $this->event(CustomerEventType::ProductView->value, $days, 'gte', 1);
            $assumptions[] = "Brief'te davranış belirtilmediği için son {$days} günde ürün gezmiş müşteriler seçildi.";
        }

        return [
            'rule' => ['type' => 'group', 'match' => 'all', 'children' => $children],
            'assumptions' => $assumptions,
        ];
    }

    /**
     * Words that are province names, also with Turkish suffixes such as "İstanbul'daki".
     *
     * @return list<string>
     */
    private function cities(string $brief): array
    {
        $cities = [];

        foreach (preg_split('/[\s,.;:!?()"]+/u', $brief) as $word) {
            $city = Cities::normalize(explode("'", str_replace('’', "'", $word))[0]);

            if ($city !== null && ! in_array($city, $cities, true)) {
                $cities[] = $city;
            }
        }

        return $cities;
    }

    /**
     * @return array<string, mixed>
     */
    private function event(string $event, int $days, string $op, int $value): array
    {
        return ['type' => 'event', 'event' => $event, 'within_days' => $days, 'aggregate' => 'count', 'op' => $op, 'value' => $value];
    }
}
