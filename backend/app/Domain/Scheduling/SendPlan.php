<?php

namespace App\Domain\Scheduling;

use Carbon\CarbonImmutable;

/**
 * When the campaign was asked to start, when its messages actually go out, and whether quiet hours moved them.
 */
final readonly class SendPlan
{
    public function __construct(
        public CarbonImmutable $requestedAt,
        public CarbonImmutable $sendAt,
        public bool $shiftedByQuietHours,
    ) {}

    /**
     * @return array{requested_at: string, send_at: string, shifted_by_quiet_hours: bool}
     */
    public function toArray(): array
    {
        return [
            'requested_at' => $this->requestedAt->toIso8601String(),
            'send_at' => $this->sendAt->toIso8601String(),
            'shifted_by_quiet_hours' => $this->shiftedByQuietHours,
        ];
    }
}
