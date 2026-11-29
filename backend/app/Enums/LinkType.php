<?php

namespace App\Enums;

/**
 * Which page a campaign's {{link}} opens (D-79). Claude proposes one of the first four from the brief; only the
 * marketer can choose a custom address.
 */
enum LinkType: string
{
    /** The product the recipient is interested in; the shop's home page when there is none. */
    case Product = 'product';
    case Cart = 'cart';
    case Category = 'category';
    case Home = 'home';
    case Custom = 'custom';

    /**
     * @return list<string>
     */
    public static function proposable(): array
    {
        return [self::Product->value, self::Cart->value, self::Category->value, self::Home->value];
    }
}
