<?php

namespace App\Domain\Content;

/**
 * How a content fares against its channel's audience: how many recipients it reaches, which limits it exceeds after
 * personalization, and the sample recipient for the preview (the one with the longest name, D-31).
 */
final readonly class ContentCheckResult
{
    /**
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $problems
     * @param  array<string, array{limit: int, longest: int}>  $limits  each limited field's limit and longest personalized length
     */
    public function __construct(
        public int $recipients,
        public array $problems,
        public ?Recipient $sample,
        public array $limits = [],
    ) {}

    public function passed(): bool
    {
        return $this->problems === [];
    }

    /**
     * @return array{recipients: int, problems: list<array{path: string, code: string, params: array<string, mixed>}>, limits: object}
     */
    public function toArray(): array
    {
        return ['recipients' => $this->recipients, 'problems' => $this->problems, 'limits' => (object) $this->limits];
    }
}
