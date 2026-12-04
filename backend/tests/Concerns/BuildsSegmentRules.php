<?php

namespace Tests\Concerns;

/**
 * Short builders for segment rules in tests (rule format: D-67).
 */
trait BuildsSegmentRules
{
    /**
     * @param  array<string, mixed>  ...$children
     * @return array<string, mixed>
     */
    protected function group(string $match, array ...$children): array
    {
        return ['type' => 'group', 'match' => $match, 'children' => $children];
    }

    /**
     * @return array<string, mixed>
     */
    protected function attribute(string $field, string $op, mixed $value): array
    {
        return ['type' => 'attribute', 'field' => $field, 'op' => $op, 'value' => $value];
    }

    /**
     * @param  array<string, list<string|int>>|null  $filters
     * @return array<string, mixed>
     */
    protected function event(string $event, int $withinDays, string $aggregate, string $op, int|float $value, ?array $filters = null): array
    {
        $condition = [
            'type' => 'event',
            'event' => $event,
            'within_days' => $withinDays,
            'aggregate' => $aggregate,
            'op' => $op,
            'value' => $value,
        ];

        return $filters === null ? $condition : $condition + ['filters' => $filters];
    }

    /**
     * Claude's answer for a segment: `{rule, assumptions, link, offer}` (D-74, D-79, D-92).
     *
     * @param  array<string, mixed>  $rule
     * @param  list<string>  $assumptions
     * @param  array<string, mixed>|null  $link
     * @param  array<string, mixed>|null  $offer
     * @return array<string, mixed>
     */
    protected function segmentAnswer(
        array $rule,
        array $assumptions = [],
        ?array $link = ['type' => 'home', 'category' => null],
        ?array $offer = ['type' => 'none', 'percent' => null, 'buy' => null, 'pay' => null],
    ): array {
        return ['rule' => $rule, 'assumptions' => $assumptions]
            + ($link === null ? [] : ['link' => $link])
            + ($offer === null ? [] : ['offer' => $offer]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function sequence(string $first, int $withinDays, string $notFollowedBy, bool $sameProduct, ?int $thenWithinDays = null): array
    {
        $then = ['event' => $notFollowedBy, 'same_product' => $sameProduct];

        return [
            'type' => 'sequence',
            'first' => ['event' => $first, 'within_days' => $withinDays],
            'not_followed_by' => $thenWithinDays === null ? $then : $then + ['within_days' => $thenWithinDays],
        ];
    }
}
