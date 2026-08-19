<?php

use App\Enums\PurchaseOrderStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;

it('creates a valid record from every main factory', function (string $model) {
    $record = $model::factory()->create();

    expect($record->exists)->toBeTrue()
        ->and($record->fresh())->not->toBeNull();
})->with([
    User::class,
    Category::class,
    Supplier::class,
    Product::class,
    PurchaseOrder::class,
    PurchaseOrderItem::class,
    StockMovement::class,
]);

it('creates a product with healthy stock', function () {
    $product = Product::factory()->healthyStock()->create();

    expect($product->quantity_on_hand)->toBeGreaterThan($product->minimum_stock_level);
});

it('creates a product with low stock', function () {
    $product = Product::factory()->lowStock()->create();

    expect($product->quantity_on_hand)->toBeGreaterThan(0)
        ->and($product->quantity_on_hand)->toBeLessThanOrEqual($product->minimum_stock_level);
});

it('creates a product that is out of stock', function () {
    expect(Product::factory()->outOfStock()->create()->quantity_on_hand)->toBe(0);
});

it('creates a discontinued product', function () {
    $product = Product::factory()->discontinued()->create();

    expect($product->isDiscontinued())->toBeTrue()
        ->and($product->is_active)->toBeFalse();
});

it('creates a product without a preferred supplier', function () {
    expect(Product::factory()->withoutSupplier()->create()->preferred_supplier_id)->toBeNull();
});

it('creates suppliers with the expected lead times', function () {
    expect(Supplier::factory()->shortLeadTime()->create()->default_lead_time_days)->toBeLessThanOrEqual(3)
        ->and(Supplier::factory()->longLeadTime()->create()->default_lead_time_days)->toBeGreaterThanOrEqual(30)
        ->and(Supplier::factory()->inactive()->create()->is_active)->toBeFalse()
        ->and(Supplier::factory()->active()->create()->is_active)->toBeTrue();
});

it('creates internally consistent purchase orders from each status state', function () {
    expect(PurchaseOrder::factory()->draft()->create())
        ->status->toBe(PurchaseOrderStatus::Draft)
        ->sent_at->toBeNull()
        ->received_at->toBeNull();

    expect(PurchaseOrder::factory()->sent()->create())
        ->status->toBe(PurchaseOrderStatus::Sent)
        ->sent_at->not->toBeNull()
        ->received_at->toBeNull();

    expect(PurchaseOrder::factory()->partiallyReceived()->create())
        ->status->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->sent_at->not->toBeNull();

    expect(PurchaseOrder::factory()->received()->create())
        ->status->toBe(PurchaseOrderStatus::Received)
        ->received_at->not->toBeNull();

    expect(PurchaseOrder::factory()->cancelled()->create())
        ->status->toBe(PurchaseOrderStatus::Cancelled)
        ->received_at->toBeNull();
});

it('creates an overdue purchase order that is still awaiting delivery', function () {
    $purchaseOrder = PurchaseOrder::factory()->overdue()->create();

    expect($purchaseOrder->isOverdue())->toBeTrue()
        ->and($purchaseOrder->expected_delivery_date->isPast())->toBeTrue()
        ->and(PurchaseOrder::query()->overdue()->count())->toBe(1);
});

it('never receives more than was ordered', function () {
    $items = collect([
        PurchaseOrderItem::factory()->create(),
        PurchaseOrderItem::factory()->partiallyReceived()->create(),
        PurchaseOrderItem::factory()->fullyReceived()->create(),
    ]);

    $items->each(function (PurchaseOrderItem $item) {
        expect($item->quantity_received)->toBeLessThanOrEqual($item->quantity_ordered);
    });

    expect($items->last()->isFullyReceived())->toBeTrue()
        ->and($items[1]->quantityRemaining())->toBeGreaterThan(0);
});

it('signs stock movement quantities according to the movement type', function () {
    expect(StockMovement::factory()->incoming()->create()->quantity)->toBeGreaterThan(0)
        ->and(StockMovement::factory()->outgoing()->create()->quantity)->toBeLessThan(0);

    StockMovement::factory()->count(20)->create()->each(function (StockMovement $movement) {
        if ($movement->type->isOutgoing()) {
            expect($movement->quantity)->toBeLessThan(0);
        }

        if ($movement->type->isIncoming()) {
            expect($movement->quantity)->toBeGreaterThan(0);
        }
    });
});
