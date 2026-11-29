<?php

namespace Database\Seeders;

use App\Enums\ProductCategory;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Loads the product fixture. Images stay on the external CDN; only their URLs are stored (D-66).
 */
class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $fixture = json_decode(
            file_get_contents(database_path('data/products.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $shopUrl = rtrim(config('demo.shop_url'), '/');
        $now = now();

        $rows = array_map(function (array $product) use ($shopUrl, $now) {
            $slug = Str::slug($product['name']);

            return [
                'name' => $product['name'],
                'slug' => $slug,
                'category' => ProductCategory::from($product['category'])->value,
                'price' => $product['price'],
                'image_url' => $product['image_url'],
                'url' => "{$shopUrl}/urun/{$slug}",
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }, $fixture['products']);

        Product::query()->upsert($rows, ['slug'], ['name', 'category', 'price', 'image_url', 'url', 'updated_at']);
    }
}
