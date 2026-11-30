<?php

namespace App\Http\Requests;

use App\Domain\Scheduling\QuietHours;
use App\Enums\SendMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * How the marketer wants to send (D-21, D-22): now or at a time, and the quiet hours. Used by the plan preview and the
 * approval, so both read the same input.
 */
class SendPlanRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(SendMode::class)],
            'starts_at' => ['required_if:mode,'.SendMode::Scheduled->value, 'nullable', 'date', 'after:now'],
            'quiet_start' => ['required_with:quiet_end', 'nullable', 'date_format:H:i'],
            'quiet_end' => ['required_with:quiet_start', 'nullable', 'date_format:H:i'],
        ];
    }

    public function mode(): SendMode
    {
        return SendMode::from($this->validated('mode'));
    }

    public function startsAt(): ?CarbonImmutable
    {
        $startsAt = $this->validated('starts_at');

        return $this->mode() === SendMode::Scheduled && $startsAt !== null ? CarbonImmutable::parse($startsAt)->utc() : null;
    }

    public function quietHours(): QuietHours
    {
        $start = $this->validated('quiet_start');

        return $start === null ? QuietHours::defaults() : QuietHours::of($start, $this->validated('quiet_end'));
    }
}
