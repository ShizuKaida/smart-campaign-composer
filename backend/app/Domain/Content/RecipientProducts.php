<?php

namespace App\Domain\Content;

use App\Domain\Content\Links\InterestedProducts;
use App\Domain\Content\Links\LinkBuilder;
use App\Domain\Content\Links\LinkTarget;
use App\Domain\Content\Links\ProductInterest;
use App\Enums\LinkType;
use App\Models\Campaign;
use App\Models\Product;

/**
 * The products chosen for each recipient, as the one list approval fixes (D-41): the products left in the cart and not
 * bought, at most ten, the latest first (D-23). When the link opens a product (D-79), that product leads the list, so
 * the list's first product is always the link's.
 */
final class RecipientProducts
{
    public const MAX = 10;

    /** The email shows this many; the rest are counted on a "+N" card (D-23). */
    public const SHOWN = 3;

    /** @var array<int, ProductCard> product ID => card, read once per product */
    private array $cards = [];

    public function __construct(
        private readonly InterestedProducts $interested,
        private readonly LinkBuilder $links,
    ) {}

    /**
     * @param  list<int>  $customerIds
     * @param  array<int, ?int>  $linkProducts  customer ID => the product the link opens (LinkBuilder::productsFor)
     * @return array<int, list<int>> customer ID => product IDs
     */
    public function forCustomers(Campaign $campaign, array $customerIds, array $linkProducts): array
    {
        $interest = ProductInterest::fromRule($campaign->segment_rule, (int) config('shop.interest_window_days'));
        $inCart = $this->interested->leftInCart($customerIds, $interest, self::MAX);
        $lists = [];

        foreach ($customerIds as $customerId) {
            $products = $inCart[$customerId] ?? [];
            $linkProduct = $linkProducts[$customerId] ?? null;

            if ($linkProduct !== null) {
                $products = array_slice([$linkProduct, ...array_values(array_diff($products, [$linkProduct]))], 0, self::MAX);
            }

            $lists[$customerId] = $products;
        }

        return $lists;
    }

    /**
     * The cards of these products in the same order; a product that no longer exists is left out.
     *
     * @param  list<int>  $productIds
     * @return list<ProductCard>
     */
    public function cards(array $productIds): array
    {
        $unread = array_values(array_diff($productIds, array_keys($this->cards)));

        if ($unread !== []) {
            foreach (Product::query()->whereIn('id', $unread)->get(['id', 'name', 'price', 'image_url']) as $product) {
                $this->cards[$product->id] = new ProductCard(
                    $product->name,
                    (float) $product->price,
                    $product->image_url,
                    $this->links->url(new LinkTarget(LinkType::Product), $product->id),
                );
            }
        }

        return array_values(array_filter(array_map(fn (int $id) => $this->cards[$id] ?? null, $productIds)));
    }
}
