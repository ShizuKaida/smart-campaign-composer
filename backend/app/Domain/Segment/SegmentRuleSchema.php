<?php

namespace App\Domain\Segment;

use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;

/**
 * Structural check of a rule against `resources/schemas/segment-rule.schema.json`, the same file Claude receives
 * as its tool schema (D-39, D-69).
 */
final class SegmentRuleSchema
{
    public const ID = 'https://smart-campaign-composer.local/schemas/segment-rule.schema.json';

    private const MAX_ERRORS = 10;

    public static function path(): string
    {
        return resource_path('schemas/segment-rule.schema.json');
    }

    /**
     * @param  mixed  $rule  decoded JSON with objects, as from json_decode($json) without associative arrays
     * @return list<array{path: string, code: string, params: array<string, mixed>}>
     */
    public function validate(mixed $rule): array
    {
        $validator = new Validator(max_errors: self::MAX_ERRORS, stop_at_first_error: false);
        $validator->resolver()->registerFile(self::ID, self::path());

        $error = $validator->validate($rule, self::ID)->error();

        if ($error === null) {
            return [];
        }

        $errors = [];

        foreach ($this->leaves($error) as $leaf) {
            $errors[] = [
                'path' => $this->formatPath($leaf->data()->fullPath()),
                'code' => 'invalid_structure',
                'params' => ['keyword' => $leaf->keyword()] + $this->scalarArgs($leaf->args()),
            ];
        }

        return array_values(array_unique($errors, SORT_REGULAR));
    }

    /**
     * The innermost errors are the ones that say what is actually wrong.
     *
     * @return list<ValidationError>
     */
    private function leaves(ValidationError $error): array
    {
        if ($error->subErrors() === []) {
            return [$error];
        }

        return array_merge(...array_map($this->leaves(...), $error->subErrors()));
    }

    /**
     * @param  list<string|int>  $segments
     */
    private function formatPath(array $segments): string
    {
        return array_reduce($segments, fn (string $path, string|int $segment) => RuleErrors::path($path, $segment), '');
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function scalarArgs(array $args): array
    {
        return array_filter($args, fn ($value) => is_scalar($value) || (is_array($value) && array_is_list($value)));
    }
}
