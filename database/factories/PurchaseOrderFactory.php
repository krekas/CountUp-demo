<?php

namespace Database\Factories;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<PurchaseOrder>
 */
class PurchaseOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $orderDate = Carbon::parse(fake()->dateTimeBetween('-3 months', 'now'));

        return [
            'supplier_id' => Supplier::factory(),
            'created_by' => User::factory(),
            'po_number' => 'PO-'.$orderDate->year.'-'.fake()->unique()->numerify('####'),
            'status' => PurchaseOrderStatus::Draft,
            'order_date' => $orderDate,
            'expected_delivery_date' => $orderDate->copy()->addDays(fake()->numberBetween(3, 21)),
            'sent_at' => null,
            'received_at' => null,
            'supplier_reference' => fake()->optional()->bothify('REF-####'),
            'internal_notes' => fake()->optional(0.3)->sentence(),
            'supplier_notes' => fake()->optional(0.2)->sentence(),
            'subtotal' => 0,
            'tax' => 0,
            'total' => 0,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PurchaseOrderStatus::Draft,
            'sent_at' => null,
            'received_at' => null,
        ]);
    }

    public function sent(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PurchaseOrderStatus::Sent,
            'sent_at' => Carbon::parse($attributes['order_date'])->addHours(fake()->numberBetween(1, 48)),
            'received_at' => null,
        ]);
    }

    public function partiallyReceived(): static
    {
        return $this->sent()->state(fn (array $attributes): array => [
            'status' => PurchaseOrderStatus::PartiallyReceived,
        ]);
    }

    public function received(): static
    {
        return $this->sent()->state(fn (array $attributes): array => [
            'status' => PurchaseOrderStatus::Received,
            'received_at' => Carbon::parse($attributes['order_date'])->addDays(fake()->numberBetween(2, 20)),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PurchaseOrderStatus::Cancelled,
            'received_at' => null,
        ]);
    }

    /**
     * A sent order whose expected delivery date has already passed.
     */
    public function overdue(): static
    {
        return $this->sent()->state(fn (array $attributes): array => [
            'expected_delivery_date' => Carbon::now()->subDays(fake()->numberBetween(2, 30)),
        ]);
    }
}
