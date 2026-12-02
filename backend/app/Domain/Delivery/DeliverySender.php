<?php

namespace App\Domain\Delivery;

use App\Domain\Monitoring\Metrics;
use App\Domain\Scheduling\QuietHours;
use App\Enums\CampaignStatus;
use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sends one queued message (D-18, D-42, D-83, D-84):
 * 1. settles an uncertain previous attempt first: if the provider already has the message, it is sent, whatever
 *    changed since;
 * 2. decides whether a new send may start: not for a cancelled campaign, a withdrawn consent or a text now over its
 *    limit (rule 5);
 * 3. waits for the channel's next send slot;
 * 4. checks the campaign's quiet hours right before the call; a job that runs late waits for their end;
 * 5. claims it with a single UPDATE, so a second worker with the same message does nothing (D-18, layer 2); the same
 *    statement checks the consent again, right before the call (rule 5);
 * 6. hands it to the provider and records the outcome. A call that was running while the campaign was cancelled is
 *    recorded, but never followed by a new send.
 */
final class DeliverySender
{
    /** Longer waits for a send slot go back to the queue instead of keeping the worker. */
    private const MAX_WAIT_SECONDS = 1.0;

    public function __construct(
        private readonly MessageBuilder $builder,
        private readonly SendRateLimiter $limiter,
        private readonly DeliveryAttempt $attempt,
        private readonly Metrics $metrics,
    ) {}

    /**
     * @return float|null seconds to wait before running again, or null when this message is done for now
     */
    public function send(string $deliveryId): ?float
    {
        $delivery = Delivery::query()->with(['customer', 'campaign', 'content', 'recipient'])->find($deliveryId);

        if ($delivery === null || $delivery->status !== DeliveryStatus::Queued) {
            return null;
        }

        $unknown = false;

        if ($delivery->last_outcome === SendOutcome::Uncertain->value) {
            $lookup = $this->attempt->lookup($delivery->id);
            $this->metrics->providerLookup($delivery->channel, match ($lookup->found) {
                true => 'found',
                false => 'not_found',
                null => 'unknown',
            });

            if ($lookup->found === true) {
                $this->markFound($delivery, (string) $lookup->providerMessageId);

                return null;
            }

            if ($lookup->found === false) {
                $this->markNotFound($delivery);
            } else {
                $unknown = true;
            }
        }

        if ($delivery->campaign->status === CampaignStatus::Cancelled) {
            $this->stopUnsent($delivery, DeliveryStatus::Cancelled, 'campaign_cancelled', $unknown);

            return null;
        }

        $prepared = $this->builder->build($delivery);

        if (! $prepared->isReady()) {
            $skipped = $prepared->skipReason !== null;
            $this->stopUnsent($delivery, $skipped ? DeliveryStatus::Skipped : DeliveryStatus::Failed, (string) ($prepared->skipReason ?? $prepared->failReason), $unknown);

            return null;
        }

        for ($wait = $this->limiter->acquire($delivery->channel); $wait > 0; $wait = $this->limiter->acquire($delivery->channel)) {
            if ($wait > self::MAX_WAIT_SECONDS) {
                return $wait;
            }

            usleep((int) ceil($wait * 1_000_000));
            $this->metrics->sendSlotWait($delivery->channel, $wait);
        }

        $quiet = QuietHours::forCampaign($delivery->campaign);
        $now = CarbonImmutable::now();

        if ($quiet->contains($now)) {
            $this->defer($delivery, $quiet->firstMomentOutside($now));

            return null;
        }

        if (! $this->claim($delivery)) {
            $this->refusedClaim($delivery, $unknown);

            return null;
        }

        // When the lookup could not answer, the message goes out again with the same key; a provider that has it
        // answers with its first result instead of sending it twice (D-83).
        $started = hrtime(true);
        $result = $this->attempt->run($prepared->message);
        $this->metrics->providerRequest($delivery->channel, $result->outcome, (hrtime(true) - $started) / 1e9);
        $this->record($delivery, $result, $quiet);

        return null;
    }

