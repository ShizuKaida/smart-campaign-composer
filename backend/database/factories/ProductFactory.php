<?php

namespace Database\Factories;

use App\Enums\ProductCategory;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(3, true));
        $slug = Str::slug($name);

        return [
            'name' => $name,
            'slug' => $slug,
            'category' => fake()->randomElement(ProductCategory::cases()),
            'price' => fake()->randomFloat(2, 50, 5000),
            'image_url' => "https://cdn.example.com/product-images/{$slug}.webp",
            'url' => config('demo.shop_url')."/urun/{$slug}",
        ];
    }
}
