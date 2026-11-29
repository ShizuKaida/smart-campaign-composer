<?php

namespace App\Domain\Llm;

use Anthropic\Beta\AnthropicBeta;
use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
use Anthropic\Beta\Messages\BetaRawMessageDeltaEvent;
use Anthropic\Beta\Messages\BetaRawMessageStartEvent;
use Anthropic\Beta\Messages\BetaTextDelta;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\APITimeoutException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Generator;
use GuzzleHttp\Client as GuzzleClient;
use Psr\Http\Client\ClientInterface;

/**
 * Calls Claude through the official PHP SDK (D-72) with structured outputs (D-71) and the settings of D-73.
 * This is the only class that knows about the SDK.
 */
final class AnthropicLlmClient implements LlmClient
{
    private readonly Client $client;

    /**
     * The default HTTP client reads a whole response before returning it; a stream needs one that hands the body over
     * as it arrives (D-81).
     */
    private readonly ClientInterface $streamingTransporter;

    /**
     * @param  array{api_key: ?string, model: string, effort: string, max_tokens: int, fallbacks: bool, timeout: float, max_retries: int}  $config
     * @param  ClientInterface|null  $transporter  replaces the HTTP client in tests
     */
    public function __construct(private readonly array $config, ?ClientInterface $transporter = null)
    {
        $this->client = new Client(
            apiKey: (string) $config['api_key'],
            requestOptions: array_filter([
                'timeout' => $config['timeout'],
                'maxRetries' => $config['max_retries'],
                'transporter' => $transporter,
            ], fn ($option) => $option !== null),
        );

        $this->streamingTransporter = $transporter ?? new GuzzleClient(['stream' => true, 'timeout' => $config['timeout']]);
    }

    public function driver(): string
    {
        return 'anthropic';
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        try {
            $message = $this->client->beta->messages->create(...$this->params($request));
        } catch (AuthenticationException|PermissionDeniedException|RateLimitException|APITimeoutException|APIConnectionException|APIStatusException $e) {
            throw $this->unavailable($e);
        }

        return new LlmResponse(
            text: $this->text($message),
            stopReason: $message->stopReason,
            model: $message->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
            raw: json_decode(json_encode($message), true),
        );
    }

    public function stream(LlmRequest $request): Generator
    {
        $text = '';
        $model = null;
        $stopReason = null;
        $inputTokens = null;
        $outputTokens = null;

        try {
            $events = $this->client->beta->messages->createStream(
                ...$this->params($request),
                requestOptions: ['transporter' => $this->streamingTransporter],
            );

            foreach ($events as $event) {
                if ($event instanceof BetaRawMessageStartEvent) {
                    $model = $event->message->model;
                    $inputTokens = $event->message->usage->inputTokens;
                } elseif ($event instanceof BetaRawContentBlockDeltaEvent && $event->delta instanceof BetaTextDelta) {
                    // With structured outputs the answer is the text block; thinking arrives as other delta types.
                    $text .= $event->delta->text;

                    yield $event->delta->text;
                } elseif ($event instanceof BetaRawMessageDeltaEvent) {
                    $stopReason = $event->delta->stopReason ?? $stopReason;
                    $outputTokens = $event->usage->outputTokens;
                    $inputTokens = $event->usage->inputTokens ?? $inputTokens;
                }
            }
        } catch (AuthenticationException|PermissionDeniedException|RateLimitException|APITimeoutException|APIConnectionException|APIStatusException $e) {
            throw $this->unavailable($e);
        }

        return new LlmResponse(
            text: $text,
            stopReason: $stopReason,
            model: $model,
            inputTokens: $inputTokens,
            outputTokens: $outputTokens,
            raw: [
                'streamed' => true,
                'model' => $model,
                'stop_reason' => $stopReason,
                'usage' => ['input_tokens' => $inputTokens, 'output_tokens' => $outputTokens],
                'content' => [['type' => 'text', 'text' => $text]],
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function params(LlmRequest $request): array
    {
        $params = [
            'maxTokens' => $this->config['max_tokens'],
            'messages' => $request->messages,
            'model' => $this->config['model'],
            'system' => $request->system,
            'outputConfig' => [
                'effort' => $this->config['effort'],
                'format' => ['type' => 'json_schema', 'schema' => $request->schema],
            ],
        ];

        if ($this->config['fallbacks']) {
            $params['betas'] = [AnthropicBeta::SERVER_SIDE_FALLBACK_2026_07_01->value];
            $params['fallbacks'] = 'default';
        }

        return $params;
    }

    private function unavailable(AuthenticationException|PermissionDeniedException|RateLimitException|APITimeoutException|APIConnectionException|APIStatusException $e): LlmUnavailable
    {
        $reason = match (true) {
            $e instanceof AuthenticationException, $e instanceof PermissionDeniedException => 'authentication_failed',
            $e instanceof RateLimitException => 'rate_limited',
            $e instanceof APITimeoutException => 'timeout',
            $e instanceof APIConnectionException => 'connection_failed',
            default => 'provider_error',
        };

        return new LlmUnavailable($reason, $e->getMessage(), $e);
    }

    /**
     * With structured outputs the answer is the text block; thinking blocks come before it.
     */
    private function text(BetaMessage $message): string
    {
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                return $block->text;
            }
        }

        return '';
    }
}
