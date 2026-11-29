<?php

namespace App\Domain\Segment\Conditions;

use App\Domain\Catalog\Catalog;
use App\Domain\Segment\RuleErrors;
use App\Models\Product;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * The category and product filters shared by event and sequence conditions.
 */
final class ProductFilters
{
    public function __construct(private readonly Catalog $catalog) {}

    /**
     * @param  array{categories?: list<string>, product_ids?: list<int>}  $filters
     * @return array{categories?: list<string>, product_ids?: list<int>}
     */
    public function validate(array $filters, string $path, RuleErrors $errors): array
    {
        foreach ($filters['categories'] ?? [] as $index => $category) {
            if (! in_array($category, $this->catalog->categories(), true)) {
                $errors->add(RuleErrors::path("{$path}.categories", $index), 'unknown_category', ['category' => $category]);
            }
        }

        if (isset($filters['product_ids'])) {
            $existing = Product::query()->whereIn('id', $filters['product_ids'])->pluck('id')->all();

            foreach ($filters['product_ids'] as $index => $productId) {
                if (! in_array($productId, $existing, true)) {
                    $errors->add(RuleErrors::path("{$path}.product_ids", $index), 'unknown_product', ['product_id' => $productId]);
                }
            }
        }

        return array_filter([
            'categories' => isset($filters['categories']) ? array_values(array_unique($filters['categories'])) : null,
            'product_ids' => isset($filters['product_ids']) ? array_values(array_unique($filters['product_ids'])) : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * Restricts a query to rows whose product column matches the filters.
     *
     * @param  array{categories?: list<string>, product_ids?: list<int>}  $filters
     */
    public function apply(Builder $query, string $productColumn, array $filters): void
    {
        if (isset($filters['product_ids'])) {
            $query->whereIn($productColumn, $filters['product_ids']);
        }

        if (isset($filters['categories'])) {
            $query->whereIn($productColumn, Product::query()->select('id')->whereIn('category', $filters['categories']));
        }
    }
}
