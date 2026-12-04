<?php

namespace App\Domain\Content\Offers;

use App\Enums\OfferType;
use App\Models\Campaign;

/**
 * The offer a campaign makes on its products (D-92): a percentage off, or "buy X, pay for Y". The email shows it on
 * every product card; the texts still say it in their own words.
 */
final readonly class Offer
{
    public const MIN_PERCENT = 1;

    public const MAX_PERCENT = 90;

    public const MAX_BUY = 10;

    public function __construct(
        public OfferType $type = OfferType::None,
        public ?int $percent = null,
        public ?int $buy = null,
        public ?int $pay = null,
    ) {}

    public static function none(): self
    {
        return new self;
    }

    public static function percent(int $percent): self
    {
        return new self(OfferType::Percent, percent: $percent);
    }

    public static function buyXPayY(int $buy, int $pay): self
    {
        return new self(OfferType::BuyXPayY, buy: $buy, pay: $pay);
    }

    /**
     * A campaign without an offer yet has none.
     */
    public static function of(Campaign $campaign): self
    {
        return match ($campaign->offer_type) {
            OfferType::Percent => self::percent((int) $campaign->offer_percent),
            OfferType::BuyXPayY => self::buyXPayY((int) $campaign->offer_buy, (int) $campaign->offer_pay),
            default => self::none(),
        };
    }

    /**
     * The problems with an offer's numbers, as error codes with parameters (D-56).
     *
     * @return list<array{path: string, code: string, params: array<string, mixed>}>
     */
    public static function check(OfferType $type, mixed $percent, mixed $buy, mixed $pay, string $path = 'offer'): array
    {
        if ($type === OfferType::Percent && (! is_int($percent) || $percent < self::MIN_PERCENT || $percent > self::MAX_PERCENT)) {
            return [['path' => "{$path}.percent", 'code' => 'invalid_offer_percent', 'params' => ['min' => self::MIN_PERCENT, 'max' => self::MAX_PERCENT]]];
        }

        if ($type === OfferType::BuyXPayY && (! is_int($buy) || ! is_int($pay) || $pay < 1 || $buy <= $pay || $buy > self::MAX_BUY)) {
            return [['path' => "{$path}.buy", 'code' => 'invalid_offer_quantities', 'params' => ['max' => self::MAX_BUY]]];
        }

        return [];
    }

    /**
     * The price after a percentage offer; null when the offer does not change a single product's price.
     */
    public function priceAfter(float $price): ?float
    {
        return $this->type === OfferType::Percent ? round($price * (100 - $this->percent) / 100, 2) : null;
    }

    /**
     * The short Turkish label on a product card (the email is in Turkish, like its texts).
     */
    public function label(): ?string
    {
        return match ($this->type) {
            OfferType::Percent => "%{$this->percent} indirim",
            OfferType::BuyXPayY => "{$this->buy} al {$this->pay} öde",
            OfferType::None => null,
        };
    }

    /**
     * @return array{offer_type: ?OfferType, offer_percent: ?int, offer_buy: ?int, offer_pay: ?int}
     */
    public function toColumns(): array
    {
        return [
            'offer_type' => $this->type === OfferType::None ? null : $this->type,
            'offer_percent' => $this->percent,
            'offer_buy' => $this->buy,
            'offer_pay' => $this->pay,
        ];
    }

    /**
     * @return array{type: string, percent: ?int, buy: ?int, pay: ?int}
     */
    public function toArray(): array
    {
        return ['type' => $this->type->value, 'percent' => $this->percent, 'buy' => $this->buy, 'pay' => $this->pay];
    }
}
