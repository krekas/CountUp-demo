<?php

use App\Actions\Inventory\AdjustProductStock;
use App\Actions\Purchasing\ReceivePurchaseOrderDelivery;
use App\Enums\ProductStockStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Exceptions\PurchaseOrderException;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderReceipt;
use App\Models\StockMovement;
use App\Models\User;

/**
 * @param  array<int, array{product: Product, ordered: int, received?: int}>  $lines
 * @return array{order: PurchaseOrder, items: array<int, PurchaseOrderItem>}
 */
function orderAwaitingDelivery(array $lines, PurchaseOrderStatus $status = PurchaseOrderStatus::Sent): array
{
    $order = PurchaseOrder::factory()->create(['status' => $status]);

    $items = [];

    foreach ($lines as $line) {
        $items[] = PurchaseOrderItem::factory()
            ->for($order)
            ->for($line['product'])
            ->create([
                'quantity_ordered' => $line['ordered'],
                'quantity_received' => $line['received'] ?? 0,
            ]);
    }

    return ['order' => $order->refresh(), 'items' => $items];
}

function receive(
    PurchaseOrder $order,
    array $quantitiesByItemId,
    ?User $user = null,
    ?string $reference = null,
    ?string $idempotencyKey = null,
): PurchaseOrderReceipt {
    return app(ReceivePurchaseOrderDelivery::class)(
        purchaseOrder: $order,
        user: $user ?? User::factory()->inventoryManager()->create(),
        quantitiesByItemId: $quantitiesByItemId,
        reference: $reference,
        idempotencyKey: $idempotencyKey,
    );
}

it('receives a delivery in full, and puts the stock on the shelf', function () {
    $pump = Product::factory()->create(['quantity_on_hand' => 2]);
    $filter = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$pumpLine, $filterLine]] = orderAwaitingDelivery([
        ['product' => $pump, 'ordered' => 10],
        ['product' => $filter, 'ordered' => 4],
    ]);

    $user = User::factory()->inventoryManager()->create();

    receive($order, [$pumpLine->id => 10, $filterLine->id => 4], $user, reference: 'DOC-8871');

    expect($pump->fresh()->quantity_on_hand)->toBe(12)
        ->and($filter->fresh()->quantity_on_hand)->toBe(4)
        ->and($pumpLine->fresh()->quantity_received)->toBe(10)
        ->and($filterLine->fresh()->quantity_received)->toBe(4)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Received)
        ->and($order->fresh()->received_at)->not->toBeNull();
});

it('records a stock movement for each product received, linked back to the order line', function () {
    $pump = Product::factory()->create(['quantity_on_hand' => 2]);

    ['order' => $order, 'items' => [$pumpLine]] = orderAwaitingDelivery([
        ['product' => $pump, 'ordered' => 10],
    ]);

    $user = User::factory()->inventoryManager()->create();

    receive($order, [$pumpLine->id => 10], $user, reference: 'DOC-8871');

    $movement = StockMovement::query()->sole();

    expect($movement->type)->toBe(StockMovementType::PurchaseReceived)
        ->and($movement->quantity)->toBe(10)
        ->and($movement->balance_after)->toBe(12)
        ->and($movement->product_id)->toBe($pump->id)
        ->and($movement->user_id)->toBe($user->id)
        ->and($movement->purchase_order_item_id)->toBe($pumpLine->id)
        ->and($movement->reference)->toBe('DOC-8871');
});

it('falls back to the order number when no delivery reference is given', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 3],
    ]);

    receive($order, [$line->id => 3]);

    expect(StockMovement::query()->sole()->reference)->toBe($order->po_number);
});

it('takes a partial delivery, and leaves the rest outstanding', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 1]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 10],
    ]);

    receive($order, [$line->id => 4]);

    expect($product->fresh()->quantity_on_hand)->toBe(5)
        ->and($line->fresh()->quantity_received)->toBe(4)
        ->and($line->fresh()->quantityRemaining())->toBe(6)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and($order->fresh()->received_at)->toBeNull();
});

