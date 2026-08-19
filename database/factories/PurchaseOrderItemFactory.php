<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrderItem>
 */
class PurchaseOrderItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantityOrdered = fake()->numberBetween(1, 50);
        $unitCost = fake()->randomFloat(2, 5, 1500);

        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'product_id' => Product::factory(),
            'quantity_ordered' => $quantityOrdered,
            'quantity_received' => 0,
            'unit_cost' => $unitCost,
            'line_total' => round($quantityOrdered * $unitCost, 2),
        ];
    }

    public function partiallyReceived(): static
    {
        return $this->state(fn (array $attributes): array => [
            'quantity_received' => fake()->numberBetween(1, max(1, $attributes['quantity_ordered'] - 1)),
        ]);
    }

    public function fullyReceived(): static
    {
        return $this->state(fn (array $attributes): array => [
            'quantity_received' => $attributes['quantity_ordered'],
        ]);
    }
}
