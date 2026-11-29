<?php

namespace App\Domain\Segment;

use App\Models\Customer;

/**
 * Counts the customers a rule matches, in total and per channel consent (D-29). Consent is not part of the rule.
 */
final class AudienceCounter
{
    public function __construct(private readonly RuleCompiler $compiler) {}

    /**
     * @param  array<string, mixed>  $rule  a rule returned by SegmentRuleValidator
     * @return array{total: int, sms: int, email: int}
     */
    public function count(array $rule): array
    {
        $row = $this->compiler->apply(Customer::query(), $rule)
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('count(*) filter (where sms_opt_in) as sms')
            ->selectRaw('count(*) filter (where email_opt_in) as email')
            ->first();

        return ['total' => (int) $row->total, 'sms' => (int) $row->sms, 'email' => (int) $row->email];
    }
}
