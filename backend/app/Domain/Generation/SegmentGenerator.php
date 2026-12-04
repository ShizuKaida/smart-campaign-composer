<?php

namespace App\Domain\Generation;

use App\Domain\Catalog\Catalog;
use App\Domain\Content\Links\LinkTarget;
use App\Domain\Content\Offers\Offer;
use App\Domain\Llm\LlmCallLog;
use App\Domain\Llm\LlmClient;
use App\Domain\Llm\LlmRequest;
use App\Domain\Llm\LlmUnavailable;
use App\Domain\Segment\RuleErrors;
use App\Domain\Segment\SegmentRuleValidator;
use App\Enums\LinkType;
use App\Enums\LlmPurpose;
use App\Enums\OfferType;
use App\Models\Campaign;

/**
 * Turns a campaign brief into a validated segment rule (D-74). The answer goes through the same validation as a
 * manually edited rule (D-29); if it fails, Claude gets the problems back and tries once more (D-40).
 */
final class SegmentGenerator
{
    private const MAX_ATTEMPTS = 2;

    public function __construct(
        private readonly LlmClient $llm,
        private readonly SegmentPrompt $prompt,
        private readonly SegmentRuleValidator $validator,
        private readonly LlmCallLog $log,
        private readonly Catalog $catalog,
    ) {}

    /**
     * @param  string|null  $brief  a new brief to read instead of the stored one; it is stored only with the rule (D-87)
     *
     * @throws LlmUnavailable
     */
    public function generate(Campaign $campaign, ?string $brief = null): SegmentGeneration
    {
        $messages = [['role' => 'user', 'content' => $this->prompt->brief($brief ?? $campaign->brief)]];

        for ($attempt = 1; ; $attempt++) {
            $request = new LlmRequest(LlmPurpose::Segment, $this->prompt->system(), $messages, $this->prompt->schema());
            $startedAt = hrtime(true);

            try {
                $response = $this->llm->complete($request);
            } catch (LlmUnavailable $e) {
                $this->log->record($campaign, $request, $this->llm->driver(), $attempt, $startedAt, null, false, [
                    ['code' => 'llm_unavailable', 'params' => ['reason' => $e->reason]],
                ]);

                throw $e;
            }

            if ($response->refused()) {
                $this->log->record($campaign, $request, $this->llm->driver(), $attempt, $startedAt, $response, false, [
                    ['code' => 'llm_refused', 'params' => []],
                ]);

                return SegmentGeneration::failed('llm_refused');
            }

            [$answer, $errors] = $this->read($response->text);
            $this->log->record($campaign, $request, $this->llm->driver(), $attempt, $startedAt, $response, $errors === [], $errors);

            if ($errors === []) {
                return SegmentGeneration::succeeded($answer['rule'], $answer['assumptions'], $answer['link'], $answer['offer'], $this->llm->driver());
            }

            if ($attempt === self::MAX_ATTEMPTS) {
                return SegmentGeneration::failed('segment_generation_failed', $errors);
            }

            $messages[] = ['role' => 'assistant', 'content' => $response->text];
            $messages[] = ['role' => 'user', 'content' => $this->prompt->repair($errors)];
        }
    }

    /**
     * @return array{0: array{rule: array<string, mixed>, assumptions: list<string>, link: LinkTarget, offer: Offer}|null, 1: list<array{path: string, code: string, params: array<string, mixed>}>}
     */
    private function read(string $text): array
    {
        $answer = json_decode($text);

        if (! is_object($answer)) {
            return [null, [['path' => '', 'code' => 'invalid_json', 'params' => []]]];
        }

        $errors = [];
        $assumptions = $answer->assumptions ?? [];

        if (! is_array($assumptions) || array_filter($assumptions, fn ($item) => ! is_string($item)) !== []) {
            $errors[] = ['path' => 'assumptions', 'code' => 'invalid_structure', 'params' => ['keyword' => 'type']];
        }

        $link = $this->link($answer->link ?? null, $errors);
        $offer = $this->offer($answer->offer ?? null, $errors);

        if (! isset($answer->rule) || ! is_object($answer->rule)) {
            return [null, [...$errors, ['path' => 'rule', 'code' => 'missing_rule', 'params' => []]]];
        }

        $result = $this->validator->validate($answer->rule);

        foreach ($result->errors() as $error) {
            $errors[] = ['path' => $error['path'] === '' ? 'rule' : RuleErrors::path('rule', $error['path'])] + $error;
        }

        return $errors === []
            ? [['rule' => $result->rule(), 'assumptions' => array_values($assumptions), 'link' => $link, 'offer' => $offer], []]
            : [null, $errors];
    }

    /**
     * Claude proposes one of the link types that need no address (D-79); a category page needs a catalog category.
     *
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    private function link(mixed $link, array &$errors): ?LinkTarget
    {
        if (! is_object($link)) {
            $errors[] = ['path' => 'link', 'code' => 'missing_link', 'params' => []];

            return null;
        }

        $type = LinkType::tryFrom(is_string($link->type ?? null) ? $link->type : '');

        if ($type === null || ! in_array($type->value, LinkType::proposable(), true)) {
            $errors[] = ['path' => 'link.type', 'code' => 'invalid_value', 'params' => ['allowed' => LinkType::proposable()]];

            return null;
        }

        if ($type !== LinkType::Category) {
            return new LinkTarget($type);
        }

        $category = $link->category ?? null;

        if (! is_string($category)) {
            $errors[] = ['path' => 'link.category', 'code' => 'missing_category', 'params' => []];

            return null;
        }

        if (! in_array($category, $this->catalog->categories(), true)) {
            $errors[] = ['path' => 'link.category', 'code' => 'unknown_category', 'params' => ['category' => $category]];

            return null;
        }

        return new LinkTarget($type, $category);
    }

    /**
     * The offer on the products, read from the brief (D-92). Only the numbers that belong to the type are kept.
     *
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    private function offer(mixed $offer, array &$errors): ?Offer
    {
        if (! is_object($offer)) {
            $errors[] = ['path' => 'offer', 'code' => 'missing_offer', 'params' => []];

            return null;
        }

        $type = OfferType::tryFrom(is_string($offer->type ?? null) ? $offer->type : '');

        if ($type === null) {
            $errors[] = ['path' => 'offer.type', 'code' => 'invalid_value', 'params' => ['allowed' => OfferType::values()]];

            return null;
        }

        $problems = Offer::check($type, $offer->percent ?? null, $offer->buy ?? null, $offer->pay ?? null);

        if ($problems !== []) {
            array_push($errors, ...$problems);

            return null;
        }

        return match ($type) {
            OfferType::Percent => Offer::percent($offer->percent),
            OfferType::BuyXPayY => Offer::buyXPayY($offer->buy, $offer->pay),
            OfferType::None => Offer::none(),
        };
    }
}
