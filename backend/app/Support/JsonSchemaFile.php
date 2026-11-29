<?php

namespace App\Support;

use App\Domain\Segment\RuleErrors;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;

/**
 * Structural check against a JSON Schema file in `resources/schemas`. The same file is what Claude receives as its
 * structured output schema (D-39, D-69, D-71), so the two can never diverge.
 */
final class JsonSchemaFile
{
    private const MAX_ERRORS = 10;

    public function __construct(
        private readonly string $id,
        private readonly string $path,
    ) {}

    /**
     * The schema as an array, for building the structured output schema sent to Claude.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return json_decode(file_get_contents($this->path), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  mixed  $data  decoded JSON with objects, as from json_decode($json) without associative arrays
     * @return list<array{path: string, code: string, params: array<string, mixed>}>
     */
    public function validate(mixed $data): array
    {
        $validator = new Validator(max_errors: self::MAX_ERRORS, stop_at_first_error: false);
        $validator->resolver()->registerFile($this->id, $this->path);

        $error = $validator->validate($data, $this->id)->error();

        if ($error === null) {
            return [];
        }

        $errors = [];

        foreach ($this->relevantLeaves($error) as $leaf) {
            $errors[] = [
                'path' => $this->formatPath($leaf->data()->fullPath()),
                'code' => 'invalid_structure',
                'params' => ['keyword' => $leaf->keyword()] + $this->scalarArgs($leaf->args()),
            ];
        }

        return array_values(array_unique($errors, SORT_REGULAR));
    }

    /**
     * The innermost errors say what is actually wrong. Inside an `anyOf`, only the alternatives whose `type` matches the
     * node are followed: a condition that is meant to be an event should not also be told why it is not an attribute.
     *
     * @return list<ValidationError>
     */
    private function relevantLeaves(ValidationError $error): array
    {
        if ($error->keyword() === 'anyOf') {
            $nodePath = $error->data()->fullPath();
            $matching = array_filter(
                $error->subErrors(),
                fn (ValidationError $alternative) => ! $this->hasTypeMismatch($alternative, [...$nodePath, 'type']),
            );

            if ($matching === []) {
                return [$error];
            }

            return array_merge(...array_map($this->relevantLeaves(...), array_values($matching)));
        }

        if ($error->subErrors() === []) {
            return [$error];
        }

        return array_merge(...array_map($this->relevantLeaves(...), $error->subErrors()));
    }

    /**
     * Whether an alternative failed because the node's `type` is a different kind. A nested `anyOf` (a condition is
     * one of attribute, event or sequence) only counts as a mismatch when every one of its alternatives does.
     *
     * @param  list<string|int>  $typePath
     */
    private function hasTypeMismatch(ValidationError $error, array $typePath): bool
    {
        if ($error->keyword() === 'anyOf') {
            foreach ($error->subErrors() as $alternative) {
                if (! $this->hasTypeMismatch($alternative, $typePath)) {
                    return false;
                }
            }

            return true;
        }

        if ($error->subErrors() === []) {
            return $error->keyword() === 'const' && $error->data()->fullPath() === $typePath;
        }

        foreach ($error->subErrors() as $sub) {
            if ($this->hasTypeMismatch($sub, $typePath)) {
                return true;
            }
        }

        return false;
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
