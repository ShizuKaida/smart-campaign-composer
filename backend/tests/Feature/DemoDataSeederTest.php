<?php

namespace Tests\Feature;

use App\Enums\CustomerEventType;
use App\Models\Customer;
use App\Models\CustomerActivityProfile;
use App\Models\CustomerEvent;
use App\Models\Order;
use App\Models\Product;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_come_from_the_fixture_with_cdn_webp_images(): void
    {
        $this->seed(ProductSeeder::class);

        $products = Product::all();

        $this->assertCount(184, $products);
        $this->assertSame(7, $products->pluck('category')->unique()->count());

        foreach ($products as $product) {
            $this->assertMatchesRegularExpression('#^https://cdn\.dummyjson\.com/.+\.webp$#', $product->image_url);
            $this->assertStringStartsWith(config('shop.url').'/urun/', $product->url);
            $this->assertGreaterThan(0, (float) $product->price);
        }
    }

    public function test_product_seeder_can_run_again_without_duplicates(): void
    {
        $this->seed(ProductSeeder::class);
        $this->seed(ProductSeeder::class);

        $this->assertSame(184, Product::query()->count());
    }

    public function test_customers_are_fake_and_the_same_on_every_run(): void
    {
        config(['demo.seed.customers' => 120]);

        $this->seed(CustomerSeeder::class);
        $firstRun = $this->customerSnapshot();

        Customer::query()->delete();
        $this->seed(CustomerSeeder::class);

        $this->assertCount(120, $firstRun);
        $this->assertSame($firstRun, $this->customerSnapshot());

        foreach (Customer::all() as $customer) {
            $this->assertStringEndsWith('@example.com', $customer->email);
            $this->assertMatchesRegularExpression('/^\+905\d{9}$/', $customer->phone);
        }
    }

    public function test_some_customers_have_long_names(): void
    {
        $this->seed(CustomerSeeder::class);

        $longNames = Customer::all()->filter(
            fn (Customer $customer) => mb_strlen("{$customer->first_name} {$customer->last_name}") >= 25,
        );

        $this->assertGreaterThan(0, $longNames->count());
    }

    public function test_most_customers_have_a_24_hour_activity_profile(): void
    {
        $this->seed(CustomerSeeder::class);

        $customers = Customer::query()->count();
        $profiles = CustomerActivityProfile::all();

        $this->assertGreaterThan($customers * 0.85, $profiles->count());
        $this->assertLessThan($customers, $profiles->count());

        foreach ($profiles as $profile) {
            $this->assertCount(24, $profile->hourly_weights);
        }
    }

    public function test_behavior_is_consistent(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThan(0, CustomerEvent::query()->where('type', CustomerEventType::CartAdd)->count());
        $this->assertGreaterThan(0, Order::query()->count());

        // Order totals match their items.
        $this->assertSame(0, DB::table('orders')
            ->whereRaw('total_amount <> (select sum(line_total) from order_items where order_items.order_id = orders.id)')
            ->count());

        // Every ordered product was added to the cart by the same customer before the order.
        $this->assertSame(0, DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNotExists(fn ($query) => $query->from('customer_events')
                ->whereColumn('customer_events.customer_id', 'orders.customer_id')
                ->whereColumn('customer_events.product_id', 'order_items.product_id')
                ->where('customer_events.type', CustomerEventType::CartAdd->value)
                ->whereColumn('customer_events.occurred_at', '<', 'orders.placed_at'))
            ->count());

        // Nothing happens before signup or in the future.
        $this->assertSame(0, DB::table('customer_events')
            ->join('customers', 'customers.id', '=', 'customer_events.customer_id')
            ->where(fn ($query) => $query
                ->whereColumn('customer_events.occurred_at', '<', 'customers.signed_up_at')
                ->orWhere('customer_events.occurred_at', '>', now()))
            ->count());
    }

    public function test_the_sample_brief_audience_is_not_empty(): void
    {
        $this->seed(DatabaseSeeder::class);

        // "İstanbul'da son 30 günde sepetine ürün ekleyip alışveriş yapmayan kullanıcılar"
        $since = now()->subDays(30);

        $audience = Customer::query()
            ->where('city', 'İstanbul')
            ->whereHas('events', fn ($query) => $query
                ->where('type', CustomerEventType::CartAdd)
                ->where('occurred_at', '>=', $since))
            ->whereDoesntHave('orders', fn ($query) => $query->where('placed_at', '>=', $since))
            ->count();

        $this->assertGreaterThan(0, $audience);
    }

    public function test_every_customer_has_a_gender_and_both_genders_are_present(): void
    {
        $this->seed(CustomerSeeder::class);

        $this->assertSame(0, Customer::query()->whereNull('gender')->count());
        $this->assertEqualsCanonicalizing(['female', 'male'], Customer::query()->distinct()->pluck('gender')->map->value->all());
    }

    public function test_the_personas_produce_the_cases_campaigns_ask_about(): void
    {
        $this->seed(DatabaseSeeder::class);
        $since = now()->subDays(30);
        $cartAdds = fn () => DB::table('customer_events')->where('type', CustomerEventType::CartAdd->value);

        // Several different products left in the cart in the last 30 days, without an order since.
        $multiCart = $cartAdds()
            ->where('occurred_at', '>=', $since)
            ->whereNotExists(fn ($query) => $query->from('orders')
                ->whereColumn('orders.customer_id', 'customer_events.customer_id')
                ->where('placed_at', '>=', $since))
            ->groupBy('customer_id')
            ->havingRaw('count(distinct product_id) >= 2')
            ->pluck('customer_id');
        $this->assertGreaterThan(10, $multiCart->count(), 'multi-product abandoned carts');

        // The same product put in the cart more than once and never bought.
        $hesitant = $cartAdds()
            ->whereNotExists(fn ($query) => $query->from('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereColumn('orders.customer_id', 'customer_events.customer_id')
                ->whereColumn('order_items.product_id', 'customer_events.product_id'))
            ->select('customer_id', 'product_id')
            ->groupBy('customer_id', 'product_id')
            ->havingRaw('count(*) >= 2')
            ->get();
        $this->assertGreaterThan(5, $hesitant->count(), 'the same product carted again and again');

        // Bought before, nothing in the last 60 days.
        $dormant = Customer::query()
            ->whereHas('orders')
            ->whereDoesntHave('events', fn ($query) => $query->where('occurred_at', '>=', now()->subDays(60)))
            ->count();
        $this->assertGreaterThan(5, $dormant, 'customers who went quiet');

        // Looked at products but never put one in the cart.
        $windowShoppers = Customer::query()
            ->whereHas('events', fn ($query) => $query->where('type', CustomerEventType::ProductView))
            ->whereDoesntHave('events', fn ($query) => $query->where('type', CustomerEventType::CartAdd))
            ->count();
        $this->assertGreaterThan(10, $windowShoppers, 'window shoppers');

        // An expensive product left in the cart in the last 30 days.
        $bigTicket = $cartAdds()
            ->join('products', 'products.id', '=', 'customer_events.product_id')
            ->where('products.price', '>=', 10_000)
            ->where('occurred_at', '>=', $since)
            ->distinct()
            ->count('customer_id');
        $this->assertGreaterThan(5, $bigTicket, 'expensive products left in the cart');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function customerSnapshot(): array
    {
        return Customer::query()
            ->orderBy('email')
            ->get(['first_name', 'last_name', 'email', 'phone', 'city', 'sms_opt_in', 'email_opt_in'])
            ->toArray();
    }
}
