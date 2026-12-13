<?php

namespace Database\Factories;

use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'brand_id' => Brand::factory(),
            'product_unit_id' => fn () => ProductUnit::firstOrCreate(['name' => 'Piece'], ['symbol' => 'pcs'])->id,
            'code' => strtoupper(fake()->unique()->bothify('P-#####')),
            'name' => ucfirst(fake()->words(3, true)),
            'default_purchase_price' => fake()->randomFloat(2, 1, 50),
            'is_active' => true,
        ];
    }
}
