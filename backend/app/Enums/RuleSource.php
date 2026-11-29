<?php

namespace App\Enums;

/**
 * Who wrote the current segment rule: Claude, or the marketer in the editor (D-05).
 */
enum RuleSource: string
{
    case Llm = 'llm';
    case Manual = 'manual';
}
