<?php

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Carbon;

it('casts the stock movement type to an enum', function () {
    $movement = StockMovement::factory()->create(['type' => StockMovementType::Damaged]);

    expect($movement->fresh()->type)->toBe(StockMovementType::Damaged);
});

it('casts the purchase order status to an enum', function () {
    $purchaseOrder = PurchaseOrder::factory()->partiallyReceived()->create();

    expect($purchaseOrder->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived);
});

it('casts the user role to an enum', function () {
    $user = User::factory()->administrator()->create();

    expect($user->fresh()->role)->toBe(UserRole::Administrator)
        ->and($user->isAdministrator())->toBeTrue()
        ->and($user->isOfficeStaff())->toBeFalse();
});

it('casts purchase order dates and datetimes', function () {
    $purchaseOrder = PurchaseOrder::factory()->received()->create([
        'order_date' => '2026-03-01',
        'expected_delivery_date' => '2026-03-10',
        'sent_at' => '2026-03-01 09:30:00',
        'received_at' => '2026-03-09 14:05:00',
    ])->fresh();

    expect($purchaseOrder->order_date)->toBeInstanceOf(Carbon::class)
        ->and($purchaseOrder->order_date->toDateString())->toBe('2026-03-01')
        ->and($purchaseOrder->expected_delivery_date->toDateString())->toBe('2026-03-10')
        ->and($purchaseOrder->sent_at->toDateTimeString())->toBe('2026-03-01 09:30:00')
        ->and($purchaseOrder->received_at->toDateTimeString())->toBe('2026-03-09 14:05:00');
});

it('casts the stock movement occurrence date', function () {
    $movement = StockMovement::factory()->create(['occurred_at' => '2026-05-04 08:15:00'])->fresh();

    expect($movement->occurred_at)->toBeInstanceOf(Carbon::class)
        ->and($movement->occurred_at->toDateTimeString())->toBe('2026-05-04 08:15:00');
});

it('casts quantities to integers and money to two decimal places', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 12,
        'minimum_stock_level' => 4,
        'purchase_price' => 99.5,
    ])->fresh();

    expect($product->quantity_on_hand)->toBeInt()
        ->and($product->minimum_stock_level)->toBeInt()
        ->and($product->purchase_price)->toBe('99.50');
});

it('represents a discontinued product with a discontinued timestamp', function () {
    $discontinued = Product::factory()->discontinued()->create();
    $selling = Product::factory()->create();

    expect($discontinued->fresh()->discontinued_at)->toBeInstanceOf(Carbon::class)
        ->and($discontinued->isDiscontinued())->toBeTrue()
        ->and($selling->isDiscontinued())->toBeFalse()
        ->and(Product::query()->discontinued()->count())->toBe(1)
        ->and(Product::query()->active()->count())->toBe(1);
});
