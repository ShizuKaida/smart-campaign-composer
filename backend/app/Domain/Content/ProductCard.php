<?php

namespace App\Domain\Content;

/**
 * A product as the email shows it (D-23): its image, name and price, linking to its page. The link is built by the
 * backend like every other link (D-32).
 */
final readonly class ProductCard
{
    public function __construct(
        public string $name,
        public float $price,
        public string $imageUrl,
        public string $url,
    ) {}
}
