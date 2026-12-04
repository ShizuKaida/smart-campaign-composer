<?php

namespace Tests\Feature\Segment;

use App\Domain\Segment\AudienceCounter;
use App\Domain\Segment\RuleCompiler;
use App\Domain\Segment\SegmentRuleValidator;
use App\Enums\ProductCategory;
use App\Models\Customer;
use App\Models\CustomerEvent;
use App\Models\Order;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSegmentRules;
use Tests\TestCase;

class RuleCompilerTest extends TestCase
{
    use BuildsSegmentRules, RefreshDatabase;

    private Product $headphones;

    private Product $lipstick;

    protected function setUp(): void
    {
        parent::setUp();

        $this->headphones = Product::factory()->create(['category' => ProductCategory::Electronics, 'price' => 200]);
        $this->lipstick = Product::factory()->create(['category' => ProductCategory::Beauty, 'price' => 100]);
    }

    public function test_customer_attributes(): void
    {
        $young = $this->customer('young', [
            'city' => 'İstanbul',
            'birth_date' => today()->subYears(30),
            'signed_up_at' => now()->subDays(10),
        ]);
        $older = $this->customer('older', [
            'city' => 'Ankara',
            'birth_date' => today()->subYears(45)->subDay(),
            'signed_up_at' => now()->subDays(400),
        ]);

        $this->assertMatches([$young], $this->group('all', $this->attribute('city', 'in', ['İstanbul'])));
        $this->assertMatches([$older], $this->group('all', $this->attribute('city', 'not_in', ['İstanbul'])));
        $this->assertMatches([$young], $this->group('all', $this->attribute('age', 'eq', 30)), 'a 30th birthday today counts as 30');
        $this->assertMatches([$young], $this->group('all', $this->attribute('age', 'between', [25, 35])));
        $this->assertMatches([$older], $this->group('all', $this->attribute('age', 'gt', 30)));
        $this->assertMatches([], $this->group('all', $this->attribute('age', 'lt', 30)));
        $this->assertMatches([$young], $this->group('all', $this->attribute('days_since_signup', 'lt', 30)));
        $this->assertMatches([$older], $this->group('all', $this->attribute('days_since_signup', 'gte', 365)));
    }

    public function test_gender_selects_customers_by_their_gender(): void
    {
        $woman = $this->customer('woman', ['gender' => 'female']);
        $man = $this->customer('man', ['gender' => 'male']);

        $this->assertMatches([$woman], $this->group('all', $this->attribute('gender', 'in', ['female'])));
        $this->assertMatches([$woman], $this->group('all', $this->attribute('gender', 'not_in', ['male'])));
        $this->assertMatches([$woman, $man], $this->group('all', $this->attribute('gender', 'in', ['female', 'male'])));
    }

    public function test_age_on_29_february_does_not_move_birthdays_into_march(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-29 12:00'));
        $eighteen = $this->customer('eighteen', ['birth_date' => '2010-02-28']);
        $seventeen = $this->customer('seventeen', ['birth_date' => '2010-03-01']);

        $this->assertMatches([$eighteen], $this->group('all', $this->attribute('age', 'gte', 18)), 'born on 1 March, still 17');
        $this->assertMatches([$seventeen], $this->group('all', $this->attribute('age', 'lte', 17)));
    }

    public function test_event_counts_use_the_time_window_and_filters(): void
    {
        $recent = $this->customer('recent cart');
        $this->cartAdd($recent, $this->headphones, daysAgo: 5);

        $old = $this->customer('old cart');
        $this->cartAdd($old, $this->headphones, daysAgo: 60);

        $twice = $this->customer('two carts');
        $this->cartAdd($twice, $this->headphones, daysAgo: 3);
        $this->cartAdd($twice, $this->lipstick, daysAgo: 2);

        $this->assertMatches([$recent, $twice], $this->group('all', $this->event('cart_add', 30, 'count', 'gte', 1)));
        $this->assertMatches([$old], $this->group('all', $this->event('cart_add', 30, 'count', 'eq', 0)));
        $this->assertMatches([$twice], $this->group('all', $this->event('cart_add', 30, 'count', 'gte', 2)));
        $this->assertMatches([$recent, $old], $this->group('all', $this->event('cart_add', 90, 'count', 'lt', 2)));
        $this->assertMatches([$twice], $this->group('all', $this->event('cart_add', 30, 'count', 'gte', 1, ['categories' => ['beauty']])));
        $this->assertMatches([$recent, $twice], $this->group('all',
            $this->event('cart_add', 30, 'count', 'gte', 1, ['product_ids' => [$this->headphones->id]])));
    }

