<?php

namespace App\Domain\Generation;

use App\Domain\Catalog\Catalog;
use App\Domain\Segment\SegmentRuleSchema;

/**
 * The prompt and answer schema for turning a brief into a segment rule. Prompts are in English and ask for Turkish
 * output (D-55); the catalog comes from the same definition the validator uses (D-68). The system prompt contains
 * nothing request-specific, so it stays cacheable.
 */
final class SegmentPrompt
{
    public function __construct(private readonly Catalog $catalog) {}

    public function system(): string
    {
        $catalog = json_encode($this->catalog->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
        You turn a marketer's campaign brief into an audience rule for a Turkish e-commerce store.

        Return JSON with two fields:
        - "rule": the audience rule, following the response schema.
        - "assumptions": the interpretations you made of the brief, as short sentences in Turkish. Mention every choice
          the brief left open, for example how a time window or "did not buy" was read. Return an empty list only if
          nothing was open to interpretation.

        How rules work:
        - A rule is a tree. The root is a group with "match": "all" (every child matches), "any" (at least one child
          matches) or "none" (no child matches). Groups nest at most 3 levels deep, with at most 20 conditions in total.
        - "attribute" compares a customer field with a value.
        - "event" counts a behavior in the last "within_days" days (1-365), or sums its amount. "Never did it" is
          aggregate "count", op "eq", value 0.
        - "sequence" matches customers with a first event in the last "within_days" days that was not followed by a
          second event. "same_product": true means the second event must be about the same product.
        - Channel consent is handled separately by the system. Never add conditions about consent, emails or phone numbers.

        Use only the names and values in this catalog:
        <catalog>{$catalog}</catalog>

        City names must be provinces from the catalog, spelled as listed. Categories must come from the catalog. Do not
        use "product_ids" filters: product IDs are not available to you.
        PROMPT;
    }

    public function brief(string $brief): string
    {
        return "<brief>\n{$brief}\n</brief>\n\nCreate the audience rule for this brief.";
    }

    /**
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    public function repair(array $errors): string
    {
        $list = json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return "The answer did not pass validation. Fix every problem below and return the complete corrected JSON.\n<errors>{$list}</errors>";
    }

    /**
     * `{rule, assumptions}`, with the rule part taken from the one segment rule schema file (D-39, D-71).
     *
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['rule', 'assumptions'],
            'properties' => [
                'rule' => ['$ref' => '#/$defs/group_level_1'],
                'assumptions' => [
                    'description' => 'Interpretations made of the brief, in Turkish.',
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
            ],
            '$defs' => SegmentRuleSchema::definition()['$defs'],
        ];
    }
}
