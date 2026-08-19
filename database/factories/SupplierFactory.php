<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'contact_name' => fake()->name(),
            'email' => fake()->unique()->companyEmail(),
            'phone' => '0'.fake()->numberBetween(2, 8).' '.fake()->numerify('#### ####'),
            'address_line_1' => fake()->buildingNumber().' '.fake()->streetName().' Street',
            'address_line_2' => fake()->optional(0.2)->secondaryAddress(),
            'suburb' => fake()->city(),
            'state' => fake()->randomElement(['NSW', 'VIC', 'QLD', 'SA', 'WA', 'TAS', 'NT', 'ACT']),
            'postcode' => fake()->numerify('####'),
            'country' => 'Australia',
            'account_reference' => Str::upper(Str::substr(Str::slug($name), 0, 6)).'-'.fake()->unique()->numerify('###'),
            'default_lead_time_days' => fake()->numberBetween(2, 21),
            'notes' => fake()->optional(0.3)->sentence(),
            'is_active' => true,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    public function shortLeadTime(): static
    {
        return $this->state(fn (array $attributes): array => [
            'default_lead_time_days' => fake()->numberBetween(1, 3),
        ]);
    }

    public function longLeadTime(): static
    {
        return $this->state(fn (array $attributes): array => [
            'default_lead_time_days' => fake()->numberBetween(30, 60),
        ]);
    }
}
