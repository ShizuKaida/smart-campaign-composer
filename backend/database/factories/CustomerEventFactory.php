<?php

namespace Database\Factories;

use App\Enums\CustomerEventType;
use App\Enums\DataSource;
use App\Models\Customer;
use App\Models\CustomerEvent;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerEvent>
 */
class CustomerEventFactory extends Factory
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
            'type' => CustomerEventType::ProductView,
            'product_id' => Product::factory(),
            'occurred_at' => fake()->dateTimeBetween('-30 days'),
            'source' => DataSource::Seed,
        ];
    }

    public function cartAdd(): static
    {
        return $this->state(fn (array $attributes) => ['type' => CustomerEventType::CartAdd]);
    }
}
