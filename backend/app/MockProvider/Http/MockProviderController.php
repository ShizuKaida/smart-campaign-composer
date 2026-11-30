<?php

namespace App\MockProvider\Http;

use App\MockProvider\Outcome;
use App\MockProvider\OutcomePicker;
use App\MockProvider\ProviderMessage;
use App\MockProvider\Scenarios;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The mock provider's API (D-44, D-83), shaped like a real SMS and email provider:
 * - `POST /v1/sms`, `POST /v1/email`: send; an `Idempotency-Key` header is required and a repeated key returns the
 *   first answer without sending again (D-18).
 * - `GET /v1/messages/{key}`: whether a message with that key was accepted, to settle an uncertain outcome.
 * - `POST /mock/scenarios`, `DELETE /mock/scenarios`: queue or clear outcomes for a recipient (tests and demos).
 * Every answer carries `X-Mock-Outcome`, so a test can see which simulated case it got.
 */
class MockProviderController
{
    public function __construct(private readonly OutcomePicker $outcomes) {}

    public function sms(Request $request): JsonResponse
    {
        return $this->send($request, 'sms', [
            'to' => ['required', 'string', 'regex:/^\+[1-9][0-9]{9,14}$/'],
            'text' => ['required', 'string', 'max:1000'],
            'metadata' => ['nullable', 'array'],
        ]);
    }

    public function email(Request $request): JsonResponse
    {
        return $this->send($request, 'email', [
            'to' => ['required', 'string', 'email'],
            'subject' => ['required', 'string', 'max:255'],
            'preheader' => ['nullable', 'string', 'max:255'],
            'html' => ['required', 'string', 'max:500000'],
            'metadata' => ['nullable', 'array'],
        ]);
    }

    public function show(string $key): JsonResponse
    {
        $message = ProviderMessage::query()->where('idempotency_key', $key)->first();

        return $message === null
            ? $this->error('not_found', 404)
            : new JsonResponse($message->toReceipt());
    }

    public function queueScenario(Request $request, Scenarios $scenarios): JsonResponse
    {
        $data = $request->validate([
            'to' => ['required', 'string'],
            'outcomes' => ['required', 'array', 'min:1'],
            'outcomes.*' => [Rule::enum(Outcome::class)],
        ]);

        $scenarios->queue($data['to'], array_map(fn (string $outcome) => Outcome::from($outcome), $data['outcomes']));

        return new JsonResponse(['queued' => count($data['outcomes'])], 201);
    }

    public function clearScenarios(Scenarios $scenarios): Response
    {
        $scenarios->clear();

        return response()->noContent();
    }

    /**
     * @param  array<string, list<mixed>>  $rules
     */
    private function send(Request $request, string $channel, array $rules): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key', '');

        if ($key === '' || mb_strlen($key) > 191) {
            return $this->error('missing_idempotency_key', 400);
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return $this->error('invalid_request', 422, ['fields' => array_keys($validator->errors()->messages())]);
        }

        $this->simulateLatency();
        $data = $validator->validated();

        // A key it already accepted gets its first receipt back before anything is simulated, so a repeated request
        // never reports a failure for a message the provider has (D-18, D-83). A queued scenario stays for a new key.
        $accepted = ProviderMessage::query()->where('idempotency_key', $key)->first();

        if ($accepted !== null) {
            return new JsonResponse($accepted->toReceipt(), 202, ['Idempotent-Replayed' => 'true']);
        }

        $outcome = $this->outcomes->pick($data['to']);

        if (! $outcome->storesMessage()) {
            return $this->refuse($outcome);
        }

        $message = ProviderMessage::query()->createOrFirst(['idempotency_key' => $key], [
            'channel' => $channel,
            'to' => $data['to'],
            'text' => $data['text'] ?? null,
            'subject' => $data['subject'] ?? null,
            'preheader' => $data['preheader'] ?? null,
            'html' => $data['html'] ?? null,
            'metadata' => $data['metadata'] ?? null,
            'campaign_id' => isset($data['metadata']['campaign_id']) ? (string) $data['metadata']['campaign_id'] : null,
            'accepted_at' => now(),
        ]);

        if ($outcome === Outcome::ServerErrorAfterStore) {
            return $this->error('internal_error', 500, outcome: $outcome);
        }

        if ($outcome === Outcome::TimeoutAfterStore) {
            $this->simulateTimeout();
        }

        $headers = ['X-Mock-Outcome' => $outcome->value];

        if (! $message->wasRecentlyCreated) {
            $headers['Idempotent-Replayed'] = 'true';
        }

        return new JsonResponse($message->toReceipt(), 202, $headers);
    }

    /**
     * Outcomes where the message is not taken.
     */
    private function refuse(Outcome $outcome): JsonResponse
    {
        $retryAfter = ['Retry-After' => (string) config('mock_provider.retry_after_seconds')];

        if ($outcome === Outcome::TimeoutBeforeStore) {
            $this->simulateTimeout();
        }

        return match ($outcome) {
            Outcome::InvalidRecipient => $this->error('invalid_recipient', 422, outcome: $outcome),
            Outcome::RateLimited => $this->error('rate_limited', 429, headers: $retryAfter, outcome: $outcome),
            Outcome::Unavailable => $this->error('unavailable', 503, headers: $retryAfter, outcome: $outcome),
            Outcome::ServerErrorBeforeStore => $this->error('internal_error', 500, outcome: $outcome),
            Outcome::TimeoutBeforeStore => $this->error('gateway_timeout', 504, outcome: $outcome),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $headers
     */
    private function error(string $code, int $status, array $params = [], array $headers = [], ?Outcome $outcome = null): JsonResponse
    {
        if ($outcome !== null) {
            $headers['X-Mock-Outcome'] = $outcome->value;
        }

        return new JsonResponse(['error' => ['code' => $code] + $params], $status, $headers);
    }

    private function simulateLatency(): void
    {
        ['min' => $min, 'max' => $max] = config('mock_provider.latency_ms');

        if ($max > 0) {
            usleep(random_int($min, $max) * 1000);
        }
    }

    /**
     * Answers later than the client waits, so the client gives up without knowing the outcome.
     */
    private function simulateTimeout(): void
    {
        usleep((int) (config('mock_provider.slow_response_seconds') * 1_000_000));
    }
}
