<?php

namespace App\Domain\Catalog;

use App\Enums\CustomerEventType;
use App\Enums\Gender;
use App\Enums\ProductCategory;

/**
 * What a segment rule can query (D-68). The validator, the rule editor (through the API) and the prompt sent to
 * Claude all read this one definition.
 */
final class Catalog
{
    public const MAX_DEPTH = 3;

    public const MAX_CONDITIONS = 20;

    public const MIN_WINDOW_DAYS = 1;

    public const MAX_WINDOW_DAYS = 365;

    public const PURCHASE = 'purchase';

    private const NUMBER_OPERATORS = ['eq', 'gt', 'gte', 'lt', 'lte', 'between'];

    public const AGGREGATE_OPERATORS = ['eq', 'gt', 'gte', 'lt', 'lte'];

    /**
     * @return array<string, array{type: string, operators: list<string>, values?: list<string>, min?: int, max?: int}>
     */
    public function attributes(): array
    {
        return [
            'city' => ['type' => 'enum', 'operators' => ['in', 'not_in'], 'values' => Cities::ALL],
            'gender' => ['type' => 'enum', 'operators' => ['in', 'not_in'], 'values' => Gender::values()],
            'age' => ['type' => 'number', 'operators' => self::NUMBER_OPERATORS, 'min' => 0, 'max' => 120],
            'days_since_signup' => ['type' => 'number', 'operators' => self::NUMBER_OPERATORS, 'min' => 0, 'max' => 36500],
        ];
    }

    /**
     * Product views and cart additions come from `customer_events`; purchases from the order tables (D-65).
     *
     * @return array<string, array{aggregates: list<string>, filters: list<string>}>
     */
    public function events(): array
    {
        $filters = ['categories', 'product_ids'];

        return [
            CustomerEventType::ProductView->value => ['aggregates' => ['count'], 'filters' => $filters],
            CustomerEventType::CartAdd->value => ['aggregates' => ['count'], 'filters' => $filters],
            self::PURCHASE => ['aggregates' => ['count', 'total_amount'], 'filters' => $filters],
        ];
    }

    /**
     * @return array{first: list<string>, not_followed_by: list<string>}
     */
    public function sequenceEvents(): array
    {
        return [
            'first' => [CustomerEventType::ProductView->value, CustomerEventType::CartAdd->value],
            'not_followed_by' => [CustomerEventType::CartAdd->value, self::PURCHASE],
        ];
    }

    /**
     * @return list<string>
     */
    public function categories(): array
    {
        return array_map(fn (ProductCategory $category) => $category->value, ProductCategory::cases());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'limits' => [
                'max_depth' => self::MAX_DEPTH,
                'max_conditions' => self::MAX_CONDITIONS,
                'min_window_days' => self::MIN_WINDOW_DAYS,
                'max_window_days' => self::MAX_WINDOW_DAYS,
            ],
            'group_matches' => ['all', 'any', 'none'],
            'attributes' => $this->attributes(),
            'events' => $this->events(),
            'aggregate_operators' => self::AGGREGATE_OPERATORS,
            'sequence_events' => $this->sequenceEvents(),
            'categories' => $this->categories(),
        ];
    }
}
