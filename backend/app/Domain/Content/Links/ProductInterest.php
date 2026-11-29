<?php

namespace App\Domain\Content\Links;

use App\Domain\Catalog\Catalog;

/**
 * Which products count as what a recipient is interested in, read from the campaign's segment rule (D-79): the widest
 * time window of its behavior conditions and the categories or products they filter on. Conditions under a `none`
 * group describe behavior the audience does not have, so they are skipped.
 */
final readonly class ProductInterest
{
    /**
     * @param  list<string>  $categories
     * @param  list<int>  $productIds
     */
    public function __construct(
        public int $windowDays,
        public array $categories = [],
        public array $productIds = [],
    ) {}

    /**
     * @param  array<string, mixed>|null  $rule  a validated segment rule
     */
    public static function fromRule(?array $rule, int $defaultWindowDays): self
    {
        $windows = [];
        $categories = [];
        $productIds = [];

        if ($rule !== null) {
            self::collect($rule, $windows, $categories, $productIds);
        }

        return new self(
            $windows === [] ? $defaultWindowDays : min(max($windows), Catalog::MAX_WINDOW_DAYS),
            array_values(array_unique($categories)),
            array_values(array_unique($productIds)),
        );
    }

    public function filtersProducts(): bool
    {
        return $this->categories !== [] || $this->productIds !== [];
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  list<int>  $windows
     * @param  list<string>  $categories
     * @param  list<int>  $productIds
     */
    private static function collect(array $node, array &$windows, array &$categories, array &$productIds): void
    {
        $filters = null;

        switch ($node['type']) {
            case 'group':
                if ($node['match'] !== 'none') {
                    foreach ($node['children'] as $child) {
                        self::collect($child, $windows, $categories, $productIds);
                    }
                }

                return;
            case 'event':
                $windows[] = $node['within_days'];
                $filters = $node['filters'] ?? null;
                break;
            case 'sequence':
                $windows[] = $node['first']['within_days'];
                $filters = $node['first']['filters'] ?? null;
                break;
        }

        array_push($categories, ...($filters['categories'] ?? []));
        array_push($productIds, ...($filters['product_ids'] ?? []));
    }
}
