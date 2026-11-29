<?php

namespace App\Domain\Segment\Conditions;

use App\Domain\Catalog\Catalog;
use App\Domain\Segment\RuleErrors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * How often a behavior happened in the last N days, or its total amount (D-68).
 * Product views and cart additions are read from `customer_events`, purchases from the order tables (D-65).
 */
final class EventCondition implements ConditionType
{
    private const SQL_OPERATORS = ['eq' => '=', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='];

    public function __construct(
        private readonly Catalog $catalog,
        private readonly ProductFilters $filters,
    ) {}

    public function type(): string
    {
        return 'event';
    }

    public function validate(array $condition, string $path, RuleErrors $errors): array
    {
        $event = $this->catalog->events()[$condition['event']] ?? null;

        if ($event === null) {
            $errors->add(RuleErrors::path($path, 'event'), 'unknown_event', ['event' => $condition['event']]);

            return $condition;
        }

        if (! in_array($condition['aggregate'], $event['aggregates'], true)) {
            $errors->add(RuleErrors::path($path, 'aggregate'), 'aggregate_not_allowed', [
                'event' => $condition['event'],
                'aggregate' => $condition['aggregate'],
                'allowed' => $event['aggregates'],
            ]);
        }

        Window::check($condition['within_days'], RuleErrors::path($path, 'within_days'), $errors);

        $value = $condition['value'];
        $validValue = $condition['aggregate'] === 'count' ? is_int($value) && $value >= 0 : $value >= 0;

        if (! $validValue) {
            $errors->add(RuleErrors::path($path, 'value'), 'invalid_value', ['aggregate' => $condition['aggregate']]);
        }

        $filters = $this->filters->validate($condition['filters'] ?? [], RuleErrors::path($path, 'filters'), $errors);
        unset($condition['filters']);

        return $filters === [] ? $condition : $condition + ['filters' => $filters];
    }

    public function apply(Builder $query, array $condition): void
    {
        $since = Window::since($condition['within_days']);
        $operator = self::SQL_OPERATORS[$condition['op']];
        $filters = $condition['filters'] ?? [];

        if ($condition['event'] !== Catalog::PURCHASE) {
            $query->whereHas('events', function (Builder $events) use ($condition, $since, $filters) {
                $events->where('type', $condition['event'])->where('occurred_at', '>=', $since);
                $this->filters->apply($events, 'product_id', $filters);
            }, $operator, $condition['value']);

            return;
        }

        if ($condition['aggregate'] === 'count') {
            // Orders, not items: an order with three matching products counts once (D-65).
            $query->whereHas('orders', function (Builder $orders) use ($since, $filters) {
                $orders->where('placed_at', '>=', $since);

                if ($filters !== []) {
                    $orders->whereHas('items', fn (Builder $items) => $this->filters->apply($items, 'product_id', $filters));
                }
            }, $operator, $condition['value']);

            return;
        }

        $spent = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereColumn('orders.customer_id', 'customers.id')
            ->where('orders.placed_at', '>=', $since)
            ->selectRaw('coalesce(sum(order_items.line_total), 0)');

        $this->filters->apply($spent, 'order_items.product_id', $filters);

        $query->where($spent, $operator, $condition['value']);
    }
}
