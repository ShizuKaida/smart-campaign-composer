<?php

namespace App\Enums;

/**
 * What an LLM call is for. Content generation is added in M5.
 */
enum LlmPurpose: string
{
    case Segment = 'segment';
}
