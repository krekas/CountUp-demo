<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ProductSeeder extends Seeder
{
    /**
     * The demonstration catalogue, grouped by category slug.
     *
     * Each entry is [name, brand, purchase price].
     *
     * @var array<string, array<int, array{0: string, 1: string, 2: float}>>
     */
    private const CATALOGUE = [
        'pumps' => [
            ['Aquaflo XP 1.0HP Single Speed Pump', 'Aquaflo', 389.00],
            ['Aquaflo XP 1.5HP Single Speed Pump', 'Aquaflo', 449.00],
            ['Aquaflo EcoVar Variable Speed Pump', 'Aquaflo', 1129.00],
            ['Hydroline VS3 Variable Speed Pump', 'Hydroline', 1349.00],
            ['Hydroline Booster Pump 0.75HP', 'Hydroline', 329.00],
            ['Vantage Circulation Pump 0.5HP', 'Vantage', 259.00],
            ['Vantage Commercial Pump 3.0HP', 'Vantage', 1895.00],
            ['Reeflex Spa Jet Pump 2.0HP', 'Reeflex', 615.00],
            ['Aquaflo Pump Lid and O-Ring Assembly', 'Aquaflo', 46.50],
        ],
        'filters' => [
            ['ClearBlue MF600 Media Filter', 'ClearBlue', 545.00],
            ['ClearBlue MF750 Media Filter', 'ClearBlue', 689.00],
            ['ClearBlue Cartridge Filter C100', 'ClearBlue', 389.00],
            ['Hydroline Sand Filter 25in', 'Hydroline', 612.00],
            ['Hydroline DE Filter 60sqft', 'Hydroline', 1049.00],
            ['Vantage Multiport Valve 50mm', 'Vantage', 189.00],
            ['Reeflex Glass Filter Media 20kg', 'Reeflex', 68.00],
            ['ClearBlue Replacement Cartridge Element', 'ClearBlue', 94.00],
            ['Vantage Filter Pressure Gauge', 'Vantage', 24.50],
        ],
        'heaters' => [
            ['Thermaline HP12 Heat Pump 12kW', 'Thermaline', 2450.00],
            ['Thermaline HP18 Heat Pump 18kW', 'Thermaline', 3190.00],
            ['Thermaline HP26 Inverter Heat Pump', 'Thermaline', 4290.00],
            ['SunArc Gas Heater 250MJ', 'SunArc', 2790.00],
            ['SunArc Gas Heater 400MJ', 'SunArc', 3450.00],
            ['SunArc Solar Collector Panel 3m', 'SunArc', 189.00],
            ['SunArc Solar Controller Unit', 'SunArc', 425.00],
            ['Thermaline Heat Pump Cover', 'Thermaline', 119.00],
        ],
        'chlorinators' => [
            ['Saltvue SV25 Salt Chlorinator', 'Saltvue', 899.00],
            ['Saltvue SV35 Salt Chlorinator', 'Saltvue', 1129.00],
            ['Saltvue Replacement Cell SV25', 'Saltvue', 415.00],
            ['Saltvue Replacement Cell SV35', 'Saltvue', 489.00],
            ['ClearBlue Inline Chlorinator', 'ClearBlue', 279.00],
            ['Saltvue Control Board Module', 'Saltvue', 232.00],
            ['Vantage pH Dosing Pump', 'Vantage', 549.00],
            ['Vantage ORP Probe Kit', 'Vantage', 178.00],
        ],
        'robotic-cleaners' => [
            ['Nautilus R300 Robotic Cleaner', 'Nautilus', 1195.00],
            ['Nautilus R500 Robotic Cleaner', 'Nautilus', 1690.00],
            ['Nautilus R700 Pro Robotic Cleaner', 'Nautilus', 2290.00],
            ['Nautilus Brush Set R Series', 'Nautilus', 78.00],
            ['Nautilus Filter Basket Fine', 'Nautilus', 54.00],
            ['Reeflex Suction Cleaner Classic', 'Reeflex', 289.00],
            ['Reeflex Cleaner Hose 10m', 'Reeflex', 64.00],
            ['Nautilus Caddy Trolley', 'Nautilus', 145.00],
        ],
        'chemicals' => [
            ['Liquid Chlorine 15L Drum', 'Blue Horizon', 32.00],
            ['Granular Chlorine 10kg', 'Blue Horizon', 68.00],
            ['Hydrochloric Acid 15L', 'Blue Horizon', 28.00],
            ['pH Buffer 10kg', 'Blue Horizon', 44.00],
            ['Stabiliser 4kg', 'Blue Horizon', 39.00],
            ['Algaecide Concentrate 5L', 'Blue Horizon', 47.00],
            ['Clarifier 2L', 'Blue Horizon', 22.50],
            ['Pool Salt 20kg Bag', 'Blue Horizon', 14.00],
            ['Phosphate Remover 1L', 'Blue Horizon', 34.00],
            ['Test Kit Reagent Set', 'Blue Horizon', 26.00],
        ],
        'spare-parts' => [
            ['Pump Impeller 1.5HP', 'Hydroline', 89.00],
            ['Pump Mechanical Seal Kit', 'Hydroline', 34.00],
            ['O-Ring Set Universal', 'Hydroline', 18.50],
            ['Barrel Union 50mm Pair', 'Vantage', 27.00],
            ['Skimmer Box Lid Round', 'Vantage', 39.00],
            ['Skimmer Basket Standard', 'Vantage', 21.00],
            ['Return Eyeball Fitting', 'Vantage', 12.50],
            ['Filter Laterals Set of 8', 'ClearBlue', 62.00],
            ['Multiport Valve Spider Gasket', 'ClearBlue', 29.00],
            ['Pump Basket 1.5HP', 'Aquaflo', 42.00],
            ['Chlorinator Cell Union Nut', 'Saltvue', 16.00],
            ['Heat Pump Fan Motor', 'Thermaline', 268.00],
        ],
        'pool-covers-and-enclosures' => [
            ['Solar Blanket 500 Micron 8x4m', 'SunArc', 289.00],
            ['Solar Blanket 500 Micron 10x5m', 'SunArc', 419.00],
            ['Solar Roller Standard 5.5m', 'SunArc', 349.00],
            ['Solar Roller Heavy Duty 7m', 'SunArc', 545.00],
            ['Safety Cover Mesh 8x4m', 'Vantage', 1290.00],
            ['Winter Debris Cover 8x4m', 'Vantage', 379.00],
            ['Cover Anchor Kit', 'Vantage', 58.00],
            ['Roller Wheel Replacement Set', 'SunArc', 46.00],
        ],
    ];

    /**
     * Which supplier normally sources each category.
     *
     * @var array<string, string>
     */
    private const CATEGORY_SUPPLIERS = [
        'pumps' => 'Aquatech Distribution Pty Ltd',
        'filters' => 'Westcoast Filtration Group',
        'heaters' => 'Sunline Solar Heating',
        'chlorinators' => 'Reef Pool Technologies',
        'robotic-cleaners' => 'Coral Bay Equipment Imports',
        'chemicals' => 'Blue Horizon Chemicals',
        'spare-parts' => 'Hydroflow Spare Parts',
        'pool-covers-and-enclosures' => 'Southern Cross Pool Supplies',
    ];

    public function run(): void
    {
        $categories = Category::query()->get()->keyBy('slug');
        $suppliers = Supplier::query()->get()->keyBy('name');
        $alternativeSuppliers = $suppliers
            ->filter(fn (Supplier $supplier): bool => $supplier->is_active)
            ->values();

        $index = 0;

        foreach (self::CATALOGUE as $categorySlug => $products) {
            $category = $categories->get($categorySlug);
            $defaultSupplier = $suppliers->get(self::CATEGORY_SUPPLIERS[$categorySlug]);

            foreach ($products as [$name, $brand, $purchasePrice]) {
                $index++;

                Product::query()->updateOrCreate(
                    ['sku' => $this->sku($categorySlug, $index)],
                    [
                        'category_id' => $category->id,
                        ...$this->supplierAttributes($index, $defaultSupplier, $alternativeSuppliers),
                        'name' => $name,
                        'barcode' => $this->barcode($index),
                        'brand' => $brand,
                        'description' => null,
                        'unit' => $this->unitFor($categorySlug),
                        'storage_location' => $this->storageLocation($index),
                        'purchase_price' => $purchasePrice,
                        'selling_price' => round($purchasePrice * 1.65, 2),
                        ...$this->stockAttributes($index, $purchasePrice),
                    ],
                );
            }
        }
    }

    /**
     * @param  Collection<int, Supplier>  $alternativeSuppliers
     * @return array<string, mixed>
     */
    private function supplierAttributes(int $index, Supplier $defaultSupplier, Collection $alternativeSuppliers): array
    {
        // A handful of products deliberately have no preferred supplier, so that the
        // reorder workflow has something realistic to complain about.
        if ($index % 17 === 0) {
            return [
                'preferred_supplier_id' => null,
                'supplier_product_code' => null,
            ];
        }

        $supplier = $index % 11 === 0
            ? $alternativeSuppliers->get($index % $alternativeSuppliers->count())
            : $defaultSupplier;

        return [
            'preferred_supplier_id' => $supplier->id,
            'supplier_product_code' => Str::upper(Str::substr($supplier->account_reference, 0, 3)).'-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
        ];
    }

    /**
     * Spread the catalogue across the stock conditions the dashboard needs to show.
     *
     * @return array<string, mixed>
     */
    private function stockAttributes(int $index, float $purchasePrice): array
    {
        $minimumStockLevel = match (true) {
            $purchasePrice >= 1000 => 2,
            $purchasePrice >= 300 => 4,
            $purchasePrice >= 50 => 8,
            default => 20,
        };

        $defaultReorderQuantity = match (true) {
            $purchasePrice >= 1000 => 2,
            $purchasePrice >= 300 => 5,
            $purchasePrice >= 50 => 10,
            default => 40,
        };

        $condition = match (true) {
            in_array($index, [7, 29, 61], strict: true) => 'out_of_stock',
            in_array($index, [3, 12, 18, 23, 34, 41, 47, 55, 63, 70], strict: true) => 'low_stock',
            in_array($index, [15, 52], strict: true) => 'discontinued',
            in_array($index, [26], strict: true) => 'inactive',
            default => 'healthy',
        };

        return match ($condition) {
            'out_of_stock' => [
                'quantity_on_hand' => 0,
                'minimum_stock_level' => $minimumStockLevel,
                'default_reorder_quantity' => $defaultReorderQuantity,
                'is_active' => true,
                'discontinued_at' => null,
            ],
            'low_stock' => [
                'quantity_on_hand' => max(1, (int) floor($minimumStockLevel * 0.6)),
                'minimum_stock_level' => $minimumStockLevel,
                'default_reorder_quantity' => $defaultReorderQuantity,
                'is_active' => true,
                'discontinued_at' => null,
            ],
            'discontinued' => [
                'quantity_on_hand' => Arr::random([0, 1, 3]),
                'minimum_stock_level' => $minimumStockLevel,
                'default_reorder_quantity' => $defaultReorderQuantity,
                'is_active' => false,
                'discontinued_at' => now()->subMonths(Arr::random([2, 5, 9])),
            ],
            'inactive' => [
                'quantity_on_hand' => $minimumStockLevel + 6,
                'minimum_stock_level' => $minimumStockLevel,
                'default_reorder_quantity' => $defaultReorderQuantity,
                'is_active' => false,
                'discontinued_at' => null,
            ],
            default => [
                'quantity_on_hand' => $minimumStockLevel * Arr::random([3, 4, 5, 6]) + Arr::random([1, 2, 4, 7]),
                'minimum_stock_level' => $minimumStockLevel,
                'default_reorder_quantity' => $defaultReorderQuantity,
                'is_active' => true,
                'discontinued_at' => null,
            ],
        };
    }

    private function sku(string $categorySlug, int $index): string
    {
        $prefix = Str::upper(Str::substr(Str::replace('-', '', $categorySlug), 0, 3));

        return $prefix.'-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT);
    }

    private function barcode(int $index): string
    {
        return '93'.str_pad((string) (100000000 + ($index * 7919)), 11, '0', STR_PAD_LEFT);
    }

    private function unitFor(string $categorySlug): string
    {
        return $categorySlug === 'chemicals' ? 'unit' : 'item';
    }

    private function storageLocation(int $index): string
    {
        $aisles = ['A', 'B', 'C', 'D', 'E'];

        return $aisles[$index % count($aisles)]
            .'-'.str_pad((string) (($index % 12) + 1), 2, '0', STR_PAD_LEFT)
            .'-'.(($index % 4) + 1);
    }
}
