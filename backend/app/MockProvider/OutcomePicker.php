<?php

namespace App\MockProvider;

/**
 * Decides what happens to a request (D-83): a queued scenario first, then, unless failures are off, an invalid
 * recipient (fixed per address) or a random failure by the configured rates.
 */
final class OutcomePicker
{
    public function __construct(private readonly Scenarios $scenarios) {}

    public function pick(string $to): Outcome
    {
        $scripted = $this->scenarios->next($to);

        if ($scripted !== null) {
            return $scripted;
        }

        if (! config('mock_provider.failures')) {
            return Outcome::Accepted;
        }

        if ($this->isInvalid($to)) {
            return Outcome::InvalidRecipient;
        }

        $roll = mt_rand() / mt_getrandmax();
        $threshold = 0.0;

        foreach (config('mock_provider.rates') as $outcome => $rate) {
            $threshold += $rate;

            if ($roll < $threshold) {
                return Outcome::from($outcome);
            }
        }

        return Outcome::Accepted;
    }

    /**
     * The same address is always valid or always invalid, so a retry gets the same answer.
     */
    public function isInvalid(string $to): bool
    {
        return crc32(mb_strtolower(trim($to))) % 10000 < config('mock_provider.invalid_recipient_rate') * 10000;
    }
}
