<?php

namespace App\Enums;

/**
 * Who wrote the current content of a channel: Claude, or the marketer in the editor.
 */
enum ContentSource: string
{
    case Llm = 'llm';
    case Manual = 'manual';
}