    /**
     * Queued to sending, only while the campaign is not cancelled.
     */
    /**
     * Queued to sending, only while the campaign is not cancelled and the customer still consents to the channel. The
     * consent is read in this same statement, the last step before the provider call, so nothing that happened since
     * the message was built, such as a provider lookup or a wait for a send slot, can make it stale (rule 5).
     */
    private function claim(Delivery $delivery): bool
    {
        $claimed = $this->queued($delivery)
            ->whereNotExists(fn ($query) => $query->from('campaigns')
                ->whereColumn('campaigns.id', 'deliveries.campaign_id')
                ->where('campaigns.status', CampaignStatus::Cancelled->value))
            ->whereExists(fn ($query) => $query->from('customers')
                ->whereColumn('customers.id', 'deliveries.customer_id')
                ->where('customers.'.$delivery->channel->consentColumn(), true))
            ->update([
                'status' => DeliveryStatus::Sending->value,
                'attempts' => DB::raw('attempts + 1'),
                'claimed_at' => now(),
                'updated_at' => now(),
            ]);

        if ($claimed === 1) {
            $delivery->attempts++;
        }

        return $claimed === 1;
    }

    /**
     * The claim found the message taken by another worker, its campaign cancelled or the consent withdrawn. The latter
     * two close the message, unless it is still unknown whether the provider has it.
     */
    private function refusedClaim(Delivery $delivery, bool $unknown): void
    {
        $current = Delivery::query()->with(['customer', 'campaign'])->find($delivery->id);

        if ($current === null || $current->status !== DeliveryStatus::Queued) {
            return;
        }

        if ($current->campaign->status === CampaignStatus::Cancelled) {
            $this->stopUnsent($delivery, DeliveryStatus::Cancelled, 'campaign_cancelled', $unknown);
        } elseif (! $current->customer->{$delivery->channel->consentColumn()}) {
            $this->stopUnsent($delivery, DeliveryStatus::Skipped, 'consent_withdrawn', $unknown);
        }
    }

    private function markFound(Delivery $delivery, string $providerMessageId): void
    {
        $this->queued($delivery)->update([
            'status' => DeliveryStatus::Sent->value,
            'provider_message_id' => $providerMessageId,
            'sent_at' => now(),
            'last_outcome' => SendOutcome::Sent->value,
            'last_reason' => 'found_after_uncertain',
            'updated_at' => now(),
        ]);
    }

    /**
     * The provider does not have it: the previous attempt did not send it, so it is no longer uncertain.
     */
    private function markNotFound(Delivery $delivery): void
    {
        $delivery->last_outcome = SendOutcome::NotSent->value;

        $this->queued($delivery)->update([
            'last_outcome' => SendOutcome::NotSent->value,
            'last_reason' => 'not_found_after_uncertain',
            'updated_at' => now(),
        ]);
    }

    /**
     * A new send may not start. When it is still unknown whether the previous attempt reached the provider, the message
     * is not closed with a status that could be wrong: the provider is asked again later, which counts as an attempt.
     * Without attempts left it fails, still marked uncertain (D-18).
     */
    private function stopUnsent(Delivery $delivery, DeliveryStatus $status, string $reason, bool $unknown): void
    {
        if (! $unknown) {
            $this->queued($delivery)->update([
                'status' => $status->value,
                'last_reason' => $reason,
                'failed_at' => $status === DeliveryStatus::Failed ? now() : null,
                'updated_at' => now(),
            ]);

            return;
        }

        $attempts = $delivery->attempts + 1;
        $changes = $attempts >= config('delivery.max_attempts')
            ? ['status' => DeliveryStatus::Failed->value, 'failed_at' => now()]
            : ['status' => DeliveryStatus::RetryWait->value, 'next_attempt_at' => now()->addMilliseconds($this->backoffMilliseconds($attempts))];

        $this->queued($delivery)->update($changes + [
            'attempts' => $attempts,
            'last_reason' => 'lookup_failed',
            'updated_at' => now(),
        ]);
    }

