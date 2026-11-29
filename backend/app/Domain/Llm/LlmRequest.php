<?php

namespace App\Domain\Llm;

use App\Enums\LlmPurpose;

/**
 * A provider-independent request for a JSON answer that matches a schema (structured outputs, D-71).
 */
final readonly class LlmRequest
{
    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $messages
     * @param  array<string, mixed>  $schema  the JSON Schema the answer must match
     */
    public function __construct(
        public LlmPurpose $purpose,
        public string $system,
        public array $messages,
        public array $schema,
    ) {}

    /**
     * What gets stored in `llm_calls.request`. The schema is a fixed file, so only its fingerprint is kept.
     *
     * @return array<string, mixed>
     */
    public function toLog(): array
    {
        return [
            'system' => $this->system,
            'messages' => $this->messages,
            'schema_sha1' => sha1(json_encode($this->schema)),
        ];
    }
}
