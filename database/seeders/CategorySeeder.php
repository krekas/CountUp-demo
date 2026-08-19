<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    /**
     * @var array<int, array{name: string, description: string}>
     */
    private const CATEGORIES = [
        ['name' => 'Pumps', 'description' => 'Single and variable speed pool pumps.'],
        ['name' => 'Filters', 'description' => 'Media, cartridge and DE filtration systems.'],
        ['name' => 'Heaters', 'description' => 'Heat pumps, gas heaters and solar heating.'],
        ['name' => 'Chlorinators', 'description' => 'Salt water chlorinators, cells and control units.'],
        ['name' => 'Robotic Cleaners', 'description' => 'Robotic and suction pool cleaners.'],
        ['name' => 'Chemicals', 'description' => 'Sanitisers, balancers and algaecides.'],
        ['name' => 'Spare Parts', 'description' => 'O-rings, impellers, unions and replacement components.'],
        ['name' => 'Pool Covers and Enclosures', 'description' => 'Solar covers, rollers and safety covers.'],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $category) {
            Category::query()->updateOrCreate(
                ['slug' => Str::slug($category['name'])],
                [
                    'name' => $category['name'],
                    'description' => $category['description'],
                    'is_active' => true,
                ],
            );
        }
    }
}
