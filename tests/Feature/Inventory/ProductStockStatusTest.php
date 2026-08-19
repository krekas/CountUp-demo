<?php

use App\Enums\ProductStockStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;

it('is healthy above the minimum level', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 11,
        'minimum_stock_level' => 10,
    ]);

    expect(statusOf($product))->toBe(ProductStockStatus::Healthy);
});

it('is low stock at the minimum level', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 10,
        'minimum_stock_level' => 10,
    ]);

    expect(statusOf($product))->toBe(ProductStockStatus::LowStock);
});

it('is low stock below the minimum level', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 3,
        'minimum_stock_level' => 10,
    ]);

    expect(statusOf($product))->toBe(ProductStockStatus::LowStock);
});

it('is out of stock at zero', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 0,
        'minimum_stock_level' => 10,
    ]);

    expect(statusOf($product))->toBe(ProductStockStatus::OutOfStock);
});

it('reports a discontinued product as discontinued, whatever is on the shelf', function () {
    $product = Product::factory()->discontinued()->create([
        'quantity_on_hand' => 0,
        'minimum_stock_level' => 10,
    ]);

    expect(statusOf($product))->toBe(ProductStockStatus::Discontinued);
});

it('becomes reorder pending once enough stock is on its way', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 10,
    ]);

    expect(statusOf($product))->toBe(ProductStockStatus::LowStock);

    placeOnOrder($product, quantityOrdered: 20);

    expect(statusOf($product))->toBe(ProductStockStatus::ReorderPending);
});

it('stays low stock when the incoming quantity does not clear the minimum', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 10,
    ]);

    // 2 on hand + 5 incoming = 7, still at or below the minimum of 10.
    placeOnOrder($product, quantityOrdered: 5);

    expect(statusOf($product))->toBe(ProductStockStatus::LowStock)
        ->and(Product::query()->withIncomingStock()->find($product->id)->incomingQuantity())->toBe(5);
});

it('does not count a cancelled order as incoming stock', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 10,
    ]);

    placeOnOrder($product, quantityOrdered: 50, status: PurchaseOrderStatus::Cancelled);

    expect(statusOf($product))->toBe(ProductStockStatus::LowStock);
});

it('does not count a draft order as incoming stock', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 10,
    ]);

    placeOnOrder($product, quantityOrdered: 50, status: PurchaseOrderStatus::Draft);

    expect(statusOf($product))->toBe(ProductStockStatus::LowStock);
});

it('does not count a fully received order as incoming stock', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 10,
    ]);

    placeOnOrder($product, quantityOrdered: 50, status: PurchaseOrderStatus::Received, quantityReceived: 50);

    expect(statusOf($product))->toBe(ProductStockStatus::LowStock);
});

it('counts only the undelivered remainder of a partially received order', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 10,
    ]);

    // 30 ordered, 26 already delivered: only the outstanding 4 are still coming.
    placeOnOrder(
        $product,
        quantityOrdered: 30,
        status: PurchaseOrderStatus::PartiallyReceived,
        quantityReceived: 26,
    );

    $loaded = Product::query()->withIncomingStock()->find($product->id);

    expect($loaded->incomingQuantity())->toBe(4)
        // 2 on hand + 4 incoming = 6, which still does not clear the minimum of 10.
        ->and(statusOf($product))->toBe(ProductStockStatus::LowStock);
});

it('sums the outstanding quantity across several open orders', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 1,
        'minimum_stock_level' => 20,
    ]);

    placeOnOrder($product, quantityOrdered: 10);
    placeOnOrder($product, quantityOrdered: 15, status: PurchaseOrderStatus::PartiallyReceived, quantityReceived: 5);
    placeOnOrder($product, quantityOrdered: 99, status: PurchaseOrderStatus::Cancelled);

    $loaded = Product::query()->withIncomingStock()->find($product->id);

    expect($loaded->incomingQuantity())->toBe(20);
});

it('reads the incoming quantity without the scope, for a single product', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 1,
        'minimum_stock_level' => 20,
    ]);

    placeOnOrder($product, quantityOrdered: 12, status: PurchaseOrderStatus::PartiallyReceived, quantityReceived: 2);

    expect($product->fresh()->incomingQuantity())->toBe(10);
});

it('finds the earliest expected delivery date for the products it is waiting on', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 1,
        'minimum_stock_level' => 20,
    ]);

    $soon = PurchaseOrder::factory()->sent()->create(['expected_delivery_date' => now()->addDays(3)]);
    $later = PurchaseOrder::factory()->sent()->create(['expected_delivery_date' => now()->addDays(20)]);

    PurchaseOrderItem::factory()->for($later)->for($product)->create(['quantity_ordered' => 5, 'quantity_received' => 0]);
    PurchaseOrderItem::factory()->for($soon)->for($product)->create(['quantity_ordered' => 5, 'quantity_received' => 0]);

    $loaded = Product::query()->withIncomingStock()->find($product->id);

    expect($loaded->expectedReplenishmentDate()->toDateString())
        ->toBe(now()->addDays(3)->toDateString());
});

it('has no expected replenishment date when nothing is on order', function () {
    $product = Product::factory()->create();

    expect($product->expectedReplenishmentDate())->toBeNull();
});
