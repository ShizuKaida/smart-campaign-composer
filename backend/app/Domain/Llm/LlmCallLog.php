<?php

namespace App\Domain\Llm;

use App\Models\Campaign;
use App\Models\LlmCall;

/**
 * Writes every LLM call to `llm_calls`, valid or not (D-74).
 */
final class LlmCallLog
{
    /**
     * @param  int  $startedAt  hrtime(true) when the call started
     * @param  list<array{path?: string, code: string, params: array<string, mixed>}>  $errors
     */
    public function record(
        ?Campaign $campaign,
        LlmRequest $request,
        string $driver,
        int $attempt,
        int $startedAt,
        ?LlmResponse $response,
        bool $valid,
        array $errors = [],
    ): LlmCall {
        return LlmCall::query()->create([
            'campaign_id' => $campaign?->id,
            'purpose' => $request->purpose,
            'driver' => $driver,
            'model' => $response?->model,
            'attempt' => $attempt,
            'request' => $request->toLog(),
            'response' => $response === null ? null : ($response->raw !== [] ? $response->raw : ['text' => $response->text]),
            'stop_reason' => $response?->stopReason,
            'valid' => $valid,
            'errors' => $errors === [] ? null : $errors,
            'input_tokens' => $response?->inputTokens,
            'output_tokens' => $response?->outputTokens,
            'latency_ms' => intdiv(hrtime(true) - $startedAt, 1_000_000),
        ]);
    }
}
