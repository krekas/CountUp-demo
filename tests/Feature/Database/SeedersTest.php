<?php

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('seeds a user for every role', function () {
    expect(User::query()->where('role', UserRole::Administrator)->count())->toBe(1)
        ->and(User::query()->where('role', UserRole::InventoryManager)->count())->toBe(1)
        ->and(User::query()->where('role', UserRole::OfficeStaff)->count())->toBe(1);
});

it('seeds a realistic catalogue', function () {
    expect(Product::query()->count())->toBeGreaterThanOrEqual(60)
        ->and(Product::query()->count())->toBeLessThanOrEqual(100)
        ->and(Supplier::query()->count())->toBeGreaterThanOrEqual(8)
        ->and(PurchaseOrder::query()->count())->toBeGreaterThanOrEqual(10);
});

it('keeps seeded skus and barcodes unique', function () {
    $products = Product::query()->get();

    expect($products->pluck('sku')->unique())->toHaveCount($products->count())
        ->and($products->pluck('barcode')->filter()->unique())
        ->toHaveCount($products->whereNotNull('barcode')->count());
});

it('seeds healthy, low and out of stock products', function () {
    expect(Product::query()->where('quantity_on_hand', 0)->count())->toBeGreaterThanOrEqual(2)
        ->and(Product::query()
            ->where('quantity_on_hand', '>', 0)
            ->atOrBelowMinimum()
            ->count())->toBeGreaterThanOrEqual(8)
        ->and(Product::query()
            ->whereColumn('quantity_on_hand', '>', 'minimum_stock_level')
            ->count())->toBeGreaterThan(20)
        ->and(Product::query()->discontinued()->count())->toBeGreaterThanOrEqual(1)
        ->and(Product::query()->whereNull('preferred_supplier_id')->count())->toBeGreaterThanOrEqual(1);
});

it('seeds purchase orders in every status', function (PurchaseOrderStatus $status) {
    expect(PurchaseOrder::query()->where('status', $status)->count())->toBeGreaterThanOrEqual(1);
})->with(PurchaseOrderStatus::cases());

it('seeds overdue orders and deliveries due this week', function () {
    expect(PurchaseOrder::query()->overdue()->count())->toBeGreaterThanOrEqual(2)
        ->and(PurchaseOrder::query()
            ->incoming()
            ->whereBetween('expected_delivery_date', [now()->startOfDay(), now()->addWeek()])
            ->count())->toBeGreaterThanOrEqual(1);
});

it('never receives more than was ordered on a seeded purchase order', function () {
    expect(
        PurchaseOrder::query()
            ->whereHas('items', fn ($query) => $query->whereColumn('quantity_received', '>', 'quantity_ordered'))
            ->count()
    )->toBe(0);
});

it('ends every seeded movement history on the product balance', function () {
    Product::query()->with('stockMovements')->each(function (Product $product) {
        $latest = $product->stockMovements
            ->sortBy([['occurred_at', 'asc'], ['id', 'asc']])
            ->last();

        expect($latest)->not->toBeNull()
            ->and($latest->balance_after)->toBe($product->quantity_on_hand);
    });
});

it('never lets a seeded balance fall below zero', function () {
    expect(StockMovement::query()->where('balance_after', '<', 0)->count())->toBe(0);
});

it('links seeded purchase receipts back to their purchase order item', function () {
    $receipts = StockMovement::query()
        ->where('type', StockMovementType::PurchaseReceived)
        ->get();

    expect($receipts)->not->toBeEmpty()
        ->and($receipts->whereNull('purchase_order_item_id'))->toBeEmpty();
});

it('seeds recent damaged and correction movements', function () {
    expect(StockMovement::query()->where('type', StockMovementType::Damaged)->count())->toBeGreaterThanOrEqual(1)
        ->and(StockMovement::query()->where('type', StockMovementType::Correction)->count())->toBeGreaterThanOrEqual(1);
});
