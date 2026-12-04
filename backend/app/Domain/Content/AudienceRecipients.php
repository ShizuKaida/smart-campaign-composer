<?php

namespace App\Domain\Content;

use App\Domain\Content\Links\LinkBuilder;
use App\Domain\Content\Links\LinkTarget;
use App\Domain\Segment\RuleCompiler;
use App\Enums\Channel;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Delivery;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The customers a campaign's channel reaches. Before approval: those its segment rule matches who accept the channel;
 * consent is not part of the rule (D-29), it is applied here and checked again right before sending (rule 5). After
 * approval: the recipients fixed then, each with the products fixed for them (D-41), so a preview or a check shows
 * exactly what is sent, whatever the rule or the customers' behavior did since.
 */
final class AudienceRecipients
{
    private const CHUNK = 500;

    public function __construct(
        private readonly RuleCompiler $compiler,
        private readonly LinkBuilder $links,
        private readonly RecipientProducts $products,
    ) {}

    /**
     * Reads the recipients in chunks, so a large audience does not have to fit in memory.
     *
     * @return Generator<int, Recipient>
     */
    public function each(Campaign $campaign, Channel $channel): Generator
    {
        if ($campaign->isLocked()) {
            yield from $this->fixed($campaign, $channel);

            return;
        }

        foreach ($this->query($campaign, $channel)->lazyById(self::CHUNK)->chunk(self::CHUNK) as $customers) {
            foreach ($this->recipients($campaign, $customers->collect()->values()) as $recipient) {
                yield $recipient;
            }
        }
    }

    public function find(Campaign $campaign, Channel $channel, int $customerId): ?Recipient
    {
        if ($campaign->isLocked()) {
            return $this->fixed($campaign, $channel, $customerId)->current();
        }

        $customer = $this->query($campaign, $channel)->whereKey($customerId)->first();

        return $customer === null ? null : $this->recipients($campaign, collect([$customer]))[0];
    }

    /**
     * The recipient of one approved message: the products fixed at approval and the customer's current name (D-41).
     * Sending and the preview of an approved campaign both build it here (D-31).
     */
    public function forDelivery(Delivery $delivery): Recipient
    {
        $customer = $delivery->customer;
        $productIds = array_map('intval', $delivery->recipient->product_ids);

        return new Recipient(
            $customer->id,
            $customer->first_name,
            $customer->last_name,
            $customer->city,
            $this->links->url(LinkTarget::of($delivery->campaign), $delivery->recipient->linkProductId()),
            $productIds,
            $this->products->cards($productIds),
        );
    }

    /**
     * One recipient per message of the channel created at approval.
     *
     * @return Generator<int, Recipient>
     */
    private function fixed(Campaign $campaign, Channel $channel, ?int $customerId = null): Generator
    {
        $deliveries = Delivery::query()
            ->with(['customer', 'recipient'])
            ->where('campaign_id', $campaign->id)
            ->where('channel', $channel->value)
            ->when($customerId !== null, fn (Builder $query) => $query->where('customer_id', $customerId))
            ->lazyById(self::CHUNK);

        foreach ($deliveries as $delivery) {
            yield $this->forDelivery($delivery->setRelation('campaign', $campaign));
        }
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
        $customerIds = $customers->pluck('id')->all();
        $linkProducts = $this->links->productsFor($campaign, $customerIds);
        $productIds = $this->products->forCustomers($campaign, $customerIds, $linkProducts);

        return $customers->map(fn (Customer $customer) => new Recipient(
            $customer->id,
            $customer->first_name,
            $customer->last_name,
            $customer->city,
            $this->links->url($target, $linkProducts[$customer->id]),
            $productIds[$customer->id],
            $this->products->cards($productIds[$customer->id]),
        ))->all();
    }
}
