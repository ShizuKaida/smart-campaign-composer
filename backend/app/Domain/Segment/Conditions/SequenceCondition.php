<?php

namespace App\Domain\Segment\Conditions;

use App\Domain\Catalog\Catalog;
use App\Domain\Segment\RuleErrors;
use App\Enums\CustomerEventType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A first event in the last N days that was not followed by a second one, e.g. a product added to the cart and not
 * bought afterwards (D-67, D-68). The customer matches when at least one such first event exists.
 */
final class SequenceCondition implements ConditionType
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly ProductFilters $filters,
    ) {}

    public function type(): string
    {
        return 'sequence';
    }

    public function validate(array $condition, string $path, RuleErrors $errors): array
    {
        $allowed = $this->catalog->sequenceEvents();
        $first = $condition['first'];
        $then = $condition['not_followed_by'];

        foreach (['first' => $first['event'], 'not_followed_by' => $then['event']] as $step => $event) {
            if (! in_array($event, $allowed[$step], true)) {
                $errors->add(RuleErrors::path(RuleErrors::path($path, $step), 'event'), 'unknown_event', [
                    'event' => $event,
                    'allowed' => $allowed[$step],
                ]);
            }
        }

        if ($first['event'] === $then['event']) {
            $errors->add($path, 'invalid_sequence', ['first' => $first['event'], 'not_followed_by' => $then['event']]);
        }

        Window::check($first['within_days'], RuleErrors::path($path, 'first.within_days'), $errors);

        if (isset($then['within_days'])) {
            Window::check($then['within_days'], RuleErrors::path($path, 'not_followed_by.within_days'), $errors);
        }

        $filters = $this->filters->validate($first['filters'] ?? [], RuleErrors::path($path, 'first.filters'), $errors);
        unset($condition['first']['filters']);

        if ($filters !== []) {
            $condition['first']['filters'] = $filters;
        }

        return $condition;
    }

    public function apply(Builder $query, array $condition): void
    {
        $first = $condition['first'];
        $then = $condition['not_followed_by'];

        $query->whereExists(function (QueryBuilder $firstEvents) use ($first, $then) {
            $firstEvents->from('customer_events as first_event')
                ->whereColumn('first_event.customer_id', 'customers.id')
                ->where('first_event.type', $first['event'])
                ->where('first_event.occurred_at', '>=', Window::since($first['within_days']));

            $this->filters->apply($firstEvents, 'first_event.product_id', $first['filters'] ?? []);

            $firstEvents->whereNotExists(fn (QueryBuilder $later) => $then['event'] === Catalog::PURCHASE
                ? $this->laterPurchase($later, $then)
                : $this->laterCartAdd($later, $then));
        });
    }

    /**
     * @param  array{same_product: bool, within_days?: int}  $then
     */
    private function laterPurchase(QueryBuilder $query, array $then): void
    {
        $query->from('order_items as later_item')
            ->join('orders as later_order', 'later_order.id', '=', 'later_item.order_id')
            ->whereColumn('later_order.customer_id', 'first_event.customer_id')
            ->whereColumn('later_order.placed_at', '>', 'first_event.occurred_at');

        if ($then['same_product']) {
            $query->whereColumn('later_item.product_id', 'first_event.product_id');
        }

        if (isset($then['within_days'])) {
            $query->whereRaw("later_order.placed_at <= first_event.occurred_at + (? * interval '1 day')", [$then['within_days']]);
        }
    }

    /**
     * @param  array{same_product: bool, within_days?: int}  $then
     */
    private function laterCartAdd(QueryBuilder $query, array $then): void
    {
        $query->from('customer_events as later_event')
            ->whereColumn('later_event.customer_id', 'first_event.customer_id')
            ->where('later_event.type', CustomerEventType::CartAdd->value)
            ->whereColumn('later_event.occurred_at', '>', 'first_event.occurred_at');

        if ($then['same_product']) {
            $query->whereColumn('later_event.product_id', 'first_event.product_id');
        }

        if (isset($then['within_days'])) {
            $query->whereRaw("later_event.occurred_at <= first_event.occurred_at + (? * interval '1 day')", [$then['within_days']]);
        }
    }
}
