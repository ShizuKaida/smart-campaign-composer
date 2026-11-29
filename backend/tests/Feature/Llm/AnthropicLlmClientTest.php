<?php

namespace Tests\Feature\Llm;

use App\Domain\Generation\SegmentPrompt;
use App\Domain\Llm\AnthropicLlmClient;
use App\Domain\Llm\LlmRequest;
use App\Domain\Llm\LlmUnavailable;
use App\Enums\LlmPurpose;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Tests\Support\RecordingHttpClient;
use Tests\TestCase;

/**
 * The real adapter, with the SDK's HTTP layer replaced: checks what would be sent to Claude and how answers and errors
 * are read, without an API key or network (D-03, D-72).
 */
class AnthropicLlmClientTest extends TestCase
{
    private RecordingHttpClient $http;

    protected function setUp(): void
    {
        parent::setUp();

        $this->http = new RecordingHttpClient;
    }

    public function test_it_asks_for_structured_output_with_the_configured_model_and_effort(): void
    {
        $this->http->respond(200, $this->message('{"rule":{},"assumptions":[]}'));

        $request = $this->segmentRequest();
        $this->client()->complete($request);

        $sent = $this->http->requests[0];
        $body = $this->http->lastBody();

        $this->assertSame('POST', $sent->getMethod());
        $this->assertStringEndsWith('/v1/messages', $sent->getUri()->getPath());
        // SDK 1.x sends the API key as a bearer token.
        $this->assertSame('Bearer test-key', $sent->getHeaderLine('Authorization'));
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $sent->getHeaderLine('anthropic-beta'));

        $this->assertSame('claude-sonnet-5-5', $body['model']);
        $this->assertSame(16000, $body['max_tokens']);
        $this->assertSame($request->system, $body['system']);
        $this->assertSame($request->messages, $body['messages']);
        $this->assertSame('medium', $body['output_config']['effort']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertEquals($request->schema, $body['output_config']['format']['schema']);
        $this->assertSame('default', $body['fallbacks']);
        $this->assertArrayNotHasKey('thinking', $body, 'thinking stays at the model default (D-73)');
        $this->assertArrayNotHasKey('tool_choice', $body, 'forced tool use is not used (D-71)');
    }

    public function test_fallbacks_can_be_turned_off(): void
    {
        $this->http->respond(200, $this->message('{}'));

        $this->client(['fallbacks' => false])->complete($this->segmentRequest());

        $this->assertArrayNotHasKey('fallbacks', $this->http->lastBody());
        $this->assertStringNotContainsString('server-side-fallback', $this->http->requests[0]->getHeaderLine('anthropic-beta'));
    }

    public function test_it_reads_the_text_answer_after_thinking_blocks(): void
    {
        $this->http->respond(200, $this->message('{"rule":1}', [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
        ]));

        $response = $this->client()->complete($this->segmentRequest());

        $this->assertSame('{"rule":1}', $response->text);
        $this->assertSame('end_turn', $response->stopReason);
        $this->assertSame('claude-sonnet-5-5', $response->model);
        $this->assertSame(1200, $response->inputTokens);
        $this->assertSame(340, $response->outputTokens);
        $this->assertSame('msg_test', $response->raw['id']);
    }

    public function test_a_refusal_is_returned_as_a_stop_reason(): void
    {
        $this->http->respond(200, $this->message('', [], 'refusal'));

        $this->assertTrue($this->client()->complete($this->segmentRequest())->refused());
    }

    public function test_api_errors_become_llm_unavailable_with_a_reason(): void
    {
        $cases = [
            'rate_limited' => [429, 'rate_limit_error'],
            'authentication_failed' => [401, 'authentication_error'],
            'provider_error' => [500, 'api_error'],
        ];

        foreach ($cases as $reason => [$status, $type]) {
            $this->http->respond($status, ['type' => 'error', 'error' => ['type' => $type, 'message' => 'nope']]);

            try {
                $this->client()->complete($this->segmentRequest());
                $this->fail("Expected LlmUnavailable for HTTP {$status}");
            } catch (LlmUnavailable $e) {
                $this->assertSame($reason, $e->reason);
            }
        }
    }

    public function test_a_stream_yields_the_text_and_returns_the_complete_answer(): void
    {
        $this->http->respondStream([
            ['type' => 'message_start', 'message' => $this->message('', [], null) + ['content' => []]],
            ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'thinking', 'thinking' => '', 'signature' => '']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'thinking_delta', 'thinking' => 'Planning...']],
            ['type' => 'content_block_stop', 'index' => 0],
            ['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'text', 'text' => '']],
            ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => '{"text":']],
            ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => '"Merhaba"}']],
            ['type' => 'content_block_stop', 'index' => 1],
            ['type' => 'message_delta', 'delta' => ['stop_reason' => 'end_turn', 'stop_sequence' => null], 'usage' => ['output_tokens' => 55]],
            ['type' => 'message_stop'],
        ]);

        $stream = $this->client()->stream($this->segmentRequest());
        $chunks = iterator_to_array($stream, false);
        $response = $stream->getReturn();

        $this->assertSame(['{"text":', '"Merhaba"}'], $chunks, 'thinking is not part of the answer');
        $this->assertSame('{"text":"Merhaba"}', $response->text);
        $this->assertSame('end_turn', $response->stopReason);
        $this->assertSame('claude-sonnet-5-5', $response->model);
        $this->assertSame(1200, $response->inputTokens);
        $this->assertSame(55, $response->outputTokens);
        $this->assertTrue($this->http->lastBody()['stream']);
    }

    public function test_an_error_event_in_the_stream_becomes_llm_unavailable(): void
    {
        $this->http->respondStream([
            ['type' => 'message_start', 'message' => $this->message('', [], null) + ['content' => []]],
            ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']],
        ]);

        try {
            iterator_to_array($this->client()->stream($this->segmentRequest()));
            $this->fail('Expected LlmUnavailable');
        } catch (LlmUnavailable $e) {
            $this->assertSame('provider_error', $e->reason);
        }
    }

    public function test_a_network_failure_becomes_llm_unavailable(): void
    {
        $this->http->fail(new class('connection refused') extends \RuntimeException implements NetworkExceptionInterface
        {
            public function getRequest(): RequestInterface
            {
                throw new \LogicException('not needed');
            }
        });

        $this->expectExceptionObject(new LlmUnavailable('connection_failed'));

        try {
            $this->client()->complete($this->segmentRequest());
        } catch (LlmUnavailable $e) {
            $this->assertSame('connection_failed', $e->reason);

            throw new LlmUnavailable('connection_failed');
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function client(array $overrides = []): AnthropicLlmClient
    {
        // No retries, so error cases answer immediately.
        $config = array_merge(config('llm.anthropic'), ['api_key' => 'test-key', 'max_retries' => 0], $overrides);

        return new AnthropicLlmClient($config, $this->http);
    }

    private function segmentRequest(): LlmRequest
    {
        $prompt = $this->app->make(SegmentPrompt::class);

        return new LlmRequest(LlmPurpose::Segment, $prompt->system(), [['role' => 'user', 'content' => $prompt->brief('Test brief')]], $prompt->schema());
    }

    /**
     * @param  list<array<string, mixed>>  $before  content blocks before the text block
     * @return array<string, mixed>
     */
    private function message(string $text, array $before = [], ?string $stopReason = 'end_turn'): array
    {
        return [
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-sonnet-5-5',
            'content' => [...$before, ['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 1200, 'output_tokens' => 340],
        ];
    }
}
