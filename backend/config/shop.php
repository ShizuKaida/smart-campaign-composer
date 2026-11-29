<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Shop
    |--------------------------------------------------------------------------
    |
    | The fake shop that product pages and campaign links point to. The reserved example.com domain keeps every
    | link fake (D-02).
    |
    */

    'url' => rtrim(env('SHOP_URL', 'https://shop.example.com'), '/'),

    // Shown at the top and bottom of campaign emails.
    'name' => env('SHOP_NAME', 'Örnek Mağaza'),

    /*
    |--------------------------------------------------------------------------
    | Campaign links
    |--------------------------------------------------------------------------
    |
    | Pages a campaign's {{link}} can open (D-79). The backend builds every link; Claude never writes a URL (D-32).
    | A marketer's custom link must be on the shop's host, a subdomain of it, or one of the extra hosts below.
    |
    */

    'paths' => [
        'product' => '/productDetails?productId={product}',
        'cart' => '/cart',
        'category' => '/category?slug={category}',
    ],

    'link_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('CAMPAIGN_LINK_HOSTS', ''))))),

    // How far back a recipient's interest in a product is looked for when the rule has no time window.
    'interest_window_days' => 30,

];
