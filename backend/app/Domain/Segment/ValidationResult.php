<?php

namespace App\Domain\Segment;

use LogicException;

final class ValidationResult
{
    /**
     * @param  array<string, mixed>|null  $rule
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    private function __construct(private readonly ?array $rule, private readonly array $errors) {}

    /**
     * @param  array<string, mixed>  $rule
     */
    public static function valid(array $rule): self
    {
        return new self($rule, []);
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

    /**
     * The validated rule with normalized values (for example the official spelling of a city).
     *
     * @return array<string, mixed>
     */
    public function rule(): array
    {
        return $this->rule ?? throw new LogicException('An invalid rule has no normalized form.');
    }

    /**
     * @return list<array{path: string, code: string, params: array<string, mixed>}>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
