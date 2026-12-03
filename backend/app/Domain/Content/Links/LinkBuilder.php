<?php

namespace App\Domain\Content\Links;

use App\Enums\LinkType;
use App\Models\Campaign;

/**
 * Builds each recipient's {{link}} from the campaign's link target (D-79). Claude never writes a URL; links come from
 * the shop's configuration, product data and, for a custom target, an address the marketer entered (D-32).
 */
final class LinkBuilder
{
    public function __construct(private readonly InterestedProducts $products) {}

    /**
     * @param  list<int>  $customerIds
     * @return array<int, string> customer ID => URL
     */
    public function forCustomers(Campaign $campaign, array $customerIds): array
    {
        $target = LinkTarget::of($campaign);

        return array_map(fn (?int $productId) => $this->url($target, $productId), $this->productsFor($campaign, $customerIds));
    }

    /**
     * The product each customer's link opens; null when the link is not a product link or there is no product. Approval
     * fixes it as the first of the recipient's products (D-23, D-41).
     *
     * @param  list<int>  $customerIds
     * @return array<int, ?int> customer ID => product ID
     */
    public function productsFor(Campaign $campaign, array $customerIds): array
    {
        if (LinkTarget::of($campaign)->type !== LinkType::Product) {
            return array_fill_keys($customerIds, null);
        }

        $interest = ProductInterest::fromRule($campaign->segment_rule, (int) config('shop.interest_window_days'));
        $products = $this->products->forCustomers($customerIds, $interest);
        $chosen = [];

        foreach ($customerIds as $customerId) {
            $chosen[$customerId] = $products[$customerId] ?? null;
        }

        return $chosen;
    }

    /**
     * A product target without a product falls back to the home page, so {{link}} always has a value (D-32).
     */
    public function url(LinkTarget $target, ?int $productId = null): string
    {
        $shop = config('shop.url');
        $paths = config('shop.paths');

        return match ($target->type) {
            LinkType::Product => $productId === null ? $shop : $shop.str_replace('{product}', (string) $productId, $paths['product']),
            LinkType::Cart => $shop.$paths['cart'],
            LinkType::Category => $shop.str_replace('{category}', rawurlencode((string) $target->category), $paths['category']),
            LinkType::Home => $shop,
            LinkType::Custom => (string) $target->url,
        };
    }

    /**
     * A custom link must be an http(s) address on the shop's host, a subdomain of it, or an extra allowed host.
     */
    public function allows(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');

        if (! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || $host === '') {
            return false;
        }

        $shopHost = strtolower((string) parse_url(config('shop.url'), PHP_URL_HOST));

        return $host === $shopHost
            || str_ends_with($host, '.'.$shopHost)
            || in_array($host, array_map('strtolower', config('shop.link_hosts')), true);
    }
}