    public function test_purchase_count_counts_orders_not_items(): void
    {
        $oneBigOrder = $this->customer('one order, two products');
        $this->order($oneBigOrder, [$this->headphones, $this->lipstick], daysAgo: 3);

        $twoOrders = $this->customer('two orders');
        $this->order($twoOrders, [$this->lipstick], daysAgo: 10);
        $this->order($twoOrders, [$this->lipstick], daysAgo: 5);

        $this->assertMatches([$oneBigOrder], $this->group('all', $this->event('purchase', 30, 'count', 'eq', 1)));
        $this->assertMatches([$twoOrders], $this->group('all', $this->event('purchase', 30, 'count', 'gte', 2)));
        $this->assertMatches([$oneBigOrder], $this->group('all',
            $this->event('purchase', 30, 'count', 'gte', 1, ['categories' => ['electronics']])));
    }

    public function test_purchase_total_amount_sums_matching_lines(): void
    {
        $spender = $this->customer('spender');
        $this->order($spender, [$this->headphones, $this->lipstick], daysAgo: 3);

        $small = $this->customer('small');
        $this->order($small, [$this->lipstick], daysAgo: 3);

        $this->assertMatches([$spender], $this->group('all', $this->event('purchase', 30, 'total_amount', 'gt', 250)));
        $this->assertMatches([$spender, $small], $this->group('all',
            $this->event('purchase', 30, 'total_amount', 'gte', 100, ['categories' => ['beauty']])));
        $this->assertMatches([], $this->group('all',
            $this->event('purchase', 30, 'total_amount', 'gt', 150, ['categories' => ['beauty']])));
    }

    public function test_the_two_readings_of_the_sample_brief_differ(): void
    {
        $abandoned = $this->customer('carted, bought nothing');
        $this->cartAdd($abandoned, $this->headphones, daysAgo: 5);

        $boughtSomethingElse = $this->customer('carted headphones, bought lipstick');
        $this->cartAdd($boughtSomethingElse, $this->headphones, daysAgo: 5);
        $this->order($boughtSomethingElse, [$this->lipstick], daysAgo: 3);

        $boughtIt = $this->customer('carted headphones, bought them');
        $this->cartAdd($boughtIt, $this->headphones, daysAgo: 5);
        $this->order($boughtIt, [$this->headphones], daysAgo: 4);

        $boughtBeforeCarting = $this->customer('bought headphones, then carted them again');
        $this->order($boughtBeforeCarting, [$this->headphones], daysAgo: 6);
        $this->cartAdd($boughtBeforeCarting, $this->headphones, daysAgo: 5);

        // (a) Added to the cart in the last 30 days and made no purchase in the last 30 days.
        $this->assertMatches([$abandoned], $this->group('all',
            $this->event('cart_add', 30, 'count', 'gte', 1),
            $this->event('purchase', 30, 'count', 'eq', 0),
        ));

        // (b) Added a product to the cart and did not buy that product afterwards.
        $this->assertMatches([$abandoned, $boughtSomethingElse, $boughtBeforeCarting], $this->group('all',
            $this->sequence('cart_add', 30, 'purchase', true),
        ));

        // Without "same product": no purchase at all after the cart addition.
        $this->assertMatches([$abandoned, $boughtBeforeCarting], $this->group('all',
            $this->sequence('cart_add', 30, 'purchase', false),
        ));
    }

    public function test_a_purchase_outside_the_follow_up_window_does_not_count(): void
    {
        $lateBuyer = $this->customer('bought ten days after carting');
        $this->cartAdd($lateBuyer, $this->headphones, daysAgo: 20);
        $this->order($lateBuyer, [$this->headphones], daysAgo: 10);

        $this->assertMatches([$lateBuyer], $this->group('all', $this->sequence('cart_add', 30, 'purchase', true, thenWithinDays: 3)));
        $this->assertMatches([], $this->group('all', $this->sequence('cart_add', 30, 'purchase', true)));
    }

