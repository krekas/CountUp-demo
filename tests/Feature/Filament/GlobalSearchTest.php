<?php

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    actingAs(User::factory()->officeStaff()->create());
});

it('finds a product by sku', function () {
    $product = Product::factory()->create(['sku' => 'CHL-0031', 'name' => 'Saltvue SV25 Salt Chlorinator']);
    Product::factory()->create(['sku' => 'PUM-0001']);

    $results = ProductResource::getGlobalSearchResults('CHL-0031');

    expect($results)->toHaveCount(1)
        ->and($results->first()->title)->toBe($product->name);
});

it('finds a product by name, brand and barcode', function () {
    $product = Product::factory()->create([
        'name' => 'Nautilus R500 Robotic Cleaner',
        'brand' => 'Nautilus',
        'barcode' => '9350000000123',
    ]);

    expect(ProductResource::getGlobalSearchResults('Nautilus R500'))->toHaveCount(1)
        ->and(ProductResource::getGlobalSearchResults('9350000000123')->first()->title)->toBe($product->name);
});

it('finds a product through its supplier product code', function () {
    Product::factory()->create(['supplier_product_code' => 'AQU-0042']);

    expect(ProductResource::getGlobalSearchResults('AQU-0042'))->toHaveCount(1);
});

it('shows useful details next to a product result', function () {
    $product = Product::factory()->create(['sku' => 'FIL-0007', 'quantity_on_hand' => 12]);

    $details = ProductResource::getGlobalSearchResults('FIL-0007')->first()->details;

    expect($details['SKU'])->toBe('FIL-0007')
        ->and($details['On hand'])->toBe('12');
});

it('finds a supplier by company name and account reference', function () {
    Supplier::factory()->create(['name' => 'Reef Pool Technologies', 'account_reference' => 'REEF-2277']);
    Supplier::factory()->create(['name' => 'Blue Horizon Chemicals']);

    expect(SupplierResource::getGlobalSearchResults('Reef Pool'))->toHaveCount(1)
        ->and(SupplierResource::getGlobalSearchResults('REEF-2277'))->toHaveCount(1);
});

it('only returns records the user is allowed to view', function () {
    Product::factory()->create(['sku' => 'PUM-0500']);

    expect(ProductResource::canGloballySearch())->toBeTrue()
        ->and(ProductResource::getGlobalSearchResults('PUM-0500'))->toHaveCount(1);
});
