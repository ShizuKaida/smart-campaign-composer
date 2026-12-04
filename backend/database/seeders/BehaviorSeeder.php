<?php

namespace Database\Seeders;

use App\Enums\CustomerEventType;
use App\Enums\DataSource;
use App\Models\Customer;
use App\Models\CustomerActivityProfile;
use App\Models\CustomerEvent;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SeededRandom;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Behavior over the last 120 days (D-64, D-65, D-91). Every customer gets a persona, so the demo data has the cases a
 * marketer asks about: carts with several products left behind, carts partly or fully bought, the same product put in
 * the cart again and again, window shoppers, loyal buyers, customers who went quiet, one-category shoppers and
 * expensive products left in the cart. The rest browse at random, as before.
 */
class BehaviorSeeder extends Seeder
{
    private const WINDOW_DAYS = 120;

    private const LOCAL_TIMEZONE = 'Europe/Istanbul';

    /** Share of customers per persona, in percent. */
    private const PERSONAS = [
        'casual' => 34,
        'inactive' => 6,
        'window_shopper' => 8,
        'multi_cart_abandoner' => 12,
        'partial_buyer' => 7,
        'full_buyer' => 7,
        'hesitant' => 5,
        'loyal' => 7,
        'dormant' => 6,
        'category_loyal' => 5,
        'big_ticket_abandoner' => 3,
    ];

    private const CART_ADD_CHANCE = 0.3;

    private const ORDER_CHANCE = 0.45;

    private const PREFERRED_CATEGORY_SHARE = 0.75;

    /** A product at or above this price counts as expensive. */
    private const BIG_TICKET_PRICE = 10_000;

    /** A session's events spread over at most 6 views × 5 minutes plus 10 minutes to the last cart addition. */
    private const MAX_SESSION_MINUTES = 60;

    /** Events written per insert. */
    private const INSERT_CHUNK = 1000;

    private SeededRandom $random;

    private CarbonImmutable $now;

    /** @var Collection<int, Product> */
    private Collection $products;

    /** @var Collection<string, Collection<int, Product>> */
    private Collection $byCategory;

    /** @var list<Product> */
    private array $bigTicket;

    /** @var list<array<string, mixed>> */
    private array $events = [];

    public function run(): void
    {
        $this->random = SeededRandom::for('behavior');
        $this->now = CarbonImmutable::now();

        $this->products = Product::query()->orderBy('id')->get(['id', 'category', 'price']);
        $this->byCategory = $this->products->groupBy(fn (Product $product) => $product->category->value);
        $this->bigTicket = $this->products->filter(fn (Product $product) => (float) $product->price >= self::BIG_TICKET_PRICE)->values()->all();

        $customers = Customer::query()->with('activityProfile')->orderBy('id')->get(['id', 'signed_up_at']);

        foreach ($customers as $customer) {
            $windowStart = CarbonImmutable::parse($customer->signed_up_at)->max($this->now->subDays(self::WINDOW_DAYS));
            $persona = (string) $this->random->weighted(self::PERSONAS);

            match ($persona) {
                'inactive' => null,
                'window_shopper' => $this->windowShopper($customer, $windowStart),
                'multi_cart_abandoner' => $this->multiCartAbandoner($customer, $windowStart),
                'partial_buyer' => $this->recentBuyer($customer, $windowStart, partly: true),
                'full_buyer' => $this->recentBuyer($customer, $windowStart, partly: false),
                'hesitant' => $this->hesitant($customer, $windowStart),
                'loyal' => $this->loyal($customer, $windowStart),
                'dormant' => $this->dormant($customer, $windowStart),
                'category_loyal' => $this->categoryLoyal($customer, $windowStart),
                'big_ticket_abandoner' => $this->bigTicketAbandoner($customer, $windowStart),
                default => $this->casual($customer, $windowStart),
            };

            if (count($this->events) >= self::INSERT_CHUNK) {
                $this->flush();
            }
        }

        $this->flush();
    }

    /**
     * Random browsing: views that partly become cart additions, some of which become an order.
     */
    private function casual(Customer $customer, CarbonImmutable $windowStart): void
    {
        $preferred = $this->random->faker->randomElements($this->byCategory->keys()->all(), 2);

        for ($session = $this->sessionCount(); $session > 0; $session--) {
            $this->browse($customer, $windowStart, 0, self::WINDOW_DAYS, $preferred, self::CART_ADD_CHANCE, self::ORDER_CHANCE);
        }
    }

