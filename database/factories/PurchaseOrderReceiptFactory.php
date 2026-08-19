<?php

namespace Database\Factories;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderReceipt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PurchaseOrderReceipt>
 */
class PurchaseOrderReceiptFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'received_by' => User::factory(),
            'idempotency_key' => (string) Str::uuid(),
            'reference' => fake()->optional()->bothify('DOC-#####'),
            'notes' => fake()->optional(0.3)->sentence(),
            'received_at' => fake()->dateTimeBetween('-2 months', 'now'),
        ];
    }
}
