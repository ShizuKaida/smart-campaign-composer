<?php

namespace App\Domain\Generation;

use App\Domain\Llm\LlmCallLog;
use App\Domain\Llm\LlmClient;
use App\Domain\Llm\LlmRequest;
use App\Domain\Llm\LlmUnavailable;
use App\Domain\Segment\RuleErrors;
use App\Domain\Segment\SegmentRuleValidator;
use App\Enums\LlmPurpose;
use App\Models\Campaign;

/**
 * Turns a campaign brief into a validated segment rule (D-74). The answer goes through the same validation as a
 * manually edited rule (D-29); if it fails, Claude gets the problems back and tries once more (D-40).
 */
final class SegmentGenerator
{
    private const MAX_ATTEMPTS = 2;

    public function __construct(
        private readonly LlmClient $llm,
        private readonly SegmentPrompt $prompt,
        private readonly SegmentRuleValidator $validator,
        private readonly LlmCallLog $log,
    ) {}

    /**
     * @throws LlmUnavailable
     */
    public function generate(Campaign $campaign): SegmentGeneration
    {
        $messages = [['role' => 'user', 'content' => $this->prompt->brief($campaign->brief)]];

        for ($attempt = 1; ; $attempt++) {
            $request = new LlmRequest(LlmPurpose::Segment, $this->prompt->system(), $messages, $this->prompt->schema());
            $startedAt = hrtime(true);

            try {
                $response = $this->llm->complete($request);
            } catch (LlmUnavailable $e) {
                $this->log->record($campaign, $request, $this->llm->driver(), $attempt, $startedAt, null, false, [
                    ['code' => 'llm_unavailable', 'params' => ['reason' => $e->reason]],
                ]);

                throw $e;
            }

            if ($response->refused()) {
                $this->log->record($campaign, $request, $this->llm->driver(), $attempt, $startedAt, $response, false, [
                    ['code' => 'llm_refused', 'params' => []],
                ]);

                return SegmentGeneration::failed('llm_refused');
            }

            [$answer, $errors] = $this->read($response->text);
            $this->log->record($campaign, $request, $this->llm->driver(), $attempt, $startedAt, $response, $errors === [], $errors);

            if ($errors === []) {
                return SegmentGeneration::succeeded($answer['rule'], $answer['assumptions'], $this->llm->driver());
            }

            if ($attempt === self::MAX_ATTEMPTS) {
                return SegmentGeneration::failed('segment_generation_failed', $errors);
            }

            $messages[] = ['role' => 'assistant', 'content' => $response->text];
            $messages[] = ['role' => 'user', 'content' => $this->prompt->repair($errors)];
        }
    }

    /**
     * @return array{0: array{rule: array<string, mixed>, assumptions: list<string>}|null, 1: list<array{path: string, code: string, params: array<string, mixed>}>}
     */
    private function read(string $text): array
    {
        $answer = json_decode($text);

        if (! is_object($answer)) {
            return [null, [['path' => '', 'code' => 'invalid_json', 'params' => []]]];
        }

        $errors = [];
        $assumptions = $answer->assumptions ?? [];

        if (! is_array($assumptions) || array_filter($assumptions, fn ($item) => ! is_string($item)) !== []) {
            $errors[] = ['path' => 'assumptions', 'code' => 'invalid_structure', 'params' => ['keyword' => 'type']];
        }

        if (! isset($answer->rule) || ! is_object($answer->rule)) {
            return [null, [...$errors, ['path' => 'rule', 'code' => 'missing_rule', 'params' => []]]];
        }

        $result = $this->validator->validate($answer->rule);

        foreach ($result->errors() as $error) {
            $errors[] = ['path' => $error['path'] === '' ? 'rule' : RuleErrors::path('rule', $error['path'])] + $error;
        }

        return $errors === []
            ? [['rule' => $result->rule(), 'assumptions' => array_values($assumptions)], []]
            : [null, $errors];
    }
}
