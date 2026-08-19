<?php

use App\Actions\Purchasing\CalculatePurchaseOrderTotals;
use App\Actions\Purchasing\CancelPurchaseOrder;
use App\Actions\Purchasing\GeneratePurchaseOrderNumber;
use App\Actions\Purchasing\SendPurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Database\UniqueConstraintViolationException;

function orderWithItems(PurchaseOrderStatus $status = PurchaseOrderStatus::Draft, int $items = 1): PurchaseOrder
{
    $purchaseOrder = PurchaseOrder::factory()->create(['status' => $status]);

    PurchaseOrderItem::factory()
        ->count($items)
        ->for($purchaseOrder)
        ->create();

    return $purchaseOrder->refresh();
}

it('sends a draft, and starts counting it as incoming stock', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 1, 'minimum_stock_level' => 10]);

    $purchaseOrder = PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::Draft]);
    PurchaseOrderItem::factory()->for($purchaseOrder)->for($product)->create([
        'quantity_ordered' => 20,
        'quantity_received' => 0,
    ]);

    // A draft promises nothing, so it does not count as incoming.
    expect(withIncomingStock($product)->incomingQuantity())->toBe(0);

    app(SendPurchaseOrder::class)($purchaseOrder);

    expect($purchaseOrder->fresh()->status)->toBe(PurchaseOrderStatus::Sent)
        ->and($purchaseOrder->fresh()->sent_at)->not->toBeNull()
        ->and(withIncomingStock($product)->incomingQuantity())->toBe(20);
});

it('totals the order as it is sent, so the supplier is quoted the right figure', function () {
    $purchaseOrder = PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::Draft]);

    PurchaseOrderItem::factory()->for($purchaseOrder)->create([
        'quantity_ordered' => 3,
        'unit_cost' => 100.00,
        'line_total' => 300.00,
    ]);

    app(SendPurchaseOrder::class)($purchaseOrder);

    $tax = round(300 * config('poolstock.tax_rate'), 2);

    expect((float) $purchaseOrder->fresh()->subtotal)->toBe(300.00)
        ->and((float) $purchaseOrder->fresh()->tax)->toBe($tax)
        ->and((float) $purchaseOrder->fresh()->total)->toBe(round(300 + $tax, 2));
});

it('refuses to send an empty order', function () {
    $purchaseOrder = PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::Draft]);

    expect(fn () => app(SendPurchaseOrder::class)($purchaseOrder))
        ->toThrow(PurchaseOrderException::class, 'has no items on it');

    expect($purchaseOrder->fresh()->status)->toBe(PurchaseOrderStatus::Draft);
});

it('refuses to send anything that is not a draft', function (PurchaseOrderStatus $status) {
    $purchaseOrder = orderWithItems($status);

    expect(fn () => app(SendPurchaseOrder::class)($purchaseOrder))
        ->toThrow(PurchaseOrderException::class);

    expect($purchaseOrder->fresh()->status)->toBe($status);
})->with([
    'an order already sent cannot be sent again' => [PurchaseOrderStatus::Sent],
    'a part-delivered order is past sending' => [PurchaseOrderStatus::PartiallyReceived],
    'a completed order is history' => [PurchaseOrderStatus::Received],
    'a cancelled order is off' => [PurchaseOrderStatus::Cancelled],
]);

it('cancels a draft', function () {
    $purchaseOrder = orderWithItems(PurchaseOrderStatus::Draft);

    app(CancelPurchaseOrder::class)($purchaseOrder);

    expect($purchaseOrder->fresh()->status)->toBe(PurchaseOrderStatus::Cancelled);
});

it('cancels a sent order that has not delivered anything', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 1, 'minimum_stock_level' => 10]);

    $purchaseOrder = PurchaseOrder::factory()->sent()->create();
    PurchaseOrderItem::factory()->for($purchaseOrder)->for($product)->create([
        'quantity_ordered' => 20,
        'quantity_received' => 0,
    ]);

    expect(withIncomingStock($product)->incomingQuantity())->toBe(20);

    app(CancelPurchaseOrder::class)($purchaseOrder);

    expect($purchaseOrder->fresh()->status)->toBe(PurchaseOrderStatus::Cancelled)
        // A cancelled order brings nothing in, so the product is exposed again.
        ->and(withIncomingStock($product)->incomingQuantity())->toBe(0);
});

