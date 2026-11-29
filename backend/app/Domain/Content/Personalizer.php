<?php

namespace App\Domain\Content;

/**
 * Fills {{placeholders}} for one recipient. Preview, the approval check and sending all use this one code path (D-31),
 * so the text that is checked is the text that is sent. It never shortens or changes the result (rule 5).
 */
final class Personalizer
{
    public function render(string $template, Recipient $recipient): string
    {
        return preg_replace_callback(
            Variables::PATTERN,
            fn (array $match) => $recipient->value($match[1]) ?? $match[0],
            $template,
        );
    }

    /**
     * Character count as people read it: "İ" and "a" are one character each (D-80).
     */
    public function length(string $template, Recipient $recipient): int
    {
        return mb_strlen($this->render($template, $recipient));
    }
}
