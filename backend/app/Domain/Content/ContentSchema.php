<?php

namespace App\Domain\Content;

use App\Enums\Channel;
use App\Support\JsonSchemaFile;

/**
 * Structural check of a channel's content against `resources/schemas/<channel>-content.schema.json`, the same file
 * Claude receives as its structured output schema (D-39).
 */
final class ContentSchema
{
    public function file(Channel $channel): JsonSchemaFile
    {
        return new JsonSchemaFile(
            "https://smart-campaign-composer.local/schemas/{$channel->value}-content.schema.json",
            resource_path("schemas/{$channel->value}-content.schema.json"),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(Channel $channel): array
    {
        return $this->file($channel)->definition();
    }

    /**
     * @return list<array{path: string, code: string, params: array<string, mixed>}>
     */
    public function validate(Channel $channel, mixed $content): array
    {
        return $this->file($channel)->validate($content);
    }
}
