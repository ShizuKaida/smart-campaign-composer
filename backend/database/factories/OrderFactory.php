<?php

namespace Database\Factories;

use App\Enums\DataSource;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'total_amount' => 0,
            'placed_at' => fake()->dateTimeBetween('-30 days'),
            'source' => DataSource::Seed,
        ];
    }

    /**
     * Adds one item per product (quantity 1) and sets the order total to their sum.
     *
     * @param  list<Product>  $products
     */
    public function withProducts(array $products): static
    {
        return $this->afterCreating(function (Order $order) use ($products) {
            foreach ($products as $product) {
                $order->items()->create([
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'unit_price' => $product->price,
                    'line_total' => $product->price,
                ]);
            }

            $order->update(['total_amount' => $order->items()->sum('line_total')]);
        });
    }
}
