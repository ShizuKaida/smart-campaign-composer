<?php

namespace App\Domain\Segment;

use App\Domain\Segment\Conditions\ConditionTypes;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Turns a validated segment rule into constraints on a customer query (D-04, D-29). It never builds SQL from rule text;
 * each condition type adds parameter-bound constraints.
 */
final class RuleCompiler
{
    public function __construct(private readonly ConditionTypes $types) {}

    /**
     * @param  Builder<Customer>  $query
     * @param  array<string, mixed>  $rule  a rule returned by SegmentRuleValidator
     * @return Builder<Customer>
     */
    public function apply(Builder $query, array $rule): Builder
    {
        return $query->where(fn (Builder $nested) => $this->group($nested, $rule));
    }

    /**
     * @param  Builder<Customer>  $query
     * @param  array<string, mixed>  $group
     */
    private function group(Builder $query, array $group): void
    {
        if ($group['match'] === 'none') {
            $query->whereNot(fn (Builder $nested) => $this->group($nested, ['match' => 'any'] + $group));

            return;
        }

        foreach ($group['children'] as $child) {
            $constraint = fn (Builder $nested) => $child['type'] === 'group'
                ? $this->group($nested, $child)
                : $this->types->get($child['type'])->apply($nested, $child);

            $group['match'] === 'all' ? $query->where($constraint) : $query->orWhere($constraint);
        }
    }
}