    /**
     * Quiet hours began before the message could go out: it waits for their end. This is not an attempt.
     */
    private function defer(Delivery $delivery, CarbonImmutable $until): void
    {
        $this->queued($delivery)->update([
            'status' => ($delivery->attempts > 0 ? DeliveryStatus::RetryWait : DeliveryStatus::Scheduled)->value,
            'next_attempt_at' => $until,
            'updated_at' => now(),
        ]);
    }

    private function record(Delivery $delivery, SendResult $result, QuietHours $quiet): void
    {
        // The campaign may have been cancelled while the provider handled the call.
        $cancelled = DB::table('campaigns')->where('id', $delivery->campaign_id)->value('status') === CampaignStatus::Cancelled->value;

        $changes = match ($result->outcome) {
            SendOutcome::Sent => [
                'status' => DeliveryStatus::Sent->value,
                'provider_message_id' => $result->providerMessageId,
                'sent_at' => now(),
            ],
            SendOutcome::Rejected => [
                'status' => DeliveryStatus::Failed->value,
                'failed_at' => now(),
            ],
            // A rate limit is not an attempt (D-18).
            SendOutcome::RateLimited => ['attempts' => $delivery->attempts - 1] + ($cancelled
                ? ['status' => DeliveryStatus::Cancelled->value]
                : [
                    'status' => DeliveryStatus::RetryWait->value,
                    'next_attempt_at' => $quiet->firstMomentOutside(CarbonImmutable::now()->addSeconds($result->retryAfterSeconds ?? 1)),
                ]),
            // The provider did not take it, so after a cancel there is nothing left to do.
            SendOutcome::NotSent => $cancelled
                ? ['status' => DeliveryStatus::Cancelled->value]
                : $this->retryOrFail($delivery, $result, $quiet),
            // The provider may have it. After a cancel the next attempt only asks, so quiet hours do not matter.
            SendOutcome::Uncertain => $this->retryOrFail($delivery, $result, $cancelled ? null : $quiet),
        };

        DB::table('deliveries')
            ->where('id', $delivery->id)
            ->where('status', DeliveryStatus::Sending->value)
            ->update($changes + [
                'last_outcome' => $result->outcome->value,
                'last_reason' => $result->reason,
                'updated_at' => now(),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function retryOrFail(Delivery $delivery, SendResult $result, ?QuietHours $quiet): array
    {
        if ($delivery->attempts >= config('delivery.max_attempts')) {
            return ['status' => DeliveryStatus::Failed->value, 'failed_at' => now()];
        }

        $next = CarbonImmutable::now()->addMilliseconds($this->backoffMilliseconds($delivery->attempts) + (int) (($result->retryAfterSeconds ?? 0) * 1000));

        return [
            'status' => DeliveryStatus::RetryWait->value,
            'next_attempt_at' => $quiet === null ? $next : $quiet->firstMomentOutside($next),
        ];
    }

    /**
     * ≈5 s, 20 s, 1 min, 3 min, 10 min, each varied by up to 20%, so many failed messages do not retry at the same moment.
     */
    private function backoffMilliseconds(int $attempts): int
    {
        $steps = config('delivery.retry_backoff_seconds');
        $base = $steps[min($attempts, count($steps)) - 1] * 1000;
        $jitter = config('delivery.retry_jitter');

        return (int) round($base * (1 + (mt_rand() / mt_getrandmax() * 2 - 1) * $jitter));
    }

    private function queued(Delivery $delivery): Builder
    {
        return DB::table('deliveries')->where('id', $delivery->id)->where('status', DeliveryStatus::Queued->value);
    }
}