it('completes an order across several partial deliveries', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 10],
    ]);

    receive($order, [$line->id => 3]);
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived);

    receive($order->fresh(), [$line->id => 5]);
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and($product->fresh()->quantity_on_hand)->toBe(8);

    receive($order->fresh(), [$line->id => 2]);

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Received)
        ->and($order->fresh()->received_at)->not->toBeNull()
        ->and($product->fresh()->quantity_on_hand)->toBe(10)
        ->and($line->fresh()->quantity_received)->toBe(10)
        // One movement per delivery, never one lump at the end.
        ->and(StockMovement::query()->count())->toBe(3)
        ->and(PurchaseOrderReceipt::query()->count())->toBe(3);
});

it('only counts the outstanding remainder of a part-delivered order as incoming', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 0,
        'minimum_stock_level' => 50,
    ]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 30],
    ]);

    expect(withIncomingStock($product)->incomingQuantity())->toBe(30);

    receive($order, [$line->id => 12]);

    expect(withIncomingStock($product)->incomingQuantity())->toBe(18);
});

it('leaves a line alone when nothing arrived for it', function () {
    $arrived = Product::factory()->create(['quantity_on_hand' => 0]);
    $backordered = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$arrivedLine, $backorderedLine]] = orderAwaitingDelivery([
        ['product' => $arrived, 'ordered' => 5],
        ['product' => $backordered, 'ordered' => 5],
    ]);

    $receipt = receive($order, [$arrivedLine->id => 5, $backorderedLine->id => 0]);

    expect($arrived->fresh()->quantity_on_hand)->toBe(5)
        ->and($backordered->fresh()->quantity_on_hand)->toBe(0)
        ->and($backorderedLine->fresh()->quantity_received)->toBe(0)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and($receipt->items)->toHaveCount(1)
        ->and(StockMovement::query()->count())->toBe(1);
});

it('refuses to receive an order that is not out with a supplier', function (PurchaseOrderStatus $status) {
    $product = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery(
        [['product' => $product, 'ordered' => 5]],
        $status,
    );

    expect(fn () => receive($order, [$line->id => 5]))
        ->toThrow(PurchaseOrderException::class, 'no delivery can be booked in');

    expect($product->fresh()->quantity_on_hand)->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0)
        ->and(PurchaseOrderReceipt::query()->count())->toBe(0);
})->with([
    'a draft has not been sent to anyone' => [PurchaseOrderStatus::Draft],
    'a cancelled order is off' => [PurchaseOrderStatus::Cancelled],
    'a received order is already complete' => [PurchaseOrderStatus::Received],
]);

it('refuses to receive more than is outstanding', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 10, 'received' => 6],
    ], PurchaseOrderStatus::PartiallyReceived);

    // Only 4 are still owed.
    expect(fn () => receive($order, [$line->id => 5]))
        ->toThrow(PurchaseOrderException::class, 'Only 4');

    expect($product->fresh()->quantity_on_hand)->toBe(0)
        ->and($line->fresh()->quantity_received)->toBe(6)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived);
});

it('refuses a negative quantity', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 5]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 10],
    ]);

    expect(fn () => receive($order, [$line->id => -3]))
        ->toThrow(PurchaseOrderException::class, 'negative quantity');

    expect($product->fresh()->quantity_on_hand)->toBe(5)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('refuses a delivery in which nothing actually arrived', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 10],
    ]);

    expect(fn () => receive($order, [$line->id => 0]))
        ->toThrow(PurchaseOrderException::class, 'has to contain something');

    expect(PurchaseOrderReceipt::query()->count())->toBe(0)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Sent);
});

