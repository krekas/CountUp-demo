<?php

use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

it('creates every table the inventory system needs', function (string $table) {
    expect(Schema::hasTable($table))->toBeTrue();
})->with([
    'users',
    'categories',
    'suppliers',
    'products',
    'purchase_orders',
    'purchase_order_items',
    'stock_movements',
]);

it('rejects a duplicate product sku', function () {
    Product::factory()->create(['sku' => 'PUM-0001']);

    expect(fn () => Product::factory()->create(['sku' => 'PUM-0001']))
        ->toThrow(QueryException::class);
});

it('rejects a duplicate product barcode', function () {
    Product::factory()->create(['barcode' => '9312345678901']);

    expect(fn () => Product::factory()->create(['barcode' => '9312345678901']))
        ->toThrow(QueryException::class);
});

it('allows many products without a barcode', function () {
    Product::factory()->count(3)->create(['barcode' => null]);

    expect(Product::query()->whereNull('barcode')->count())->toBe(3);
});

it('rejects a product pointing at a category that does not exist', function () {
    expect(fn () => Product::factory()->create(['category_id' => 9999]))
        ->toThrow(QueryException::class);
});

it('rejects a purchase order pointing at a supplier that does not exist', function () {
    expect(fn () => PurchaseOrder::factory()->create(['supplier_id' => 9999]))
        ->toThrow(QueryException::class);
});

it('refuses to delete a supplier that still has purchase orders', function () {
    $supplier = Supplier::factory()->create();
    PurchaseOrder::factory()->for($supplier)->create();

    expect(fn () => $supplier->delete())->toThrow(QueryException::class);

    expect(Supplier::query()->whereKey($supplier->id)->exists())->toBeTrue();
});

it('refuses to delete a category that still has products', function () {
    $category = Category::factory()->create();
    Product::factory()->for($category)->create();

    expect(fn () => $category->delete())->toThrow(QueryException::class);
});

it('detaches the preferred supplier when a supplier without orders is deleted', function () {
    $supplier = Supplier::factory()->create();
    $product = Product::factory()->for($supplier, 'preferredSupplier')->create();

    $supplier->delete();

    expect($product->fresh()->preferred_supplier_id)->toBeNull();
});

it('stores positive and negative stock movement quantities', function () {
    $product = Product::factory()->create();
    $user = User::factory()->create();

    $incoming = StockMovement::factory()->for($product)->for($user)->create([
        'type' => StockMovementType::PurchaseReceived,
        'quantity' => 25,
        'balance_after' => 25,
    ]);

    $outgoing = StockMovement::factory()->for($product)->for($user)->create([
        'type' => StockMovementType::Sale,
        'quantity' => -10,
        'balance_after' => 15,
    ]);

    expect($incoming->fresh()->quantity)->toBe(25)
        ->and($outgoing->fresh()->quantity)->toBe(-10);
});

it('preserves decimal precision on money columns', function () {
    $product = Product::factory()->create([
        'purchase_price' => 1234.56,
        'selling_price' => 2039.99,
    ]);

    expect($product->fresh()->purchase_price)->toBe('1234.56')
        ->and($product->fresh()->selling_price)->toBe('2039.99');

    $purchaseOrder = PurchaseOrder::factory()->create([
        'subtotal' => 10450.75,
        'tax' => 1045.08,
        'total' => 11495.83,
    ]);

    expect($purchaseOrder->fresh()->total)->toBe('11495.83');
});
