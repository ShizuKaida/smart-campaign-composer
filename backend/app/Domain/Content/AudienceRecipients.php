<?php

namespace App\Domain\Content;

use App\Domain\Content\Links\LinkBuilder;
use App\Domain\Content\Links\LinkTarget;
use App\Domain\Segment\RuleCompiler;
use App\Enums\Channel;
use App\Models\Campaign;
use App\Models\Customer;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The customers a campaign's channel would reach: those its segment rule matches who accept the channel. Consent is
 * not part of the rule (D-29); it is applied here and checked again right before sending (rule 5).
 */
final class AudienceRecipients
{
    private const CHUNK = 500;

    public function __construct(
        private readonly RuleCompiler $compiler,
        private readonly LinkBuilder $links,
    ) {}

    /**
     * Reads the audience in chunks, so a large one does not have to fit in memory.
     *
     * @return Generator<int, Recipient>
     */
    public function each(Campaign $campaign, Channel $channel): Generator
    {
        foreach ($this->query($campaign, $channel)->lazyById(self::CHUNK)->chunk(self::CHUNK) as $customers) {
            foreach ($this->recipients($campaign, $customers->collect()->values()) as $recipient) {
                yield $recipient;
            }
        }
    }

    public function find(Campaign $campaign, Channel $channel, int $customerId): ?Recipient
    {
        $customer = $this->query($campaign, $channel)->whereKey($customerId)->first();

        return $customer === null ? null : $this->recipients($campaign, collect([$customer]))[0];
    }

    /**
     * @return Builder<Customer>
     */
    private function query(Campaign $campaign, Channel $channel): Builder
    {
        return $this->compiler->apply(Customer::query(), $campaign->segment_rule ?? [])
            ->where($channel->consentColumn(), true)
            ->select(['id', 'first_name', 'last_name', 'city']);
    }

    /**
     * @param  Collection<int, Customer>  $customers
     * @return list<Recipient>
     */
    private function recipients(Campaign $campaign, Collection $customers): array
    {
        $target = LinkTarget::of($campaign);
        $products = $this->links->productsFor($campaign, $customers->pluck('id')->all());

        return $customers->map(fn (Customer $customer) => new Recipient(
            $customer->id,
            $customer->first_name,
            $customer->last_name,
            $customer->city,
            $this->links->url($target, $products[$customer->id]),
            $products[$customer->id],
        ))->all();
    }
}
