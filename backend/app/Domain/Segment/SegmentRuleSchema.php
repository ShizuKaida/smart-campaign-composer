<?php

namespace App\Domain\Segment;

use App\Support\JsonSchemaFile;

/**
 * Structural check of a rule against `resources/schemas/segment-rule.schema.json`, the same file Claude receives as its
 * structured output schema (D-39, D-69, D-71).
 */
final class SegmentRuleSchema
{
    public const ID = 'https://smart-campaign-composer.local/schemas/segment-rule.schema.json';

    public static function path(): string
    {
        return resource_path('schemas/segment-rule.schema.json');
    }

    /**
     * The schema as an array, for building the structured output schema sent to Claude.
     *
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return self::file()->definition();
    }

    /**
     * @param  mixed  $rule  decoded JSON with objects, as from json_decode($json) without associative arrays
     * @return list<array{path: string, code: string, params: array<string, mixed>}>
     */
    public function validate(mixed $rule): array
    {
        return self::file()->validate($rule);
    }

    private static function file(): JsonSchemaFile
    {
        return new JsonSchemaFile(self::ID, self::path());
    }
}
