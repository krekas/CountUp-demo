<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $purchasePrice = fake()->randomFloat(2, 5, 2500);
        $minimumStockLevel = fake()->numberBetween(2, 20);

        return [
            'category_id' => Category::factory(),
            'preferred_supplier_id' => Supplier::factory(),
            'name' => Str::title(fake()->unique()->words(3, asText: true)),
            'sku' => Str::upper(fake()->unique()->bothify('???-#####')),
            'barcode' => fake()->unique()->ean13(),
            'brand' => fake()->company(),
            'supplier_product_code' => Str::upper(fake()->bothify('??####')),
            'description' => fake()->optional()->paragraph(),
            'image_path' => null,
            'unit' => 'item',
            'storage_location' => fake()->randomElement(['A', 'B', 'C', 'D']).'-'.fake()->numerify('##').'-'.fake()->numerify('#'),
            'purchase_price' => $purchasePrice,
            'selling_price' => round($purchasePrice * fake()->randomFloat(2, 1.3, 2.2), 2),
            'quantity_on_hand' => fake()->numberBetween($minimumStockLevel + 5, $minimumStockLevel + 80),
            'minimum_stock_level' => $minimumStockLevel,
            'default_reorder_quantity' => fake()->numberBetween(5, 40),
            'is_active' => true,
            'discontinued_at' => null,
        ];
    }

    public function healthyStock(): static
    {
        return $this->state(fn (array $attributes): array => [
            'quantity_on_hand' => $attributes['minimum_stock_level'] + fake()->numberBetween(10, 60),
        ]);
    }

    public function lowStock(): static
    {
        return $this->state(function (array $attributes): array {
            $minimumStockLevel = max(3, $attributes['minimum_stock_level']);

            return [
                'minimum_stock_level' => $minimumStockLevel,
                'quantity_on_hand' => fake()->numberBetween(1, $minimumStockLevel),
            ];
        });
    }

    public function outOfStock(): static
    {
        return $this->state(fn (array $attributes): array => [
            'quantity_on_hand' => 0,
        ]);
    }

    public function discontinued(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
            'discontinued_at' => fake()->dateTimeBetween('-1 year', '-1 week'),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    public function withoutSupplier(): static
    {
        return $this->state(fn (array $attributes): array => [
            'preferred_supplier_id' => null,
            'supplier_product_code' => null,
        ]);
    }
}
