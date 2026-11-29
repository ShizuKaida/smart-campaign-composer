<?php

namespace App\Domain\Segment;

/**
 * Collects rule problems as `{path, code, params}`, for example `children[1].field` / `unknown_field` (D-70).
 */
final class RuleErrors
{
    /** @var list<array{path: string, code: string, params: array<string, mixed>}> */
    private array $errors = [];

    /**
     * @param  array<string, mixed>  $params
     */
    public function add(string $path, string $code, array $params = []): void
    {
        $this->errors[] = ['path' => $path, 'code' => $code, 'params' => $params];
    }

    public function isEmpty(): bool
    {
        return $this->errors === [];
    }

    /**
     * @return list<array{path: string, code: string, params: array<string, mixed>}>
     */
    public function all(): array
    {
        return $this->errors;
    }

    /**
     * Builds paths like `children[1].first.event`.
     */
    public static function path(string $base, string|int $segment): string
    {
        if (is_int($segment)) {
            return "{$base}[{$segment}]";
        }

        return $base === '' ? $segment : "{$base}.{$segment}";
    }
}