    /**
     * Looks often, never puts anything in the cart.
     */
    private function windowShopper(Customer $customer, CarbonImmutable $windowStart): void
    {
        $preferred = $this->random->faker->randomElements($this->byCategory->keys()->all(), 2);

        for ($session = $this->random->between(3, 10); $session > 0; $session--) {
            $this->browse($customer, $windowStart, 0, self::WINDOW_DAYS, $preferred, 0, 0, maxViews: 6);
        }
    }

    /**
     * Some older history, then 2-5 products put in the cart in the last 30 days and left there.
     */
    private function multiCartAbandoner(Customer $customer, CarbonImmutable $windowStart): void
    {
        $preferred = $this->random->faker->randomElements($this->byCategory->keys()->all(), 2);

        for ($session = $this->random->between(0, 3); $session > 0; $session--) {
            $this->browse($customer, $windowStart, 45, self::WINDOW_DAYS, $preferred, self::CART_ADD_CHANCE, self::ORDER_CHANCE);
        }

        $startsAt = $this->sessionStart($customer, $windowStart, 1, 30);

        if ($startsAt !== null) {
            $this->cartSession($customer, $startsAt, $this->distinctProducts($this->random->between(2, 5), $preferred));
        }
    }

    /**
     * 1-4 products put in the cart in the last 45 days; all of them, or only some, are bought.
     */
    private function recentBuyer(Customer $customer, CarbonImmutable $windowStart, bool $partly): void
    {
        $startsAt = $this->sessionStart($customer, $windowStart, 1, 45);

        if ($startsAt === null) {
            return;
        }

        $products = $this->distinctProducts($partly ? $this->random->between(3, 4) : $this->random->between(1, 3));
        $carted = $this->cartSession($customer, $startsAt, $products);
        $bought = $partly ? array_slice($carted, 0, $this->random->between(1, count($carted) - 1)) : $carted;

        $this->order($customer, $bought, $carted);
    }

    /**
     * Puts the same product in the cart in 2-4 sessions over the last 60 days and never buys it.
     */
    private function hesitant(Customer $customer, CarbonImmutable $windowStart): void
    {
        $product = $this->random->pick($this->products->all());

        for ($session = $this->random->between(2, 4); $session > 0; $session--) {
            $startsAt = $this->sessionStart($customer, $windowStart, 1, 60);

            if ($startsAt !== null) {
                $this->cartSession($customer, $startsAt, [$product]);
            }
        }
    }

    /**
     * Many sessions, most carts bought, sometimes more than one piece.
     */
    private function loyal(Customer $customer, CarbonImmutable $windowStart): void
    {
        $preferred = $this->random->faker->randomElements($this->byCategory->keys()->all(), 3);

        for ($session = $this->random->between(10, 18); $session > 0; $session--) {
            $this->browse($customer, $windowStart, 0, self::WINDOW_DAYS, $preferred, 0.6, 0.85);
        }
    }

    /**
     * Was active 60-120 days ago and has not been back since.
     */
    private function dormant(Customer $customer, CarbonImmutable $windowStart): void
    {
        $preferred = $this->random->faker->randomElements($this->byCategory->keys()->all(), 2);

        for ($session = $this->random->between(3, 8); $session > 0; $session--) {
            $this->browse($customer, $windowStart, 60, self::WINDOW_DAYS, $preferred, 0.4, 0.6);
        }
    }

    /**
     * Only ever looks at one category.
     */
    private function categoryLoyal(Customer $customer, CarbonImmutable $windowStart): void
    {
        $category = [$this->random->pick($this->byCategory->keys()->all())];

        for ($session = $this->random->between(4, 10); $session > 0; $session--) {
            $this->browse($customer, $windowStart, 0, self::WINDOW_DAYS, $category, 0.4, 0.5, preferredShare: 1.0);
        }
    }