it('refuses to receive a product that is not on the order', function () {
    $onOrder = Product::factory()->create(['quantity_on_hand' => 0]);
    $strangerLine = PurchaseOrderItem::factory()->create();

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $onOrder, 'ordered' => 5],
    ]);

    expect(fn () => receive($order, [$line->id => 5, $strangerLine->id => 3]))
        ->toThrow(PurchaseOrderException::class, 'is not on');

    // The valid line was rejected along with the invalid one.
    expect($onOrder->fresh()->quantity_on_hand)->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('leaves no partial state behind when a stock movement fails midway', function () {
    $good = Product::factory()->create(['quantity_on_hand' => 0]);
    $bad = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$goodLine, $badLine]] = orderAwaitingDelivery([
        ['product' => $good, 'ordered' => 5],
        ['product' => $bad, 'ordered' => 5],
    ]);

    // A movement fails after the first line has already been applied: stock, received
    // quantities, the order status and the receipt must all go back to how they were.
    $this->mock(AdjustProductStock::class, function ($mock) {
        $mock->shouldReceive('__invoke')->once()->andReturn(new StockMovement);
        $mock->shouldReceive('__invoke')->once()->andThrow(new RuntimeException('Stock ledger unavailable'));
    });

    expect(fn () => receive($order, [$goodLine->id => 5, $badLine->id => 5]))
        ->toThrow(RuntimeException::class);

    expect($good->fresh()->quantity_on_hand)->toBe(0)
        ->and($bad->fresh()->quantity_on_hand)->toBe(0)
        ->and($goodLine->fresh()->quantity_received)->toBe(0)
        ->and($badLine->fresh()->quantity_received)->toBe(0)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Sent)
        ->and($order->fresh()->received_at)->toBeNull()
        ->and(PurchaseOrderReceipt::query()->count())->toBe(0);
});

it('applies the same delivery only once, however many times it is submitted', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 10],
    ]);

    $key = 'the-same-delivery';

    $first = receive($order, [$line->id => 6], idempotencyKey: $key);
    $second = receive($order->fresh(), [$line->id => 6], idempotencyKey: $key);

    expect($second->is($first))->toBeTrue()
        ->and($product->fresh()->quantity_on_hand)->toBe(6)
        ->and($line->fresh()->quantity_received)->toBe(6)
        ->and(StockMovement::query()->count())->toBe(1)
        ->and(PurchaseOrderReceipt::query()->count())->toBe(1)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived);
});

it('still allows a genuine second delivery, which carries its own key', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 10],
    ]);

    receive($order, [$line->id => 6], idempotencyKey: 'first-van');
    receive($order->fresh(), [$line->id => 4], idempotencyKey: 'second-van');

    expect($product->fresh()->quantity_on_hand)->toBe(10)
        ->and(StockMovement::query()->count())->toBe(2)
        ->and(PurchaseOrderReceipt::query()->count())->toBe(2)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Received);
});

it('refuses to receive the same delivery twice even when the order has since completed', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 5],
    ]);

    receive($order, [$line->id => 5], idempotencyKey: 'the-only-van');

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Received);

    // A replayed request against a now-complete order is recognised, not rejected as an
    // illegal receipt, and above all not applied twice.
    $replayed = receive($order->fresh(), [$line->id => 5], idempotencyKey: 'the-only-van');

    expect($replayed->idempotency_key)->toBe('the-only-van')
        ->and($product->fresh()->quantity_on_hand)->toBe(5)
        ->and(StockMovement::query()->count())->toBe(1);
});

it('records who booked the delivery in, and what it was', function () {
    $user = User::factory()->administrator()->create();
    $product = Product::factory()->create(['quantity_on_hand' => 0]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 5],
    ]);

    $receipt = receive($order, [$line->id => 5], $user, reference: 'DOC-4410');

    expect($receipt->received_by)->toBe($user->id)
        ->and($receipt->reference)->toBe('DOC-4410')
        ->and($receipt->purchase_order_id)->toBe($order->id)
        ->and($receipt->received_at)->not->toBeNull()
        ->and($receipt->totalQuantity())->toBe(5)
        ->and($receipt->items->sole()->purchase_order_item_id)->toBe($line->id);
});

it('clears the low stock alert once the delivery lands', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 1,
        'minimum_stock_level' => 10,
    ]);

    ['order' => $order, 'items' => [$line]] = orderAwaitingDelivery([
        ['product' => $product, 'ordered' => 30],
    ]);

    // The product was flagged low before the replenishment arrived.
    $product->forceFill(['stock_alert_status' => ProductStockStatus::LowStock])->save();

    receive($order, [$line->id => 30]);

    expect($product->fresh()->quantity_on_hand)->toBe(31)
        ->and($product->fresh()->stock_alert_status)->toBeNull();
});
