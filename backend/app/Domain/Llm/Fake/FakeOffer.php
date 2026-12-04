<?php

namespace App\Domain\Llm\Fake;

use App\Domain\Content\Offers\Offer;
use App\Enums\OfferType;

/**
 * Reads the offer from a Turkish brief for the fake LLM (D-75, D-92), so the rule and the texts it writes name the
 * same offer: "3 al 2 öde" or a percentage such as "%15"; anything else is no offer.
 */
final class FakeOffer
{
    public static function read(string $brief): Offer
    {
        $text = mb_strtolower($brief);

        if (preg_match('/(\d{1,2})\s*al\s*(\d{1,2})\s*öde/u', $text, $match) === 1) {
            [$buy, $pay] = [(int) $match[1], (int) $match[2]];

            if (Offer::check(OfferType::BuyXPayY, null, $buy, $pay) === []) {
                return Offer::buyXPayY($buy, $pay);
            }
        }

        if (preg_match('/%\s?(\d{1,2})/u', $text, $match) === 1 && Offer::check(OfferType::Percent, (int) $match[1], null, null) === []) {
            return Offer::percent((int) $match[1]);
        }

        return Offer::none();
    }

    /**
     * The offer as a phrase the texts can carry, in lower case: "%15 indirim", "3 al 2 öde fırsatı" or, without an
     * offer, "özel fırsatlar".
     */
    public static function phrase(Offer $offer): string
    {
        return match ($offer->type) {
            OfferType::Percent => "%{$offer->percent} indirim",
            OfferType::BuyXPayY => "{$offer->buy} al {$offer->pay} öde fırsatı",
            OfferType::None => 'özel fırsatlar',
        };
    }
}
