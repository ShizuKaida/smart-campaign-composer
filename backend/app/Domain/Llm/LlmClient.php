<?php

namespace App\Domain\Llm;

use Generator;

/**
 * Provider-independent LLM access. The fake implementation plugs in here, so everything above it runs unchanged in
 * tests (D-38).
 */
interface LlmClient
{
    /**
     * The driver name stored with every call and on generated rules: `fake` or `anthropic` (D-75).
     */
    public function driver(): string;

    /**
     * @throws LlmUnavailable when the provider cannot be reached or rejects the request
     */
    public function complete(LlmRequest $request): LlmResponse;

    /**
     * Streams the answer's text as it is written (D-13): yields text chunks and returns the complete response.
     *
     * @return Generator<int, string, mixed, LlmResponse>
     *
     * @throws LlmUnavailable when the provider cannot be reached or rejects the request, also mid-stream
     */
    public function stream(LlmRequest $request): Generator;
}
