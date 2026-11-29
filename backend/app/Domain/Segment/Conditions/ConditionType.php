<?php

namespace App\Domain\Segment\Conditions;

use App\Domain\Segment\RuleErrors;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/**
 * One kind of rule condition. Adding a condition type means writing one of these and listing it in ConditionTypes (D-29).
 */
interface ConditionType
{
    /**
     * The `type` value of the condition in the rule JSON.
     */
    public function type(): string;

    /**
     * Checks the condition against the catalog and returns it with normalized values.
     * The structure has already been checked against the JSON Schema.
     *
     * @param  array<string, mixed>  $condition
     * @return array<string, mixed>
     */
    public function validate(array $condition, string $path, RuleErrors $errors): array;

    /**
     * Adds the condition to a customer query. Values are always bound as parameters, never written into SQL (D-04).
     *
     * @param  Builder<Customer>  $query
     * @param  array<string, mixed>  $condition  a condition returned by validate()
     */
    public function apply(Builder $query, array $condition): void;
}
