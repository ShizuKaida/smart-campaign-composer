<?php

namespace App\Domain\Generation;

use App\Domain\Content\Links\LinkTarget;
use App\Domain\Content\Offers\Offer;

/**
 * The outcome of turning a brief into a rule: a valid rule with its assumptions, the proposed link target and offer
 * (D-92), or a failure code with the problems.
 */
final readonly class SegmentGeneration
{
    /**
     * @param  array<string, mixed>|null  $rule
     * @param  list<string>  $assumptions
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    private function __construct(
        public ?array $rule,
        public array $assumptions,
        public ?LinkTarget $link,
        public ?Offer $offer,
        public ?string $driver,
        public ?string $failure,
        public array $errors,
    ) {}

    /**
     * @param  array<string, mixed>  $rule  a normalized rule from SegmentRuleValidator
     * @param  list<string>  $assumptions
     */
    public static function succeeded(array $rule, array $assumptions, LinkTarget $link, Offer $offer, string $driver): self
    {
        return new self($rule, $assumptions, $link, $offer, $driver, null, []);
    }

    /**
     * @param  'llm_refused'|'segment_generation_failed'  $failure
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    public static function failed(string $failure, array $errors = []): self
    {
        return new self(null, [], null, null, null, $failure, $errors);
    }

    public function isSuccessful(): bool
    {
        return $this->failure === null;
    }
}
