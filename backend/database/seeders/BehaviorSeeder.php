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
 * Browsing sessions over the last 120 days: product views, some of which become cart additions, some of which become
 * orders (D-64, D-65). Many carts are left without an order, so abandoned-cart audiences are not empty.
 */
class BehaviorSeeder extends Seeder
{
    private const WINDOW_DAYS = 120;

    private const LOCAL_TIMEZONE = 'Europe/Istanbul';

    private const CART_ADD_CHANCE = 0.3;

    private const ORDER_CHANCE = 0.45;

    private const PREFERRED_CATEGORY_SHARE = 0.75;

    /** A session's events spread over at most 4 views × 5 minutes plus 10 minutes to the last cart addition. */
    private const MAX_SESSION_MINUTES = 30;

    /** Events written per insert. */
    private const INSERT_CHUNK = 1000;

    public function run(): void
    {
        $random = SeededRandom::for('behavior');
        $now = CarbonImmutable::now();

        $products = Product::query()->orderBy('id')->get(['id', 'category', 'price']);
        $productsByCategory = $products->groupBy(fn (Product $product) => $product->category->value);

        $customers = Customer::query()->with('activityProfile')->orderBy('id')->get(['id', 'signed_up_at']);

        // Rows are written as they are made, so memory stays flat however many customers SEED_CUSTOMERS asks for.
        $events = [];

        foreach ($customers as $customer) {
            $windowStart = CarbonImmutable::parse($customer->signed_up_at)->max($now->subDays(self::WINDOW_DAYS));
            $preferredCategories = $random->faker->randomElements($productsByCategory->keys()->all(), 2);

            for ($session = $this->sessionCount($random); $session > 0; $session--) {
                $startsAt = $this->sessionStart($random, $windowStart, $now, $customer->activityProfile);

                if ($startsAt === null) {
                    continue;
                }

                $carted = [];

                for ($view = 1, $views = $random->between(1, 4); $view <= $views; $view++) {
                    $product = $random->chance(self::PREFERRED_CATEGORY_SHARE)
                        ? $random->pick($productsByCategory[$random->pick($preferredCategories)]->all())
                        : $random->pick($products->all());

                    $viewedAt = $startsAt->addMinutes($view * $random->between(1, 5));
                    $events[] = $this->event($customer->id, CustomerEventType::ProductView, $product->id, $viewedAt);

                    if ($random->chance(self::CART_ADD_CHANCE)) {
                        $cartedAt = $viewedAt->addMinutes($random->between(1, 10));
                        $events[] = $this->event($customer->id, CustomerEventType::CartAdd, $product->id, $cartedAt);
                        $carted[] = [$product, $cartedAt];
                    }
                }

                if ($carted !== [] && $random->chance(self::ORDER_CHANCE)) {
                    // After the latest cart addition: views are not in time order, so that is not always the last one.
                    $lastCartedAt = array_reduce($carted, fn (?CarbonImmutable $latest, array $entry) => $latest === null || $entry[1]->greaterThan($latest) ? $entry[1] : $latest);
                    $placedAt = $lastCartedAt->addMinutes($random->between(5, 72 * 60));

                    if ($placedAt->lessThan($now)) {
                        $this->insertOrder($random, $customer->id, $placedAt, $this->orderedProducts($random, $carted));
                    }
                }
            }

            if (count($events) >= self::INSERT_CHUNK) {
                CustomerEvent::query()->insert($events);
                $events = [];
            }
        }

        if ($events !== []) {
            CustomerEvent::query()->insert($events);
        }
    }

    /**
     * Inactive 15%, light 45%, regular 30%, heavy 10%.
     */
    private function sessionCount(SeededRandom $random): int
    {
        return match ($random->weighted(['inactive' => 15, 'light' => 45, 'regular' => 30, 'heavy' => 10])) {
            'inactive' => 0,
            'light' => $random->between(1, 3),
            'regular' => $random->between(4, 9),
            'heavy' => $random->between(10, 18),
        };
    }

    /**
     * A session starts on a random day in the window, at an hour drawn from the customer's phone usage profile.
     */
    private function sessionStart(
        SeededRandom $random,
        CarbonImmutable $windowStart,
        CarbonImmutable $now,
        ?CustomerActivityProfile $profile,
    ): ?CarbonImmutable {
        $hour = $profile !== null ? (int) $random->weighted($profile->hourly_weights) : $random->between(9, 21);

        $startsAt = $now->subDays($random->between(0, (int) $windowStart->diffInDays($now)))
            ->setTimezone(self::LOCAL_TIMEZONE)
            ->setTime($hour, $random->between(0, 59))
            ->utc();

        // A session that starts too close to now would have events in the future.
        if ($startsAt->greaterThan($now->subMinutes(self::MAX_SESSION_MINUTES))) {
            $startsAt = $startsAt->subDay();
        }

        return $startsAt->lessThan($windowStart) ? null : $startsAt;
    }

    /**
     * Each carted product is bought with 80% probability; an order always has at least one item.
     *
     * @param  list<array{Product, CarbonImmutable}>  $carted
     * @return list<array{Product, int}>
     */
    private function orderedProducts(SeededRandom $random, array $carted): array
    {
        $items = [];

        foreach ($carted as $index => [$product]) {
            if ($index === 0 || $random->chance(0.8)) {
                $items[$product->id] = [$product, (int) $random->weighted([1 => 85, 2 => 12, 3 => 3])];
            }
        }

        return array_values($items);
    }

    /**
     * @param  list<array{Product, int}>  $items
     */
    private function insertOrder(SeededRandom $random, int $customerId, CarbonImmutable $placedAt, array $items): void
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

    /**
     * @return array<string, mixed>
     */
    private function event(int $customerId, CustomerEventType $type, int $productId, CarbonImmutable $occurredAt): array
    {
        return [
            'customer_id' => $customerId,
            'type' => $type->value,
            'product_id' => $productId,
            'occurred_at' => $occurredAt,
            'source' => DataSource::Seed->value,
        ];
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