    /**
     * Looks at expensive products in the last 30 days and leaves one or two in the cart.
     */
    private function bigTicketAbandoner(Customer $customer, CarbonImmutable $windowStart): void
    {
        $startsAt = $this->sessionStart($customer, $windowStart, 1, 30);

        if ($startsAt === null || $this->bigTicket === []) {
            return;
        }

        $viewed = $this->random->faker->randomElements($this->bigTicket, min(3, count($this->bigTicket)));
        $at = $startsAt;

        foreach ($viewed as $product) {
            $at = $at->addMinutes($this->random->between(1, 5));
            $this->event($customer->id, CustomerEventType::ProductView, $product->id, $at);
        }

        $this->cartSession($customer, $at->addMinutes(1), array_slice($viewed, 0, $this->random->between(1, 2)));
    }

    /**
     * One session between `$minDaysAgo` and `$maxDaysAgo`: 1-`$maxViews` views, each put in the cart with
     * `$cartChance`; a cart is ordered with `$orderChance`.
     *
     * @param  list<string>  $preferred
     */
    private function browse(
        Customer $customer,
        CarbonImmutable $windowStart,
        int $minDaysAgo,
        int $maxDaysAgo,
        array $preferred,
        float $cartChance,
        float $orderChance,
        int $maxViews = 4,
        float $preferredShare = self::PREFERRED_CATEGORY_SHARE,
    ): void {
        $startsAt = $this->sessionStart($customer, $windowStart, $minDaysAgo, $maxDaysAgo);

        if ($startsAt === null) {
            return;
        }

        $carted = [];

        for ($view = 1, $views = $this->random->between(1, $maxViews); $view <= $views; $view++) {
            $product = $this->random->chance($preferredShare)
                ? $this->random->pick($this->byCategory[$this->random->pick($preferred)]->all())
                : $this->random->pick($this->products->all());

            $viewedAt = $startsAt->addMinutes($view * $this->random->between(1, 5));
            $this->event($customer->id, CustomerEventType::ProductView, $product->id, $viewedAt);

            if ($this->random->chance($cartChance)) {
                $cartedAt = $viewedAt->addMinutes($this->random->between(1, 10));
                $this->event($customer->id, CustomerEventType::CartAdd, $product->id, $cartedAt);
                $carted[] = [$product, $cartedAt];
            }
        }

        if ($carted !== [] && $this->random->chance($orderChance)) {
            $this->order($customer, $this->orderedProducts($carted), $carted);
        }
    }

    /**
     * Views each product and puts it in the cart.
     *
     * @param  list<Product>  $products
     * @return list<array{Product, CarbonImmutable}>
     */
    private function cartSession(Customer $customer, CarbonImmutable $startsAt, array $products): array
    {
        $carted = [];
        $at = $startsAt;

        foreach ($products as $product) {
            $at = $at->addMinutes($this->random->between(1, 5));
            $this->event($customer->id, CustomerEventType::ProductView, $product->id, $at);
            $at = $at->addMinutes($this->random->between(1, 5));
            $this->event($customer->id, CustomerEventType::CartAdd, $product->id, $at);
            $carted[] = [$product, $at];
        }

        return $carted;
    }

    /**
     * Places an order after the latest cart addition. Within three days, but never in the future: a cart from the
     * last minutes is bought within a quarter of an hour.
     *
     * @param  list<array{Product, CarbonImmutable}|array{Product, int}>  $items  carted entries, or [product, quantity]
     * @param  list<array{Product, CarbonImmutable}>  $carted
     */
    private function order(Customer $customer, array $items, array $carted): void
    {
        if ($items === []) {
            return;
        }

        // Views are not always in time order, so the last cart addition is not always the last entry.
        $lastCartedAt = array_reduce($carted, fn (?CarbonImmutable $latest, array $entry) => $latest === null || $entry[1]->greaterThan($latest) ? $entry[1] : $latest);
        $placedAt = $lastCartedAt->addMinutes($this->random->between(5, 72 * 60));

        if ($placedAt->greaterThanOrEqualTo($this->now)) {
            $placedAt = $lastCartedAt->addMinutes($this->random->between(5, 15));
        }

        if ($placedAt->greaterThanOrEqualTo($this->now)) {
            return;
        }

        $lines = array_map(
            fn (array $item) => $item[1] instanceof CarbonImmutable ? [$item[0], $this->quantity()] : $item,
            $items,
        );

        $this->insertOrder($customer->id, $placedAt, $lines);
    }

