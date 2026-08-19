<?php

namespace Database\Factories;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement(StockMovementType::cases());
        $quantity = fake()->numberBetween(1, 25);

        return [
            'product_id' => Product::factory(),
            'user_id' => User::factory(),
            'purchase_order_item_id' => null,
            'type' => $type,
            'quantity' => $type->isOutgoing() ? -$quantity : $quantity,
            'balance_after' => fake()->numberBetween(0, 200),
            'reference' => fake()->optional()->bothify('REF-####'),
            'notes' => fake()->optional()->sentence(),
            'occurred_at' => fake()->dateTimeBetween('-6 months', 'now'),
        ];
    }

    public function ofType(StockMovementType $type, ?int $quantity = null): static
    {
        return $this->state(function (array $attributes) use ($type, $quantity): array {
            $size = abs($quantity ?? $attributes['quantity']);

            return [
                'type' => $type,
                'quantity' => $type->isOutgoing() ? -$size : $size,
            ];
        });
    }

    public function incoming(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => StockMovementType::ManualIncrease,
            'quantity' => abs($attributes['quantity']),
        ]);
    }

    public function outgoing(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => StockMovementType::ManualDecrease,
            'quantity' => -abs($attributes['quantity']),
        ]);
    }
}
