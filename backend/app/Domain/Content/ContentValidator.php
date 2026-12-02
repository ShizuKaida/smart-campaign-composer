<?php

namespace App\Domain\Content;

use App\Domain\Segment\RuleErrors;
use App\Enums\Channel;
use JsonException;

/**
 * The single validation path for content, whether Claude wrote it or the marketer edited it: structure against the
 * JSON Schema, then the texts themselves. Claude writes no HTML and no links (D-32); placeholders must be known.
 * Limits on the personalized text depend on the audience and are checked by ContentCheck.
 */
final class ContentValidator
{
    private const HTML = '/<\/?[a-z!][^>]*>/i';

    private const URL = '/\b(?:https?:\/\/|www\.)\S+/i';

    /** A placeholder directly followed by an apostrophe or a letter, i.e. with a suffix attached. */
    private const SUFFIXED_PLACEHOLDER = "/\\{\\{\\s*([a-z_]+)\\s*\\}\\}(?=['’\\p{L}])/u";

    public function __construct(
        private readonly ContentSchema $schema,
        private readonly ContentFields $fields,
        private readonly Variables $variables,
    ) {}

    /**
     * @param  string|object|array<string, mixed>  $content  a JSON string, or JSON decoded with or without associative arrays
     */
    public function validate(Channel $channel, string|object|array $content): ContentValidation
    {
        try {
            $decoded = is_string($content)
                ? json_decode($content, flags: JSON_THROW_ON_ERROR)
                : json_decode(json_encode($content), flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return ContentValidation::invalid([['path' => '', 'code' => 'invalid_json', 'params' => []]]);
        }

        $structureErrors = $this->schema->validate($channel, $decoded);

        if ($structureErrors !== []) {
            return ContentValidation::invalid($structureErrors);
        }

        $fields = $this->normalize(json_decode(json_encode($decoded), true));
        $errors = new RuleErrors;

        if (isset($fields['paragraphs'])) {
            $this->checkParagraphs($fields['paragraphs'], $errors);
        }

        $allowed = $this->variables->forChannel($channel);
        $limits = $this->fields->templateLimits($channel);

        foreach ($this->fields->texts($fields) as $path => $text) {
            $field = preg_replace('/\[\d+\]$/', '', $path);
            $this->checkText($path, $text, $allowed, $limits[$field] ?? null, $errors);
        }

        return $errors->isEmpty() ? ContentValidation::valid($fields) : ContentValidation::invalid($errors->all());
    }

    /**
     * @param  list<string>  $paragraphs
     */
    private function checkParagraphs(array $paragraphs, RuleErrors $errors): void
    {
        if ($paragraphs === []) {
            $errors->add('paragraphs', 'empty_field');
        }

        if (count($paragraphs) > ContentFields::MAX_PARAGRAPHS) {
            $errors->add('paragraphs', 'too_many_paragraphs', ['max' => ContentFields::MAX_PARAGRAPHS, 'count' => count($paragraphs)]);
        }
    }

    /**
     * @param  list<string>  $allowed
     */
    private function checkText(string $path, string $text, array $allowed, ?int $limit, RuleErrors $errors): void
    {
        if ($text === '') {
            $errors->add($path, 'empty_field');

            return;
        }

        foreach (array_unique(Variables::used($text)) as $variable) {
            if (! in_array($variable, $allowed, true)) {
                $errors->add($path, 'unknown_variable', ['variable' => $variable, 'allowed' => $allowed]);
            }
        }

        // A Turkish suffix depends on the word it follows: "{{city}}'deki" is right for İzmir and wrong for Ankara.
        preg_match_all(self::SUFFIXED_PLACEHOLDER, $text, $suffixed);

        foreach (array_unique($suffixed[1]) as $variable) {
            $errors->add($path, 'suffix_after_placeholder', ['variable' => $variable]);
        }

        if (preg_match(self::HTML, $text) === 1) {
            $errors->add($path, 'html_not_allowed');
        }

        if (preg_match(self::URL, $text) === 1) {
            $errors->add($path, 'url_not_allowed');
        }

        if ($limit !== null && mb_strlen($text) > $limit) {
            $errors->add($path, 'field_too_long', ['limit' => $limit, 'length' => mb_strlen($text)]);
        }
    }

    /**
     * Surrounding whitespace is dropped; nothing else in the text is changed (rule 5).
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function normalize(array $fields): array
    {
        return array_map(
            fn ($value) => is_array($value) ? array_map(fn ($item) => trim($item), array_values($value)) : trim($value),
            $fields,
        );
    }
}
