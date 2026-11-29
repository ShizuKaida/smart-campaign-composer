<?php

namespace App\Domain\Generation;

/**
 * The outcome of writing a channel's content: valid fields, or a failure code with the problems.
 */
final readonly class ContentGeneration
{
    /**
     * @param  array<string, mixed>|null  $fields
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    private function __construct(
        public ?array $fields,
        public ?string $driver,
        public ?string $failure,
        public array $errors,
    ) {}

    /**
     * @param  array<string, mixed>  $fields  fields that passed ContentValidator and ContentCheck
     */
    public static function succeeded(array $fields, string $driver): self
    {
        return new self($fields, $driver, null, []);
    }

    /**
     * @param  'llm_refused'|'content_generation_failed'  $failure
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    public static function failed(string $failure, array $errors = []): self
    {
        return new self(null, null, $failure, $errors);
    }

    public function isSuccessful(): bool
    {
        return $this->failure === null;
    }
}
