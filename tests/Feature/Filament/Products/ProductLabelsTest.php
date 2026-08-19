<?php

use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('prints a label sheet with the barcode and the things a person needs', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create([
        'name' => 'Chlorine Tablets 20kg',
        'sku' => 'CHL-TAB-20',
        'barcode' => '9312345678907',
        'storage_location' => 'C-04-2',
        'minimum_stock_level' => 25,
    ]);

    get(route('products.labels', ['products' => $product->id]))
        ->assertOk()
        ->assertSee('Chlorine Tablets 20kg')
        ->assertSee('CHL-TAB-20')
        ->assertSee('9312345678907')
        ->assertSee('C-04-2')
        // The barcode itself, drawn rather than described.
        ->assertSee('<svg', escape: false)
        ->assertSee('Barcode 9312345678907');
});

it('falls back to the SKU for a product with no barcode', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create([
        'sku' => 'SPA-FIL-01',
        'barcode' => null,
    ]);

    get(route('products.labels', ['products' => $product->id]))
        ->assertOk()
        ->assertSee('SPA-FIL-01')
        ->assertSee('No barcode — look it up by SKU', escape: false)
        ->assertDontSee('<svg', escape: false);
});

it('prints a sheet of labels for everything that was selected', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $products = Product::factory()->count(3)->create();
    $unselected = Product::factory()->create(['name' => 'Not On The Sheet']);

    get(route('products.labels', ['products' => $products->pluck('id')->join(',')]))
        ->assertOk()
        ->assertSee($products[0]->sku)
        ->assertSee($products[1]->sku)
        ->assertSee($products[2]->sku)
        ->assertDontSee('Not On The Sheet');
});

it('offers printing labels from the product list', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create();

    Livewire::test(ListProducts::class)
        ->selectTableRecords([$product->id])
        ->assertActionVisible(TestAction::make('printLabels')->table()->bulk());
});

it('keeps a guest away from the labels', function () {
    $product = Product::factory()->create();

    get(route('products.labels', ['products' => $product->id]))->assertRedirect();
});

it('will not let two products claim the same barcode', function () {
    Product::factory()->create(['barcode' => '9312345678907']);

    // The scanner has to resolve to exactly one product, and the database is what guarantees
    // it, whatever any form does or does not check.
    expect(fn () => Product::factory()->create(['barcode' => '9312345678907']))
        ->toThrow(UniqueConstraintViolationException::class);
});
