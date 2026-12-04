<?php

namespace App\Domain\Llm\Fake;

use App\Domain\Catalog\Cities;
use App\Domain\Content\Offers\Offer;
use App\Enums\CustomerEventType;
use App\Enums\LinkType;
use App\Enums\OfferType;

/**
 * Writes a plausible segment answer from simple patterns in a Turkish brief, so the app works without an API key
 * (D-75). It recognizes city names, "son N gün", age ranges, carts, purchases and offers; anything else falls back to
 * "viewed a product recently". The assumptions say the rule came from the fake.
 */
final class FakeSegmentWriter
{
    private const DEFAULT_WINDOW_DAYS = 30;

    /** Words in a brief that point to one product category. */
    private const CATEGORY_WORDS = [
        'electronics' => '/elektronik/u',
        'beauty' => '/kozmetik|makyaj|güzellik/u',
        'home' => '/dekorasyon|mobilya|ev ürün/u',
        'fashion' => '/giyim|kıyafet|moda/u',
        'shoes_and_accessories' => '/ayakkabı|aksesuar|çanta/u',
        'sports' => '/spor/u',
        'groceries' => '/market|gıda/u',
    ];

    /**
     * @return array{rule: array<string, mixed>, assumptions: list<string>, link: array{type: string, category: ?string}, offer: array{type: string, percent: ?int, buy: ?int, pay: ?int}}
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

        $women = preg_match('/kadın/u', $text) === 1;
        $men = preg_match('/erkek/u', $text) === 1;

        if ($women !== $men) {
            $children[] = ['type' => 'attribute', 'field' => 'gender', 'op' => 'in', 'value' => [$women ? 'female' : 'male']];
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

        [$link, $linkAssumption] = $this->link($text);
        $assumptions[] = $linkAssumption;

        return [
            'rule' => ['type' => 'group', 'match' => 'all', 'children' => $children],
            'assumptions' => $assumptions,
            'link' => $link,
            'offer' => $this->offer($text),
        ];
    }

    /**
     * "3 al 2 öde" or a percentage such as "%15" (D-92); anything else is no offer.
     *
     * @return array{type: string, percent: ?int, buy: ?int, pay: ?int}
     */
    private function offer(string $text): array
    {
        if (preg_match('/(\d{1,2})\s*al\s*(\d{1,2})\s*öde/u', $text, $match) === 1 && (int) $match[2] >= 1 && (int) $match[1] > (int) $match[2] && (int) $match[1] <= Offer::MAX_BUY) {
            return ['type' => OfferType::BuyXPayY->value, 'percent' => null, 'buy' => (int) $match[1], 'pay' => (int) $match[2]];
        }

        if (preg_match('/%\s?(\d{1,2})/u', $text, $match) === 1 && (int) $match[1] >= Offer::MIN_PERCENT && (int) $match[1] <= Offer::MAX_PERCENT) {
            return ['type' => OfferType::Percent->value, 'percent' => (int) $match[1], 'buy' => null, 'pay' => null];
        }

        return ['type' => OfferType::None->value, 'percent' => null, 'buy' => null, 'pay' => null];
    }

    /**
     * A category word gives a category page, a cart or viewed products give each customer's product, anything else
     * the home page (D-79).
     *
     * @return array{0: array{type: string, category: ?string}, 1: string}
     */
    private function link(string $text): array
    {
        foreach (self::CATEGORY_WORDS as $category => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return [['type' => LinkType::Category->value, 'category' => $category], 'Link, kampanyanın kategorisinin sayfasını açar.'];
            }
        }

        if (preg_match('/sepet|baktı|görüntüle|incele/u', $text) === 1) {
            return [['type' => LinkType::Product->value, 'category' => null], 'Link, her müşterinin ilgilendiği ürünün sayfasını açar.'];
        }

        return [['type' => LinkType::Home->value, 'category' => null], 'Link, mağazanın ana sayfasını açar.'];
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
