<?php

namespace App\Domain\Segment\Conditions;

use InvalidArgumentException;

/**
 * The condition types a rule may contain, by their `type` value.
 */
final class ConditionTypes
{
    /** @var array<string, ConditionType> */
    private array $types = [];

    public function __construct(AttributeCondition $attribute, EventCondition $event, SequenceCondition $sequence)
    {
        foreach ([$attribute, $event, $sequence] as $type) {
            $this->types[$type->type()] = $type;
        }
    }

    public function get(string $type): ConditionType
    {
        return $this->types[$type] ?? throw new InvalidArgumentException("Unknown condition type [{$type}].");
    }
}
