<?php

namespace App\Enums;

/**
 * The kind of offer a campaign makes on its products, shown on the email's product cards (D-92).
 */
enum OfferType: string
{
    case None = 'none';
    /** A percentage off every product's price, e.g. "%15 indirim". */
    case Percent = 'percent';
    /** Buy a number of products, pay for fewer, e.g. "3 al 2 öde". */
    case BuyXPayY = 'buy_x_pay_y';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $type) => $type->value, self::cases());
    }
}