it('refuses to cancel a part-delivered order, which needs a correction rather than a cancellation', function () {
    $purchaseOrder = PurchaseOrder::factory()->partiallyReceived()->create();

    PurchaseOrderItem::factory()->for($purchaseOrder)->create([
        'quantity_ordered' => 10,
        'quantity_received' => 4,
    ]);

    expect(fn () => app(CancelPurchaseOrder::class)($purchaseOrder->refresh()))
        ->toThrow(PurchaseOrderException::class, 'cannot be marked Cancelled');

    expect($purchaseOrder->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived);
});

it('refuses to cancel a sent order that has already had stock delivered against it', function () {
    $purchaseOrder = PurchaseOrder::factory()->sent()->create();

    PurchaseOrderItem::factory()->for($purchaseOrder)->create([
        'quantity_ordered' => 10,
        'quantity_received' => 2,
    ]);

    expect(fn () => app(CancelPurchaseOrder::class)($purchaseOrder->refresh()))
        ->toThrow(PurchaseOrderException::class, 'already had stock delivered');

    expect($purchaseOrder->fresh()->status)->toBe(PurchaseOrderStatus::Sent);
});

it('refuses to cancel an order that is already finished or off', function (PurchaseOrderStatus $status) {
    $purchaseOrder = orderWithItems($status);

    expect(fn () => app(CancelPurchaseOrder::class)($purchaseOrder))
        ->toThrow(PurchaseOrderException::class);

    expect($purchaseOrder->fresh()->status)->toBe($status);
})->with([
    'received' => [PurchaseOrderStatus::Received],
    'cancelled' => [PurchaseOrderStatus::Cancelled],
]);

it('numbers orders sequentially within the year', function () {
    $generate = app(GeneratePurchaseOrderNumber::class);

    expect($generate(2026))->toBe('PO-2026-0001');

    PurchaseOrder::factory()->create(['po_number' => 'PO-2026-0001']);
    expect($generate(2026))->toBe('PO-2026-0002');

    PurchaseOrder::factory()->create(['po_number' => 'PO-2026-0002']);
    expect($generate(2026))->toBe('PO-2026-0003');
});

it('starts a fresh sequence each year', function () {
    PurchaseOrder::factory()->create(['po_number' => 'PO-2025-0042']);

    expect(app(GeneratePurchaseOrderNumber::class)(2026))->toBe('PO-2026-0001');
});

it('keeps counting past the ninth order, where a naive sort would trip', function () {
    foreach (range(1, 10) as $sequence) {
        PurchaseOrder::factory()->create([
            'po_number' => 'PO-2026-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        ]);
    }

    expect(app(GeneratePurchaseOrderNumber::class)(2026))->toBe('PO-2026-0011');
});

it('refuses to let two orders share a number', function () {
    PurchaseOrder::factory()->create(['po_number' => 'PO-2026-0001']);

    expect(fn () => PurchaseOrder::factory()->create(['po_number' => 'PO-2026-0001']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('totals an order from its lines, and nowhere else', function () {
    $purchaseOrder = PurchaseOrder::factory()->create();

    PurchaseOrderItem::factory()->for($purchaseOrder)->create([
        'quantity_ordered' => 3, 'unit_cost' => 19.99, 'line_total' => 0,
    ]);
    PurchaseOrderItem::factory()->for($purchaseOrder)->create([
        'quantity_ordered' => 2, 'unit_cost' => 5.05, 'line_total' => 0,
    ]);

    app(CalculatePurchaseOrderTotals::class)($purchaseOrder);

    // 59.97 + 10.10, whatever the (deliberately wrong) stored line totals said.
    $subtotal = 70.07;
    $tax = round($subtotal * config('poolstock.tax_rate'), 2);

    expect((float) $purchaseOrder->subtotal)->toBe($subtotal)
        ->and((float) $purchaseOrder->tax)->toBe($tax)
        ->and((float) $purchaseOrder->total)->toBe(round($subtotal + $tax, 2));
});

it('takes the tax rate from configuration rather than hard-coding it', function () {
    config()->set('poolstock.tax_rate', 0.25);

    $purchaseOrder = PurchaseOrder::factory()->create();
    PurchaseOrderItem::factory()->for($purchaseOrder)->create([
        'quantity_ordered' => 1, 'unit_cost' => 100.00, 'line_total' => 100.00,
    ]);

    app(CalculatePurchaseOrderTotals::class)($purchaseOrder);

    expect((float) $purchaseOrder->tax)->toBe(25.00)
        ->and((float) $purchaseOrder->total)->toBe(125.00);
});
