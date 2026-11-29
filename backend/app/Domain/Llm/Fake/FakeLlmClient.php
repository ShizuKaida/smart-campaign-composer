<?php

namespace App\Domain\Llm\Fake;

use App\Domain\Llm\LlmClient;
use App\Domain\Llm\LlmRequest;
use App\Domain\Llm\LlmResponse;
use App\Enums\Channel;
use App\Enums\LlmPurpose;
use Generator;
use Throwable;

/**
 * Stands in for Claude without an API key (D-03, D-75). Tests queue the exact answers they need; otherwise it writes a
 * plausible answer from the brief so the app is usable in development. It only imitates the model: the generation,
 * validation and repair code above the LlmClient interface runs unchanged (D-38).
 */
final class FakeLlmClient implements LlmClient
{
    /** @var list<LlmResponse|Throwable> */
    private array $queue = [];

    /** @var list<LlmRequest> */
    private array $requests = [];

    /** Characters per streamed chunk, roughly what a model sends at a time. */
    private const CHUNK_LENGTH = 12;

    public function __construct(
        private readonly FakeSegmentWriter $segments,
        private readonly FakeContentWriter $contents,
    ) {}

    public function driver(): string
    {
        return 'fake';
    }

    /**
     * Answers (or exceptions to throw) for the next calls, in order.
     */
    public function queue(LlmResponse|Throwable ...$answers): self
    {
        array_push($this->queue, ...$answers);

        return $this;
    }

    /**
     * A JSON answer as Claude would return it through structured outputs.
     *
     * @param  array<string, mixed>|string  $answer  data to encode, or raw text
     */
    public static function answer(array|string $answer, string $stopReason = 'end_turn'): LlmResponse
    {
        $text = is_string($answer) ? $answer : json_encode($answer, JSON_UNESCAPED_UNICODE);

        return new LlmResponse(text: $text, stopReason: $stopReason, model: 'fake', inputTokens: 0, outputTokens: 0);
    }

    /**
     * @return list<LlmRequest>
     */
    public function requests(): array
    {
        return $this->requests;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        $this->requests[] = $request;

        if ($this->queue !== []) {
            $next = array_shift($this->queue);

            if ($next instanceof Throwable) {
                throw $next;
            }

            return $next;
        }

        return match ($request->purpose) {
            LlmPurpose::Segment => self::answer($this->segments->write($this->brief($request))),
            LlmPurpose::ContentSms => self::answer($this->contents->write(Channel::Sms, $this->brief($request))),
            LlmPurpose::ContentEmail => self::answer($this->contents->write(Channel::Email, $this->brief($request))),
        };
    }

    /**
     * The same answer as complete(), handed over in small chunks. In development a short pause between chunks makes
     * the stream visible; tests set it to 0.
     */
    public function stream(LlmRequest $request): Generator
    {
        $response = $this->complete($request);
        $delay = (int) config('llm.fake.stream_delay_ms');

        foreach (mb_str_split($response->text, self::CHUNK_LENGTH) as $chunk) {
            if ($delay > 0) {
                usleep($delay * 1000);
            }

            yield $chunk;
        }

        return $response;
    }

    /**
     * Prompts put the brief between <brief> tags.
     */
    private function brief(LlmRequest $request): string
    {
        $first = $request->messages[0]['content'] ?? '';

        return preg_match('#<brief>(.*?)</brief>#s', $first, $match) === 1 ? trim($match[1]) : $first;
    }
}
