<?php

namespace App\Domain\Content\Links;

use App\Domain\Segment\Conditions\ProductFilters;
use App\Domain\Segment\Conditions\Window;
use App\Enums\CustomerEventType;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Picks the product each recipient is most interested in (D-79): the latest product added to the cart and not bought
 * afterwards, otherwise the latest product viewed and not bought afterwards. Customers with neither get no product.
 * It also lists the products each recipient left in the cart, for the email (D-23).
 */
final class InterestedProducts
{
    public function __construct(private readonly ProductFilters $productFilters) {}

    /**
     * @param  list<int>  $customerIds
     * @return array<int, int> customer ID => product ID
     */
    public function forCustomers(array $customerIds, ProductInterest $interest): array
    {
        $picked = [];

        foreach ([CustomerEventType::CartAdd, CustomerEventType::ProductView] as $type) {
            $remaining = array_values(array_diff($customerIds, array_keys($picked)));

            if ($remaining === []) {
                break;
            }

            foreach ($this->latestNotBought($remaining, $type, $interest) as $row) {
                $picked[(int) $row->customer_id] = (int) $row->product_id;
            }
        }

        return $picked;
    }

    /**
     * The products each customer added to the cart and did not buy afterwards, the latest added first (D-23).
     *
     * @param  list<int>  $customerIds
     * @return array<int, list<int>> customer ID => product IDs; customers without any are left out
     */
    public function leftInCart(array $customerIds, ProductInterest $interest, int $limit): array
    {
        $rows = $this->notBought($customerIds, CustomerEventType::CartAdd, $interest)
            ->select(['event.customer_id', 'event.product_id'])
            ->selectRaw('max(event.occurred_at) as last_added')
            ->groupBy('event.customer_id', 'event.product_id')
            ->orderBy('event.customer_id')
            ->orderByDesc('last_added')
            ->orderByDesc('event.product_id')
            ->get();

        $products = [];

        foreach ($rows as $row) {
            $customerId = (int) $row->customer_id;

            if (count($products[$customerId] ?? []) < $limit) {
                $products[$customerId][] = (int) $row->product_id;
            }
        }

        return $products;
    }

    /**
     * @param  list<int>  $customerIds
     * @return iterable<object{customer_id: int, product_id: int}>
     */
    private function latestNotBought(array $customerIds, CustomerEventType $type, ProductInterest $interest): iterable
    {
        return $this->notBought($customerIds, $type, $interest)
            ->selectRaw('distinct on (event.customer_id) event.customer_id, event.product_id')
            ->orderBy('event.customer_id')
            ->orderByDesc('event.occurred_at')
            ->orderByDesc('event.id')
            ->get();
    }

    /**
     * Events of this type in the interest window, on products of interest, not followed by a purchase of the product.
     *
     * @param  list<int>  $customerIds
     */
    private function notBought(array $customerIds, CustomerEventType $type, ProductInterest $interest): Builder
    {
        return DB::table('customer_events as event')
            ->whereIn('event.customer_id', $customerIds)
            ->where('event.type', $type->value)
            ->where('event.occurred_at', '>=', Window::since($interest->windowDays))
            ->when($interest->filtersProducts(), fn (Builder $query) => $this->matchingProducts($query, $interest))
            ->whereNotExists(fn (Builder $later) => $later->from('order_items as later_item')
                ->join('orders as later_order', 'later_order.id', '=', 'later_item.order_id')
                ->whereColumn('later_order.customer_id', 'event.customer_id')
                ->whereColumn('later_item.product_id', 'event.product_id')
                ->whereColumn('later_order.placed_at', '>', 'event.occurred_at'));
    }

    /**
     * The segment's own filter code decides what matches, so a link never opens a product the rule filtered out.
     */
    private function matchingProducts(Builder $query, ProductInterest $interest): void
    {
        $query->where(function (Builder $products) use ($interest) {
            foreach ($interest->filters as $filters) {
                $products->orWhere(fn (Builder $set) => $this->productFilters->apply($set, 'event.product_id', $filters));
            }
        });
    }
}
