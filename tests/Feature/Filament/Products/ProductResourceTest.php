<?php

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(function () {
    $this->actingAs(User::factory()->inventoryManager()->create());
});

it('loads the product list', function () {
    $products = Product::factory()->count(3)->create();

    Livewire::test(ListProducts::class)
        ->assertOk()
        ->assertCanSeeTableRecords($products);
});

it('loads the product view page', function () {
    $product = Product::factory()->create();

    Livewire::test(ViewProduct::class, ['record' => $product->id])
        ->assertOk();
});

it('creates a product with valid data', function () {
    $category = Category::factory()->create();
    $supplier = Supplier::factory()->create();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => 'Aquaflo XP 1.5HP Pump',
            'sku' => 'PUM-9001',
            'barcode' => '9312345678999',
            'brand' => 'Aquaflo',
            'category_id' => $category->id,
            'preferred_supplier_id' => $supplier->id,
            'purchase_price' => 449.00,
            'selling_price' => 749.00,
            'unit' => 'item',
            'minimum_stock_level' => 4,
            'default_reorder_quantity' => 6,
        ])
        ->call('create')
        ->assertNotified()
        ->assertHasNoFormErrors();

    assertDatabaseHas(Product::class, [
        'sku' => 'PUM-9001',
        'name' => 'Aquaflo XP 1.5HP Pump',
        'category_id' => $category->id,
        'preferred_supplier_id' => $supplier->id,
        'quantity_on_hand' => 0,
    ]);
});

it('validates required product fields', function (array $data, array $errors) {
    $category = Category::factory()->create();

    $valid = [
        'name' => 'Test Pump',
        'sku' => 'PUM-1234',
        'category_id' => $category->id,
        'purchase_price' => 100,
        'unit' => 'item',
        'minimum_stock_level' => 1,
        'default_reorder_quantity' => 1,
    ];

    Livewire::test(CreateProduct::class)
        ->fillForm([...$valid, ...$data])
        ->call('create')
        ->assertHasFormErrors($errors)
        ->assertNotNotified();
})->with([
    'name is required' => [['name' => null], ['name' => 'required']],
    'sku is required' => [['sku' => null], ['sku' => 'required']],
    'category is required' => [['category_id' => null], ['category_id' => 'required']],
    'purchase price is required' => [['purchase_price' => null], ['purchase_price' => 'required']],
    'purchase price must be numeric' => [['purchase_price' => 'free'], ['purchase_price' => 'numeric']],
    'minimum level cannot be negative' => [['minimum_stock_level' => -1], ['minimum_stock_level' => 'min']],
]);

it('rejects a duplicate sku', function () {
    Product::factory()->create(['sku' => 'PUM-0001']);
    $category = Category::factory()->create();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => 'Another Pump',
            'sku' => 'PUM-0001',
            'category_id' => $category->id,
            'purchase_price' => 100,
            'unit' => 'item',
            'minimum_stock_level' => 1,
            'default_reorder_quantity' => 1,
        ])
        ->call('create')
        ->assertHasFormErrors(['sku' => 'unique']);
});

it('rejects a duplicate barcode', function () {
    Product::factory()->create(['barcode' => '9312345678901']);
    $category = Category::factory()->create();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => 'Another Pump',
            'sku' => 'PUM-0002',
            'barcode' => '9312345678901',
            'category_id' => $category->id,
            'purchase_price' => 100,
            'unit' => 'item',
            'minimum_stock_level' => 1,
            'default_reorder_quantity' => 1,
        ])
        ->call('create')
        ->assertHasFormErrors(['barcode' => 'unique']);
});

it('cannot change the quantity on hand through the product form', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 25]);

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->assertFormFieldDoesNotExist('quantity_on_hand')
        ->fillForm(['name' => 'Renamed Product'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->fresh()->quantity_on_hand)->toBe(25)
        ->and($product->fresh()->name)->toBe('Renamed Product');
});

it('marks a product inactive', function () {
    $product = Product::factory()->create(['is_active' => true]);

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->fillForm(['is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->fresh()->is_active)->toBeFalse();
});

it('discontinues a product', function () {
    $product = Product::factory()->create();

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->fillForm(['discontinued_at' => now()->toDateTimeString(), 'is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->fresh()->isDiscontinued())->toBeTrue();
});

it('stores an uploaded product image', function () {
    Storage::fake('public');
    $category = Category::factory()->create();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => 'Pump With Photo',
            'sku' => 'PUM-7777',
            'category_id' => $category->id,
            'purchase_price' => 120,
            'unit' => 'item',
            'minimum_stock_level' => 1,
            'default_reorder_quantity' => 1,
            'image_path' => [UploadedFile::fake()->image('pump.jpg')],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::query()->where('sku', 'PUM-7777')->sole();

    expect($product->image_path)->toStartWith('products/');
    Storage::disk('public')->assertExists($product->image_path);
});

it('searches the product table by sku and barcode', function () {
    $target = Product::factory()->create(['sku' => 'FIL-4242', 'barcode' => '9399999999999']);
    $other = Product::factory()->create(['sku' => 'PUM-1111', 'barcode' => '9311111111111']);

    Livewire::test(ListProducts::class)
        ->searchTable('FIL-4242')
        ->assertCanSeeTableRecords([$target])
        ->assertCanNotSeeTableRecords([$other])
        ->searchTable('9399999999999')
        ->assertCanSeeTableRecords([$target])
        ->assertCanNotSeeTableRecords([$other]);
});

it('filters the product table by category', function () {
    $pumps = Category::factory()->create(['name' => 'Pumps']);
    $filters = Category::factory()->create(['name' => 'Filters']);

    $pump = Product::factory()->for($pumps)->create();
    $filter = Product::factory()->for($filters)->create();

    Livewire::test(ListProducts::class)
        ->filterTable('category', [$pumps->id])
        ->assertCanSeeTableRecords([$pump])
        ->assertCanNotSeeTableRecords([$filter]);
});

it('filters the product table by supplier', function () {
    $supplier = Supplier::factory()->create();

    $supplied = Product::factory()->for($supplier, 'preferredSupplier')->create();
    $other = Product::factory()->create();

    Livewire::test(ListProducts::class)
        ->filterTable('preferred_supplier_id', [$supplier->id])
        ->assertCanSeeTableRecords([$supplied])
        ->assertCanNotSeeTableRecords([$other]);
});

it('filters the product table by stock condition', function () {
    $healthy = Product::factory()->create(['quantity_on_hand' => 50, 'minimum_stock_level' => 5]);
    $low = Product::factory()->create(['quantity_on_hand' => 3, 'minimum_stock_level' => 5]);
    $out = Product::factory()->create(['quantity_on_hand' => 0, 'minimum_stock_level' => 5]);

    Livewire::test(ListProducts::class)
        ->filterTable('stock_condition', 'low_stock')
        ->assertCanSeeTableRecords([$low])
        ->assertCanNotSeeTableRecords([$healthy, $out])
        ->filterTable('stock_condition', 'out_of_stock')
        ->assertCanSeeTableRecords([$out])
        ->assertCanNotSeeTableRecords([$healthy, $low])
        ->filterTable('stock_condition', 'healthy')
        ->assertCanSeeTableRecords([$healthy])
        ->assertCanNotSeeTableRecords([$low, $out]);
});

it('filters the product table by discontinued state', function () {
    $stocked = Product::factory()->create();
    $retired = Product::factory()->discontinued()->create();

    Livewire::test(ListProducts::class)
        ->filterTable('discontinued', true)
        ->assertCanSeeTableRecords([$retired])
        ->assertCanNotSeeTableRecords([$stocked]);
});
