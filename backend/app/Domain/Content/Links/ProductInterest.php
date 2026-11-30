<?php

namespace App\Domain\Content\Links;

use App\Domain\Catalog\Catalog;

/**
 * Which products count as what a recipient is interested in, read from the campaign's segment rule (D-79): the widest
 * time window of its behavior conditions and the product filters of those that have one. A product is of interest
 * when it matches one condition's filters; within a condition, categories and products must both match, as they do in
 * the segment. Conditions under a `none` group describe behavior the audience does not have, so they are skipped.
 */
final readonly class ProductInterest
{
    /**
     * @param  list<array{categories?: list<string>, product_ids?: list<int>}>  $filters  one entry per filtering condition
     */
    public function __construct(
        public int $windowDays,
        public array $filters = [],
    ) {}

    /**
     * @param  array<string, mixed>|null  $rule  a validated segment rule
     */
    public static function fromRule(?array $rule, int $defaultWindowDays): self
    {
        $windows = [];
        $filters = [];

        if ($rule !== null) {
            self::collect($rule, $windows, $filters);
        }

        return new self(
            $windows === [] ? $defaultWindowDays : min(max($windows), Catalog::MAX_WINDOW_DAYS),
            $filters,
        );
    }

    public function filtersProducts(): bool
    {
        return $this->filters !== [];
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  list<int>  $windows
     * @param  list<array{categories?: list<string>, product_ids?: list<int>}>  $filters
     */
    private static function collect(array $node, array &$windows, array &$filters): void
    {
        $condition = null;

        switch ($node['type']) {
            case 'group':
                if ($node['match'] !== 'none') {
                    foreach ($node['children'] as $child) {
                        self::collect($child, $windows, $filters);
                    }
                }

                return;
            case 'event':
                $windows[] = $node['within_days'];
                $condition = $node['filters'] ?? null;
                break;
            case 'sequence':
                $windows[] = $node['first']['within_days'];
                $condition = $node['first']['filters'] ?? null;
                break;
        }

        $set = array_filter([
            'categories' => $condition['categories'] ?? [],
            'product_ids' => $condition['product_ids'] ?? [],
        ]);

        if ($set !== [] && ! in_array($set, $filters, true)) {
            $filters[] = $set;
        }
    }
}
