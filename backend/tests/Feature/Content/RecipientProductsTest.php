<?php

namespace Tests\Feature\Content;

use App\Domain\Content\AudienceRecipients;
use App\Domain\Content\MessageRenderer;
use App\Domain\Content\Offers\Offer;
use App\Domain\Content\RecipientProducts;
use App\Enums\Channel;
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

/**
 * The products chosen for each recipient and shown in the email (D-23, D-41).
 */
class RecipientProductsTest extends TestCase
{
    use BuildsSegmentRules, RefreshDatabase;

    public function test_the_products_left_in_the_cart_come_latest_first_and_bought_ones_are_left_out(): void
    {
        [$first, $bought, $latest] = Product::factory()->count(3)->create()->all();
        $customer = Customer::factory()->create();
        $this->behavior($customer, CustomerEventType::CartAdd, $first, daysAgo: 5);
        $this->behavior($customer, CustomerEventType::CartAdd, $bought, daysAgo: 4);
        $this->behavior($customer, CustomerEventType::CartAdd, $latest, daysAgo: 1);
        // Added again: it counts once, at its latest addition.
        $this->behavior($customer, CustomerEventType::CartAdd, $first, daysAgo: 2);
        Order::factory()->withProducts([$bought])->create(['customer_id' => $customer->id, 'placed_at' => now()->subDays(3)]);
        $idle = Customer::factory()->create();

        $this->assertSame([
            $customer->id => [$latest->id, $first->id],
            $idle->id => [],
        ], $this->products(LinkType::Home, [$customer, $idle]));
    }

    public function test_the_list_keeps_ten_products_and_the_rule_narrows_them(): void
    {
        $customer = Customer::factory()->create();
        $shoes = Product::factory()->count(11)->create(['category' => ProductCategory::ShoesAndAccessories]);
        $phone = Product::factory()->create(['category' => ProductCategory::Electronics]);

        foreach ($shoes as $index => $shoe) {
            $this->behavior($customer, CustomerEventType::CartAdd, $shoe, daysAgo: 20 - $index);
        }

        $this->behavior($customer, CustomerEventType::CartAdd, $phone, daysAgo: 1);
        $shoeShoppers = $this->group('all', $this->event('cart_add', 30, 'count', 'gte', 1, ['categories' => ['shoes_and_accessories']]));

        $products = $this->products(LinkType::Home, [$customer], $shoeShoppers)[$customer->id];

        $this->assertCount(RecipientProducts::MAX, $products);
        $this->assertNotContains($phone->id, $products, 'a product outside the rule is not what the audience is interested in');
        $this->assertSame($shoes->last()->id, $products[0]);
    }

    public function test_the_product_the_link_opens_leads_the_list(): void
    {
        [$inCart, $viewed] = Product::factory()->count(2)->create()->all();
        $carter = Customer::factory()->create();
        $this->behavior($carter, CustomerEventType::CartAdd, $inCart, daysAgo: 2);
        $viewer = Customer::factory()->create();
        $this->behavior($viewer, CustomerEventType::ProductView, $viewed, daysAgo: 1);

        $this->assertSame([
            $carter->id => [$inCart->id],
            // No cart: the viewed product the link opens is the one product, so the list still starts with the link's.
            $viewer->id => [$viewed->id],
        ], $this->products(LinkType::Product, [$carter, $viewer]));
        $this->assertSame([], $this->products(LinkType::Home, [$viewer])[$viewer->id], 'a viewed product is not in the cart');
    }

    public function test_the_email_shows_three_products_and_counts_the_rest(): void
    {
        $products = collect(range(1, 5))->map(fn (int $index) => Product::factory()->create([
            'name' => "Ürün {$index}",
            'price' => 1299.9,
            'image_url' => "https://cdn.example.com/{$index}.webp",
        ]));
        $customer = Customer::factory()->create(['city' => 'İzmir']);

        foreach ($products as $index => $product) {
            $this->behavior($customer, CustomerEventType::CartAdd, $product, daysAgo: 10 - $index);
        }

        $html = $this->email($customer);

        // The latest three, in order.
        $this->assertSame(1, preg_match('/Ürün 5.*Ürün 4.*Ürün 3/s', $html));
        $this->assertStringNotContainsString('Ürün 2', $html);
        $this->assertStringContainsString('src="https://cdn.example.com/5.webp"', $html);
        $this->assertStringContainsString('1.299,90 TL', $html);
        $this->assertStringContainsString('+2', $html);
        $this->assertStringContainsString("productId={$products[4]->id}", $html);
    }

    public function test_a_percentage_offer_shows_the_old_and_the_new_price(): void
    {
        $html = $this->email($this->customerWithCart(1000.0), Offer::percent(15));

        $this->assertSame(1, preg_match('/line-through;">\s*1\.000,00 TL.*850,00 TL/s', $html));
        $this->assertStringContainsString('%15</div>', $html);
    }

    public function test_a_buy_x_pay_y_offer_puts_a_ribbon_on_each_card_and_keeps_the_price(): void
    {
        $html = $this->email($this->customerWithCart(1000.0), Offer::buyXPayY(3, 2));

        $this->assertStringContainsString('3 al 2 öde</div>', $html);
        $this->assertStringContainsString('1.000,00 TL', $html);
        $this->assertStringNotContainsString('line-through', $html);
    }

    public function test_without_an_offer_a_card_shows_only_the_price(): void
    {
        $html = $this->email($this->customerWithCart(1000.0));

        $this->assertStringContainsString('1.000,00 TL', $html);
        $this->assertStringNotContainsString('line-through', $html);
        $this->assertStringNotContainsString('rotate(45deg)', $html);
    }

    public function test_an_email_without_products_has_no_product_cards(): void
    {
        $html = $this->email(Customer::factory()->create(['city' => 'İzmir']));

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('ürün daha', $html);
    }

    /**
     * @param  list<Customer>  $customers
     * @param  array<string, mixed>|null  $rule
     * @return array<int, list<int>>
     */
    private function products(LinkType $type, array $customers, ?array $rule = null): array
    {
        $campaign = Campaign::factory()->create([
            'segment_rule' => $rule ?? $this->group('all', $this->attribute('age', 'gte', 0)),
            'link_type' => $type,
        ]);

        return collect($customers)->mapWithKeys(fn (Customer $customer) => [
            $customer->id => $this->app->make(AudienceRecipients::class)->find($campaign, Channel::Email, $customer->id)->productIds,
        ])->all();
    }

    private function customerWithCart(float $price): Customer
    {
        $customer = Customer::factory()->create(['city' => 'İzmir']);
        $this->behavior($customer, CustomerEventType::CartAdd, Product::factory()->create(['price' => $price]), daysAgo: 1);

        return $customer;
    }

    private function email(Customer $customer, ?Offer $offer = null): string
    {
        $campaign = Campaign::factory()->create([
            'segment_rule' => $this->group('all', $this->attribute('city', 'in', ['İzmir'])),
            'link_type' => LinkType::Home,
        ]);
        $recipient = $this->app->make(AudienceRecipients::class)->find($campaign, Channel::Email, $customer->id);

        return $this->app->make(MessageRenderer::class)->render(Channel::Email, [
            'subject' => 'Konu',
            'preheader' => 'Ön metin',
            'headline' => 'Başlık',
            'paragraphs' => ['Paragraf'],
            'button_text' => 'Sepete git',
        ], $recipient, $offer)['html'];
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
}
