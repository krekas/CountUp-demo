<?php

use App\Actions\Reporting\InventoryStatistics;
use App\Enums\PurchaseOrderStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;

function statistics(): InventoryStatistics
{
    return app(InventoryStatistics::class);
}

it('counts only the products that are still being sold', function () {
    Product::factory()->count(3)->create();
    Product::factory()->inactive()->create();
    Product::factory()->discontinued()->create();

    expect(statistics()->activeProducts())->toBe(3);
});

it('adds up the units on the shelves', function () {
    Product::factory()->create(['quantity_on_hand' => 10]);
    Product::factory()->create(['quantity_on_hand' => 25]);
    Product::factory()->discontinued()->create(['quantity_on_hand' => 1000]);

    expect(statistics()->totalQuantityOnHand())->toBe(35);
});

it('values the stock at what it cost', function () {
    Product::factory()->create(['quantity_on_hand' => 10, 'purchase_price' => 25.50]);
    Product::factory()->create(['quantity_on_hand' => 3, 'purchase_price' => 100.00]);
    // Discontinued stock is not part of the working inventory.
    Product::factory()->discontinued()->create(['quantity_on_hand' => 50, 'purchase_price' => 80.00]);

    expect(statistics()->inventoryValue())->toBe(555.00);
});

it('counts low stock the same way the low stock page does', function () {
    // Low: something on the shelf, below the minimum, nothing on order.
    Product::factory()->create(['quantity_on_hand' => 3, 'minimum_stock_level' => 10]);
    // Empty: nothing on the shelf at all.
    Product::factory()->create(['quantity_on_hand' => 0, 'minimum_stock_level' => 10]);
    // Healthy.
    Product::factory()->create(['quantity_on_hand' => 90, 'minimum_stock_level' => 10]);

    expect(statistics()->lowStockProducts())->toBe(1)
        ->and(statistics()->outOfStockProducts())->toBe(1);
});

it('stops counting a product as a problem once its replenishment is on order', function () {
    $low = Product::factory()->create(['quantity_on_hand' => 3, 'minimum_stock_level' => 10]);
    $empty = Product::factory()->create(['quantity_on_hand' => 0, 'minimum_stock_level' => 10]);

    expect(statistics()->lowStockProducts())->toBe(1)
        ->and(statistics()->outOfStockProducts())->toBe(1);

    placeOnOrder($low, quantityOrdered: 50);
    placeOnOrder($empty, quantityOrdered: 50);

    expect(statistics()->lowStockProducts())->toBe(0)
        ->and(statistics()->outOfStockProducts())->toBe(0);
});

it('ignores discontinued products when counting trouble', function () {
    Product::factory()->discontinued()->create(['quantity_on_hand' => 0, 'minimum_stock_level' => 10]);

    expect(statistics()->lowStockProducts())->toBe(0)
        ->and(statistics()->outOfStockProducts())->toBe(0);
});

it('counts the orders that are still in play', function () {
    PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::Draft]);
    PurchaseOrder::factory()->sent()->create();
    PurchaseOrder::factory()->partiallyReceived()->create();
    PurchaseOrder::factory()->received()->create();
    PurchaseOrder::factory()->cancelled()->create();

    expect(statistics()->openPurchaseOrders())->toBe(3);
});

it('counts an order as overdue only while it can still arrive', function () {
    PurchaseOrder::factory()->overdue()->create();
    PurchaseOrder::factory()->sent()->create(['expected_delivery_date' => now()->addWeek()]);
    // Late, but it turned up, so it is not overdue: it is done.
    PurchaseOrder::factory()->received()->create(['expected_delivery_date' => now()->subMonth()]);
    PurchaseOrder::factory()->cancelled()->create(['expected_delivery_date' => now()->subMonth()]);
    // A draft has not been promised by anybody, so it cannot be late.
    PurchaseOrder::factory()->create([
        'status' => PurchaseOrderStatus::Draft,
        'expected_delivery_date' => now()->subMonth(),
    ]);

    expect(statistics()->overduePurchaseOrders())->toBe(1);
});

it('counts the deliveries expected between now and the end of the week', function () {
    // Pin the clock to a Wednesday, so "this week" has a known shape.
    $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(9, 0));

    PurchaseOrder::factory()->sent()->create(['expected_delivery_date' => now()->startOfWeek()]);
    PurchaseOrder::factory()->sent()->create(['expected_delivery_date' => now()->endOfWeek()]);
    PurchaseOrder::factory()->partiallyReceived()->create(['expected_delivery_date' => now()]);

    // Next week, so not this week.
    PurchaseOrder::factory()->sent()->create(['expected_delivery_date' => now()->addWeek()]);
    // This week, but it is not coming: cancelled and received orders bring nothing.
    PurchaseOrder::factory()->cancelled()->create(['expected_delivery_date' => now()]);
    PurchaseOrder::factory()->received()->create(['expected_delivery_date' => now()]);

    expect(statistics()->deliveriesExpectedThisWeek())->toBe(3);
});

it('runs the whole application in the office timezone', function () {
    expect(config('app.timezone'))->toBe('Australia/Sydney');
});

it('values each category, biggest first, and leaves out the empty ones', function () {
    $pumps = Category::factory()->create(['name' => 'Pumps']);
    $chemicals = Category::factory()->create(['name' => 'Chemicals']);
    $covers = Category::factory()->create(['name' => 'Pool Covers']);

    Product::factory()->for($pumps)->create(['quantity_on_hand' => 10, 'purchase_price' => 100.00]);
    Product::factory()->for($chemicals)->create(['quantity_on_hand' => 20, 'purchase_price' => 15.00]);
    // Nothing on the shelf, so the category is worth nothing and is not charted.
    Product::factory()->for($covers)->create(['quantity_on_hand' => 0, 'purchase_price' => 500.00]);

    $values = statistics()->valueByCategory();

    expect($values)->toHaveCount(2)
        ->and($values->first()->name)->toBe('Pumps')
        ->and($values->first()->value)->toBe(1000.00)
        ->and($values->last()->name)->toBe('Chemicals')
        ->and($values->last()->value)->toBe(300.00);
});
