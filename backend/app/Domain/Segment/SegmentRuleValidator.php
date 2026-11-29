<?php

namespace App\Domain\Segment;

use App\Domain\Catalog\Catalog;
use App\Domain\Segment\Conditions\ConditionTypes;
use JsonException;

/**
 * The single validation path for every segment rule, whether Claude produced it or the marketer edited it (D-29):
 * structure against the JSON Schema first, then meaning against the catalog.
 */
final class SegmentRuleValidator
{
    public function __construct(
        private readonly SegmentRuleSchema $schema,
        private readonly ConditionTypes $types,
    ) {}

    /**
     * @param  string|object|array<string, mixed>  $rule  a JSON string, or JSON decoded with or without associative arrays
     */
    public function validate(string|object|array $rule): ValidationResult
    {
        try {
            $decoded = is_string($rule) ? json_decode($rule, flags: JSON_THROW_ON_ERROR) : $this->toObjects($rule);
        } catch (JsonException) {
            return ValidationResult::invalid([['path' => '', 'code' => 'invalid_json', 'params' => []]]);
        }

        // The schema is unrolled to the depth limit (D-71), so a deeper rule would only get a generic structure error.
        $depthError = $this->depthError($decoded, '', 1);

        if ($depthError !== null) {
            return ValidationResult::invalid([$depthError]);
        }

        $structureErrors = $this->schema->validate($decoded);

        if ($structureErrors !== []) {
            return ValidationResult::invalid($structureErrors);
        }

        $errors = new RuleErrors;
        $conditions = 0;
        $normalized = $this->group(json_decode(json_encode($decoded), true), '', $errors, $conditions);

        if ($conditions > Catalog::MAX_CONDITIONS) {
            $errors->add('', 'too_many_conditions', ['max' => Catalog::MAX_CONDITIONS, 'count' => $conditions]);
        }

        return $errors->isEmpty() ? ValidationResult::valid($normalized) : ValidationResult::invalid($errors->all());
    }

    /**
     * @param  array<string, mixed>  $group
     * @return array<string, mixed>
     */
    private function group(array $group, string $path, RuleErrors $errors, int &$conditions): array
    {
        if ($group['children'] === []) {
            $errors->add(RuleErrors::path($path, 'children'), 'empty_group');
        }

        $children = [];

        foreach ($group['children'] as $index => $child) {
            $childPath = RuleErrors::path(RuleErrors::path($path, 'children'), $index);

            if ($child['type'] === 'group') {
                $children[] = $this->group($child, $childPath, $errors, $conditions);

                continue;
            }

            $conditions++;
            $children[] = $this->types->get($child['type'])->validate($child, $childPath, $errors);
        }

        return ['type' => 'group', 'match' => $group['match'], 'children' => $children];
    }

    /**
     * Finds the first group nested deeper than the limit. Tolerates malformed input; the schema reports that.
     *
     * @return array{path: string, code: string, params: array<string, mixed>}|null
     */
    private function depthError(mixed $node, string $path, int $depth): ?array
    {
        if (! is_object($node) || ($node->type ?? null) !== 'group' || ! is_array($node->children ?? null)) {
            return null;
        }

        if ($depth > Catalog::MAX_DEPTH) {
            return ['path' => $path, 'code' => 'too_deep', 'params' => ['max' => Catalog::MAX_DEPTH]];
        }

        foreach ($node->children as $index => $child) {
            $childPath = RuleErrors::path(RuleErrors::path($path, 'children'), $index);
            $error = $this->depthError($child, $childPath, $depth + 1);

            if ($error !== null) {
                return $error;
            }
        }

        return null;
    }

    /**
     * JSON Schema needs objects where the JSON has objects; associative arrays are converted back.
     */
    private function toObjects(object|array $rule): mixed
    {
        return is_object($rule) ? $rule : json_decode(json_encode($rule), flags: JSON_THROW_ON_ERROR);
    }
}
