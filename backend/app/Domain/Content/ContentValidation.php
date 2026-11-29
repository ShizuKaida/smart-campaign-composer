<?php

namespace App\Domain\Content;

/**
 * The outcome of validating content: the normalized fields, or the problems as `{path, code, params}`.
 */
final readonly class ContentValidation
{
    /**
     * @param  array<string, mixed>|null  $fields
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    private function __construct(
        public ?array $fields,
        public array $errors,
    ) {}

    /**
     * @param  array<string, mixed>  $fields
     */
    public static function valid(array $fields): self
    {
        return new self($fields, []);
    }

    /**
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    public static function invalid(array $errors): self
    {
        return new self(null, $errors);
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
