<?php

namespace App\Domain\Segment\Conditions;

use App\Domain\Catalog\Catalog;
use App\Domain\Catalog\Cities;
use App\Domain\Segment\RuleErrors;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A customer field compared with a value: `city`, `gender`, `age` or `days_since_signup` (D-68, D-91).
 */
final class AttributeCondition implements ConditionType
{
    public function __construct(private readonly Catalog $catalog) {}

    public function type(): string
    {
        return 'attribute';
    }

    public function validate(array $condition, string $path, RuleErrors $errors): array
    {
        $field = $condition['field'];
        $definition = $this->catalog->attributes()[$field] ?? null;

        if ($definition === null) {
            $errors->add(RuleErrors::path($path, 'field'), 'unknown_field', ['field' => $field]);

            return $condition;
        }

        if (! in_array($condition['op'], $definition['operators'], true)) {
            $errors->add(RuleErrors::path($path, 'op'), 'operator_not_allowed', [
                'field' => $field,
                'op' => $condition['op'],
                'allowed' => $definition['operators'],
            ]);

            return $condition;
        }

        $valuePath = RuleErrors::path($path, 'value');

        $condition['value'] = match (true) {
            $field === 'city' => $this->cityValues($condition['value'], $valuePath, $errors),
            $definition['type'] === 'enum' => $this->enumValues($condition['value'], $definition['values'], $field, $valuePath, $errors),
            default => $this->numberValue($condition, $definition, $valuePath, $errors),
        };

        return $condition;
    }

    public function apply(Builder $query, array $condition): void
    {
        // A list field is the customer column of the same name.
        if (in_array($condition['field'], ['city', 'gender'], true)) {
            $condition['op'] === 'in'
                ? $query->whereIn($condition['field'], $condition['value'])
                : $query->whereNotIn($condition['field'], $condition['value']);

            return;
        }

        [$min, $max] = $this->range($condition['op'], $condition['value']);
        $today = CarbonImmutable::today();
        $now = CarbonImmutable::now();

        // A customer is N years old from their Nth birthday until the day before their (N+1)th. Going back from
        // 29 February to a year without it must land on 28 February, not overflow into March.
        if ($condition['field'] === 'age') {
            $min !== null && $query->where('birth_date', '<=', $today->subYearsNoOverflow($min)->toDateString());
            $max !== null && $query->where('birth_date', '>', $today->subYearsNoOverflow($max + 1)->toDateString());

            return;
        }

        $min !== null && $query->where('signed_up_at', '<=', $now->subDays($min));
        $max !== null && $query->where('signed_up_at', '>', $now->subDays($max + 1));
    }

    /**
     * @return list<string>
     */
    private function cityValues(mixed $value, string $path, RuleErrors $errors): mixed
    {
        if (! is_array($value) || $value === [] || ! array_is_list($value)) {
            $errors->add($path, 'invalid_value', ['field' => 'city']);

            return $value;
        }

        $cities = [];

        foreach ($value as $index => $name) {
            $city = is_string($name) ? Cities::normalize($name) : null;

            $city === null
                ? $errors->add(RuleErrors::path($path, $index), 'unknown_city', ['city' => $name])
                : $cities[] = $city;
        }

        return array_values(array_unique($cities));
    }

    /**
     * A non-empty list of values the catalog allows for this field.
     *
     * @param  list<string>  $allowed
     */
    private function enumValues(mixed $value, array $allowed, string $field, string $path, RuleErrors $errors): mixed
    {
        $valid = is_array($value) && $value !== [] && array_is_list($value)
            && count(array_filter($value, fn ($item) => in_array($item, $allowed, true))) === count($value);

        if (! $valid) {
            $errors->add($path, 'invalid_value', ['field' => $field, 'allowed' => $allowed]);

            return $value;
        }

        return array_values(array_unique($value));
    }

    /**
     * @param  array<string, mixed>  $condition
     * @param  array{min: int, max: int}  $definition
     */
    private function numberValue(array $condition, array $definition, string $path, RuleErrors $errors): mixed
    {
        $value = $condition['value'];
        $numbers = $condition['op'] === 'between' ? $value : [$value];
        $inRange = fn ($number) => is_int($number) && $number >= $definition['min'] && $number <= $definition['max'];

        $valid = is_array($numbers)
            && count($numbers) === ($condition['op'] === 'between' ? 2 : 1)
            && array_is_list($numbers)
            && count(array_filter($numbers, $inRange)) === count($numbers)
            && ($condition['op'] !== 'between' || $numbers[0] <= $numbers[1]);

        if (! $valid) {
            $errors->add($path, 'invalid_value', [
                'field' => $condition['field'],
                'min' => $definition['min'],
                'max' => $definition['max'],
            ]);
        }

        return $value;
    }

    /**
     * Turns a comparison on whole numbers into an inclusive [min, max] range; null means unbounded.
     *
     * @return array{?int, ?int}
     */
    private function range(string $op, int|array $value): array
    {
        return match ($op) {
            'eq' => [$value, $value],
            'gt' => [$value + 1, null],
            'gte' => [$value, null],
            'lt' => [null, $value - 1],
            'lte' => [null, $value],
            'between' => [$value[0], $value[1]],
        };
    }
}
