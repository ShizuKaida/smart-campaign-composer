<?php

namespace App\Domain\Llm;

use Anthropic\Beta\AnthropicBeta;
use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\APITimeoutException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Psr\Http\Client\ClientInterface;

/**
 * Calls Claude through the official PHP SDK (D-72) with structured outputs (D-71) and the settings of D-73.
 * This is the only class that knows about the SDK.
 */
final class AnthropicLlmClient implements LlmClient
{
    private readonly Client $client;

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
    }

    public function driver(): string
    {
        return 'anthropic';
    }

    public function complete(LlmRequest $request): LlmResponse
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

        try {
            $message = $this->client->beta->messages->create(...$params);
        } catch (AuthenticationException|PermissionDeniedException $e) {
            throw new LlmUnavailable('authentication_failed', $e->getMessage(), $e);
        } catch (RateLimitException $e) {
            throw new LlmUnavailable('rate_limited', $e->getMessage(), $e);
        } catch (APITimeoutException $e) {
            throw new LlmUnavailable('timeout', $e->getMessage(), $e);
        } catch (APIConnectionException $e) {
            throw new LlmUnavailable('connection_failed', $e->getMessage(), $e);
        } catch (APIStatusException $e) {
            throw new LlmUnavailable('provider_error', $e->getMessage(), $e);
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
