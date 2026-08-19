<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;

it('returns the products in a category', function () {
    $category = Category::factory()->create();
    Product::factory()->count(3)->for($category)->create();
    Product::factory()->create();

    expect($category->products)->toHaveCount(3);
});

it('returns the products a supplier is preferred for', function () {
    $supplier = Supplier::factory()->create();
    Product::factory()->count(2)->for($supplier, 'preferredSupplier')->create();
    Product::factory()->create();

    expect($supplier->products)->toHaveCount(2);
});

it('returns the purchase orders raised with a supplier', function () {
    $supplier = Supplier::factory()->create();
    PurchaseOrder::factory()->count(2)->for($supplier)->create();
    PurchaseOrder::factory()->create();

    expect($supplier->purchaseOrders)->toHaveCount(2);
});

it('returns the stock movements of a product', function () {
    $product = Product::factory()->create();
    StockMovement::factory()->count(4)->for($product)->create();

    expect($product->stockMovements)->toHaveCount(4);
});

it('returns the items on a purchase order', function () {
    $purchaseOrder = PurchaseOrder::factory()->create();
    PurchaseOrderItem::factory()->count(3)->for($purchaseOrder)->create();

    expect($purchaseOrder->items)->toHaveCount(3);
});

it('returns the product of a purchase order item', function () {
    $product = Product::factory()->create();
    $item = PurchaseOrderItem::factory()->for($product)->create();

    expect($item->product->id)->toBe($product->id);
});

it('returns the product and user of a stock movement', function () {
    $product = Product::factory()->create();
    $user = User::factory()->create();
    $movement = StockMovement::factory()->for($product)->for($user)->create();

    expect($movement->product->id)->toBe($product->id)
        ->and($movement->user->id)->toBe($user->id);
});

it('optionally links a stock movement to a purchase order item', function () {
    $item = PurchaseOrderItem::factory()->create();

    $linked = StockMovement::factory()->for($item)->create();
    $unlinked = StockMovement::factory()->create();

    expect($linked->purchaseOrderItem->id)->toBe($item->id)
        ->and($item->stockMovements)->toHaveCount(1)
        ->and($unlinked->purchaseOrderItem)->toBeNull();
});

it('returns the creator of a purchase order', function () {
    $user = User::factory()->inventoryManager()->create();
    $purchaseOrder = PurchaseOrder::factory()->create(['created_by' => $user->id]);

    expect($purchaseOrder->creator->id)->toBe($user->id)
        ->and($user->purchaseOrders)->toHaveCount(1);
});
