<?php

namespace App\Domain\Llm;

final readonly class LlmResponse
{
    public const STOP_REFUSAL = 'refusal';

    /**
     * @param  string  $text  the JSON answer as text
     * @param  array<string, mixed>  $raw  the provider's response, for `llm_calls.response`
     */
    public function __construct(
        public string $text,
        public ?string $stopReason,
        public ?string $model,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
        public array $raw = [],
    ) {}

    public function refused(): bool
    {
        return $this->stopReason === self::STOP_REFUSAL;
    }
}