    public function test_views_not_followed_by_a_cart_addition(): void
    {
        $browser = $this->customer('only looked');
        $this->productView($browser, $this->headphones, daysAgo: 4);

        $carter = $this->customer('looked and carted');
        $this->productView($carter, $this->headphones, daysAgo: 4);
        $this->cartAdd($carter, $this->headphones, daysAgo: 3);

        $this->assertMatches([$browser], $this->group('all', $this->sequence('product_view', 30, 'cart_add', true)));
    }

    public function test_any_and_none_groups(): void
    {
        $istanbul = $this->customer('istanbul', ['city' => 'İstanbul']);
        $ankara = $this->customer('ankara', ['city' => 'Ankara']);
        $izmir = $this->customer('izmir', ['city' => 'İzmir']);

        $this->assertMatches([$istanbul, $ankara], $this->group('any',
            $this->attribute('city', 'in', ['İstanbul']),
            $this->attribute('city', 'in', ['Ankara']),
        ));

        $this->assertMatches([$izmir], $this->group('none',
            $this->attribute('city', 'in', ['İstanbul']),
            $this->attribute('city', 'in', ['Ankara']),
        ));

        $this->assertMatches([$ankara], $this->group('all',
            $this->group('none', $this->attribute('city', 'in', ['İstanbul'])),
            $this->group('any', $this->attribute('city', 'in', ['Ankara']), $this->attribute('city', 'in', ['Bursa'])),
        ));
    }

    public function test_audience_counts_consent_per_channel(): void
    {
        $this->customer('sms only', ['city' => 'İstanbul', 'sms_opt_in' => true, 'email_opt_in' => false]);
        $this->customer('email only', ['city' => 'İstanbul', 'sms_opt_in' => false, 'email_opt_in' => true]);
        $this->customer('both', ['city' => 'İstanbul', 'sms_opt_in' => true, 'email_opt_in' => true]);
        $this->customer('neither', ['city' => 'İstanbul', 'sms_opt_in' => false, 'email_opt_in' => false]);
        $this->customer('elsewhere', ['city' => 'Ankara']);

        $rule = $this->validated($this->group('all', $this->attribute('city', 'in', ['İstanbul'])));

        $this->assertSame(['total' => 4, 'sms' => 2, 'email' => 2], $this->app->make(AudienceCounter::class)->count($rule));
    }

    /**
     * @param  list<Customer>  $expected
     * @param  array<string, mixed>  $rule
     */
    private function assertMatches(array $expected, array $rule, string $message = ''): void
    {
        $actual = $this->app->make(RuleCompiler::class)
            ->apply(Customer::query(), $this->validated($rule))
            ->orderBy('id')
            ->pluck('first_name')
            ->all();

        $this->assertSame(array_map(fn (Customer $customer) => $customer->first_name, $expected), $actual, $message);
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     */
    private function validated(array $rule): array
    {
        $result = $this->app->make(SegmentRuleValidator::class)->validate($rule);
        $this->assertTrue($result->isValid(), json_encode($result->errors()));

        return $result->rule();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function customer(string $label, array $attributes = []): Customer
    {
        return Customer::factory()->create(['first_name' => $label] + $attributes);
    }

    private function productView(Customer $customer, Product $product, int $daysAgo): void
    {
        CustomerEvent::factory()->for($customer)->for($product)->create(['occurred_at' => now()->subDays($daysAgo)]);
    }

    private function cartAdd(Customer $customer, Product $product, int $daysAgo): void
    {
        CustomerEvent::factory()->cartAdd()->for($customer)->for($product)->create(['occurred_at' => now()->subDays($daysAgo)]);
    }

    /**
     * @param  list<Product>  $products
     */
    private function order(Customer $customer, array $products, int $daysAgo): void
    {
        Order::factory()->for($customer)->withProducts($products)->create(['placed_at' => now()->subDays($daysAgo)]);
    }
}
