<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'category_id' => fn () => Category::firstOrCreate(['name' => 'Minuman'])->id,
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'name' => 'Menu '.fake()->unique()->word(),
            'price' => 25000,
            'is_available' => true,
        ];
    }
}
