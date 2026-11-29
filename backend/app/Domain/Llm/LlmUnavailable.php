<?php

namespace App\Domain\Llm;

use RuntimeException;
use Throwable;

/**
 * The LLM could not answer: connection failure, timeout, rate limit, authentication or provider error.
 * The API reports it as `llm_unavailable` with the reason (D-74).
 */
final class LlmUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message = '', ?Throwable $previous = null)
    {
        parent::__construct($message !== '' ? $message : "LLM unavailable: {$reason}", previous: $previous);
    }
}
