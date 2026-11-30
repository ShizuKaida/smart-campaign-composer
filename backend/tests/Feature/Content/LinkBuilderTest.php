<?php

namespace Tests\Feature\Content;

use App\Domain\Content\Links\LinkBuilder;
use App\Enums\CustomerEventType;
use App\Enums\LinkType;
use App\Enums\ProductCategory;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\CustomerEvent;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSegmentRules;
use Tests\TestCase;

class LinkBuilderTest extends TestCase
{
    use BuildsSegmentRules, RefreshDatabase;

    private Product $phone;

    private Product $lipstick;

    protected function setUp(): void
    {
        parent::setUp();

        $this->phone = Product::factory()->create(['category' => ProductCategory::Electronics]);
        $this->lipstick = Product::factory()->create(['category' => ProductCategory::Beauty]);
    }

    public function test_a_product_link_opens_the_latest_product_in_the_cart_that_was_not_bought(): void
    {
        $carter = Customer::factory()->create();
        $this->behavior($carter, CustomerEventType::CartAdd, $this->phone, daysAgo: 3);
        $this->behavior($carter, CustomerEventType::ProductView, $this->lipstick, daysAgo: 1);

        $buyer = Customer::factory()->create();
        $this->behavior($buyer, CustomerEventType::CartAdd, $this->phone, daysAgo: 5);
        Order::factory()->withProducts([$this->phone])->create(['customer_id' => $buyer->id, 'placed_at' => now()->subDays(2)]);
        $this->behavior($buyer, CustomerEventType::ProductView, $this->lipstick, daysAgo: 4);

        $idle = Customer::factory()->create();
        $longAgo = Customer::factory()->create();
        $this->behavior($longAgo, CustomerEventType::CartAdd, $this->phone, daysAgo: 60);

        $links = $this->links(LinkType::Product, null, [$carter, $buyer, $idle, $longAgo]);

        $this->assertSame([
            $carter->id => $this->productUrl($this->phone),
            $buyer->id => $this->productUrl($this->lipstick),
            $idle->id => 'https://shop.example.com',
            $longAgo->id => 'https://shop.example.com',
        ], $links);
    }

    public function test_the_rule_narrows_the_products_and_sets_the_time_window(): void
    {
        $customer = Customer::factory()->create();
        $this->behavior($customer, CustomerEventType::CartAdd, $this->phone, daysAgo: 3);
        $this->behavior($customer, CustomerEventType::ProductView, $this->lipstick, daysAgo: 50);

        $beauty = $this->group('all', $this->event('product_view', 90, 'count', 'gte', 1, ['categories' => ['beauty']]));
        $excludedBeauty = $this->group('all', $this->group('none', $this->event('product_view', 90, 'count', 'gte', 1, ['categories' => ['beauty']])));

        $this->assertSame($this->productUrl($this->lipstick), $this->links(LinkType::Product, null, [$customer], $beauty)[$customer->id]);
        $this->assertSame($this->productUrl($this->phone), $this->links(LinkType::Product, null, [$customer], $excludedBeauty)[$customer->id],
            'behavior under a "none" group is not what the audience is interested in');
    }

    public function test_filters_mean_the_same_as_in_the_segment(): void
    {
        $tablet = Product::factory()->create(['category' => ProductCategory::Electronics]);
        $customer = Customer::factory()->create();
        $this->behavior($customer, CustomerEventType::CartAdd, $this->phone, daysAgo: 3);
        $this->behavior($customer, CustomerEventType::CartAdd, $tablet, daysAgo: 2);
        $this->behavior($customer, CustomerEventType::CartAdd, $this->lipstick, daysAgo: 1);

        $phoneInElectronics = $this->group('all', $this->event('cart_add', 30, 'count', 'gte', 1, [
            'categories' => ['electronics'],
            'product_ids' => [$this->phone->id],
        ]));
        $phoneOrBeauty = $this->group('any',
            $this->event('cart_add', 30, 'count', 'gte', 1, ['product_ids' => [$this->phone->id]]),
            $this->event('cart_add', 30, 'count', 'gte', 1, ['categories' => ['beauty']]),
        );

        $this->assertSame($this->productUrl($this->phone), $this->links(LinkType::Product, null, [$customer], $phoneInElectronics)[$customer->id],
            'within a condition both filters apply, so the newer tablet does not count');
        $this->assertSame($this->productUrl($this->lipstick), $this->links(LinkType::Product, null, [$customer], $phoneOrBeauty)[$customer->id],
            'each condition counts on its own');
    }

    public function test_other_link_types_are_the_same_for_everyone(): void
    {
        $customer = Customer::factory()->create();
        $this->behavior($customer, CustomerEventType::CartAdd, $this->phone, daysAgo: 3);

        $this->assertSame('https://shop.example.com/cart', $this->links(LinkType::Cart, null, [$customer])[$customer->id]);
        $this->assertSame('https://shop.example.com/category?slug=electronics', $this->links(LinkType::Category, 'electronics', [$customer])[$customer->id]);
        $this->assertSame('https://shop.example.com', $this->links(LinkType::Home, null, [$customer])[$customer->id]);
        $this->assertSame('https://kampanya.shop.example.com/kis', $this->links(LinkType::Custom, null, [$customer], url: 'https://kampanya.shop.example.com/kis')[$customer->id]);
    }

    public function test_a_custom_link_must_be_on_an_allowed_host(): void
    {
        $links = $this->app->make(LinkBuilder::class);

        $this->assertTrue($links->allows('https://shop.example.com/kis-indirimi'));
        $this->assertTrue($links->allows('http://kampanya.shop.example.com'));
        $this->assertFalse($links->allows('https://evil.com/shop.example.com'));
        $this->assertFalse($links->allows('https://notshop.example.com'));
        $this->assertFalse($links->allows('ftp://shop.example.com'));
        $this->assertFalse($links->allows('shop.example.com/kis'));

        config(['shop.link_hosts' => ['partner.example.org']]);
        $this->assertTrue($links->allows('https://partner.example.org/kampanya'));
    }

    /**
     * @param  list<Customer>  $customers
     * @param  array<string, mixed>|null  $rule
     * @return array<int, string>
     */
    private function links(LinkType $type, ?string $category, array $customers, ?array $rule = null, ?string $url = null): array
    {
        $campaign = Campaign::factory()->create([
            'segment_rule' => $rule ?? $this->group('all', $this->attribute('age', 'gte', 0)),
            'link_type' => $type,
            'link_category' => $category,
            'link_url' => $url,
        ]);

        return $this->app->make(LinkBuilder::class)->forCustomers($campaign, array_map(fn (Customer $customer) => $customer->id, $customers));
    }

    private function behavior(Customer $customer, CustomerEventType $type, Product $product, int $daysAgo): void
    {
        CustomerEvent::factory()->create([
            'customer_id' => $customer->id,
            'type' => $type,
            'product_id' => $product->id,
            'occurred_at' => now()->subDays($daysAgo),
        ]);
    }

    private function productUrl(Product $product): string
    {
        return "https://shop.example.com/productDetails?productId={$product->id}";
    }
}
