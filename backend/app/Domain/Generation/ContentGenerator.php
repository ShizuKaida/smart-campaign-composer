<?php

namespace App\Domain\Generation;

use App\Domain\Content\ContentCheck;
use App\Domain\Content\ContentValidator;
use App\Domain\Llm\LlmCallLog;
use App\Domain\Llm\LlmClient;
use App\Domain\Llm\LlmRequest;
use App\Domain\Llm\LlmUnavailable;
use App\Enums\Channel;
use App\Enums\LlmPurpose;
use App\Models\Campaign;
use Generator;

/**
 * Writes one channel's content with the LLM, streaming the text as it arrives (D-13, D-30). The answer goes through the
 * same validation as edited content and is checked against every recipient after personalization (D-07); if it fails,
 * Claude gets the problems back and tries once more (D-40).
 */
final class ContentGenerator
{
    private const MAX_ATTEMPTS = 2;

    public function __construct(
        private readonly LlmClient $llm,
        private readonly ContentPrompt $prompt,
        private readonly ContentValidator $validator,
        private readonly ContentCheck $check,
        private readonly LlmCallLog $log,
    ) {}

    /**
     * @return Generator<int, GenerationEvent, mixed, ContentGeneration>
     *
     * @throws LlmUnavailable
     */
    public function generate(Campaign $campaign, Channel $channel): Generator
    {
        $purpose = $channel === Channel::Sms ? LlmPurpose::ContentSms : LlmPurpose::ContentEmail;
        $messages = [['role' => 'user', 'content' => $this->prompt->request($campaign, $channel, $this->check->audience($campaign, $channel))]];

        for ($attempt = 1; ; $attempt++) {
            $request = new LlmRequest($purpose, $this->prompt->system($channel), $messages, $this->prompt->schema($channel));
            $startedAt = hrtime(true);

            yield new GenerationEvent('attempt', ['attempt' => $attempt]);

            try {
                $stream = $this->llm->stream($request);

                foreach ($stream as $text) {
                    yield new GenerationEvent('delta', ['text' => $text]);
                }

                $response = $stream->getReturn();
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

                return ContentGeneration::failed('llm_refused');
            }

            [$fields, $errors] = $this->read($campaign, $channel, $response->text);
            $this->log->record($campaign, $request, $this->llm->driver(), $attempt, $startedAt, $response, $errors === [], $errors);

            if ($errors === []) {
                return ContentGeneration::succeeded($fields, $this->llm->driver());
            }

            if ($attempt === self::MAX_ATTEMPTS) {
                return ContentGeneration::failed('content_generation_failed', $errors);
            }

            $messages[] = ['role' => 'assistant', 'content' => $response->text];
            $messages[] = ['role' => 'user', 'content' => $this->prompt->repair($errors)];
        }
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: list<array{path: string, code: string, params: array<string, mixed>}>}
     */
    private function read(Campaign $campaign, Channel $channel, string $text): array
    {
        $validation = $this->validator->validate($channel, $text);

        if (! $validation->isValid()) {
            return [null, $validation->errors];
        }

        $check = $this->check->run($campaign, $channel, $validation->fields);

        return $check->passed() ? [$validation->fields, []] : [null, $check->problems];
    }
}
