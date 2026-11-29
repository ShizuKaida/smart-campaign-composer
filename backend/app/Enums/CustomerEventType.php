<?php

namespace App\Enums;

/**
 * Behavior stored in `customer_events`. Purchases are orders, not events (D-65).
 */
enum CustomerEventType: string
{
    case ProductView = 'product_view';
    case CartAdd = 'cart_add';
}