    /**
     * Each carted product is bought with 80% probability; an order always has at least one item.
     *
     * @param  list<array{Product, CarbonImmutable}>  $carted
     * @return list<array{Product, int}>
     */
    private function orderedProducts(array $carted): array
    {
        $items = [];

        foreach ($carted as $index => [$product]) {
            if ($index === 0 || $this->random->chance(0.8)) {
                $items[$product->id] = [$product, $this->quantity()];
            }
        }

        return array_values($items);
    }

    private function quantity(): int
    {
        return (int) $this->random->weighted([1 => 85, 2 => 12, 3 => 3]);
    }

    /**
     * `$count` different products, mostly from the preferred categories when there are any.
     *
     * @param  list<string>  $preferred
     * @return list<Product>
     */
    private function distinctProducts(int $count, array $preferred = []): array
    {
        $chosen = [];

        while (count($chosen) < $count) {
            $product = $preferred !== [] && $this->random->chance(self::PREFERRED_CATEGORY_SHARE)
                ? $this->random->pick($this->byCategory[$this->random->pick($preferred)]->all())
                : $this->random->pick($this->products->all());
            $chosen[$product->id] = $product;
        }

        return array_values($chosen);
    }

    /**
     * Inactive 15%, light 45%, regular 30%, heavy 10%.
     */
    private function sessionCount(): int
    {
        return match ($this->random->weighted(['inactive' => 15, 'light' => 45, 'regular' => 30, 'heavy' => 10])) {
            'inactive' => 0,
            'light' => $this->random->between(1, 3),
            'regular' => $this->random->between(4, 9),
            'heavy' => $this->random->between(10, 18),
        };
    }

    /**
     * A session starts on a random day between `$minDaysAgo` and `$maxDaysAgo`, at an hour drawn from the customer's
     * phone usage profile. Null when that range lies before the customer signed up.
     */
    private function sessionStart(Customer $customer, CarbonImmutable $windowStart, int $minDaysAgo, int $maxDaysAgo): ?CarbonImmutable
    {
        $maxDaysAgo = min($maxDaysAgo, (int) $windowStart->diffInDays($this->now));

        if ($maxDaysAgo < $minDaysAgo) {
            return null;
        }

        $profile = $customer->activityProfile;
        $hour = $profile instanceof CustomerActivityProfile ? (int) $this->random->weighted($profile->hourly_weights) : $this->random->between(9, 21);

        $startsAt = $this->now->subDays($this->random->between($minDaysAgo, $maxDaysAgo))
            ->setTimezone(self::LOCAL_TIMEZONE)
            ->setTime($hour, $this->random->between(0, 59))
            ->utc();

        // A session that starts too close to now would have events in the future.
        if ($startsAt->greaterThan($this->now->subMinutes(self::MAX_SESSION_MINUTES))) {
            $startsAt = $startsAt->subDay();
        }

        return $startsAt->lessThan($windowStart) ? null : $startsAt;
    }

    /**
     * @param  list<array{Product, int}>  $items
     */
    private function insertOrder(int $customerId, CarbonImmutable $placedAt, array $items): void
    {
        $lines = (new Collection($items))->map(function (array $item) {
            [$product, $quantity] = $item;
            $unitCents = (int) round((float) $product->price * 100);

            return ['product_id' => $product->id, 'quantity' => $quantity, 'unit_cents' => $unitCents, 'line_cents' => $unitCents * $quantity];
        });

        $orderId = Order::query()->insertGetId([
            'customer_id' => $customerId,
            'total_amount' => $this->money($lines->sum('line_cents')),
            'placed_at' => $placedAt,
            'source' => DataSource::Seed->value,
        ]);

        OrderItem::query()->insert($lines->map(fn (array $line) => [
            'order_id' => $orderId,
            'product_id' => $line['product_id'],
            'quantity' => $line['quantity'],
            'unit_price' => $this->money($line['unit_cents']),
            'line_total' => $this->money($line['line_cents']),
        ])->all());
    }

    private function event(int $customerId, CustomerEventType $type, int $productId, CarbonImmutable $occurredAt): void
    {
        $this->events[] = [
            'customer_id' => $customerId,
            'type' => $type->value,
            'product_id' => $productId,
            'occurred_at' => $occurredAt,
            'source' => DataSource::Seed->value,
        ];
    }

    private function flush(): void
    {
        if ($this->events !== []) {
            CustomerEvent::query()->insert($this->events);
            $this->events = [];
        }
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
