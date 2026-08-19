<?php

use App\Actions\Purchasing\CalculatePurchaseOrderTotals;
use App\Actions\Purchasing\CreatePurchaseOrdersFromReorderSelection;
use App\Actions\Purchasing\ReorderResult;
use App\Enums\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;

function reorder(iterable $products, ?User $user = null): ReorderResult
{
    return app(CreatePurchaseOrdersFromReorderSelection::class)(
        collect($products),
        $user ?? User::factory()->inventoryManager()->create(),
    );
}

it('raises one draft order per supplier, grouping the products beneath them', function () {
    $pumps = Supplier::factory()->create(['default_lead_time_days' => 7]);
    $chemicals = Supplier::factory()->create(['default_lead_time_days' => 3]);

    $pumpA = Product::factory()->for($pumps, 'preferredSupplier')->create([
        'quantity_on_hand' => 1, 'minimum_stock_level' => 10, 'default_reorder_quantity' => 5,
    ]);
    $pumpB = Product::factory()->for($pumps, 'preferredSupplier')->create([
        'quantity_on_hand' => 0, 'minimum_stock_level' => 4, 'default_reorder_quantity' => 5,
    ]);
    $chlorine = Product::factory()->for($chemicals, 'preferredSupplier')->create([
        'quantity_on_hand' => 2, 'minimum_stock_level' => 20, 'default_reorder_quantity' => 5,
    ]);

    $result = reorder([$pumpA, $pumpB, $chlorine]);

    expect($result->purchaseOrders)->toHaveCount(2)
        ->and(PurchaseOrder::query()->count())->toBe(2);

    $pumpOrder = PurchaseOrder::query()->where('supplier_id', $pumps->id)->sole();
    $chemicalOrder = PurchaseOrder::query()->where('supplier_id', $chemicals->id)->sole();

    expect($pumpOrder->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($pumpOrder->items)->toHaveCount(2)
        ->and($chemicalOrder->items)->toHaveCount(1)
        ->and($chemicalOrder->items->first()->product_id)->toBe($chlorine->id);
});

it('orders the suggested quantity for each line', function () {
    $supplier = Supplier::factory()->create();

    // Needs 10 to land one clear of its minimum, which beats the default pack size of 5.
    $short = Product::factory()->for($supplier, 'preferredSupplier')->create([
        'quantity_on_hand' => 1, 'minimum_stock_level' => 10, 'default_reorder_quantity' => 5,
    ]);
    // Needs only 3, so the supplier's pack size of 25 wins.
    $boxed = Product::factory()->for($supplier, 'preferredSupplier')->create([
        'quantity_on_hand' => 8, 'minimum_stock_level' => 10, 'default_reorder_quantity' => 25,
    ]);

    reorder([$short, $boxed]);

    $order = PurchaseOrder::query()->sole();

    expect($order->items->firstWhere('product_id', $short->id)->quantity_ordered)->toBe(10)
        ->and($order->items->firstWhere('product_id', $boxed->id)->quantity_ordered)->toBe(25);
});

it('copies the current purchase price onto the line, and totals it up', function () {
    $supplier = Supplier::factory()->create();

    $product = Product::factory()->for($supplier, 'preferredSupplier')->create([
        'quantity_on_hand' => 0,
        'minimum_stock_level' => 4,
        'default_reorder_quantity' => 4,
        'purchase_price' => 249.95,
    ]);

    reorder([$product]);

    $order = PurchaseOrder::query()->sole();
    $item = $order->items->sole();

    // An empty shelf against a minimum of 4 needs 5 to land clear of it.
    $subtotal = 5 * 249.95;              // 1249.75
    $tax = round($subtotal * config('poolstock.tax_rate'), 2);

    expect($item->quantity_ordered)->toBe(5)
        ->and((float) $item->unit_cost)->toBe(249.95)
        ->and((float) $item->line_total)->toBe(1249.75)
        ->and((float) $order->subtotal)->toBe(1249.75)
        ->and((float) $order->tax)->toBe($tax)
        ->and((float) $order->total)->toBe(round($subtotal + $tax, 2));
});

it('sets the expected delivery date from the supplier lead time', function () {
    $supplier = Supplier::factory()->create(['default_lead_time_days' => 10]);

    $product = Product::factory()->for($supplier, 'preferredSupplier')->create([
        'quantity_on_hand' => 0, 'minimum_stock_level' => 5, 'default_reorder_quantity' => 5,
    ]);

    reorder([$product]);

    expect(PurchaseOrder::query()->sole()->expected_delivery_date->toDateString())
        ->toBe(now()->addDays(10)->toDateString());
});

it('leaves out a product with no preferred supplier, and says so', function () {
    $orphan = Product::factory()->withoutSupplier()->create([
        'quantity_on_hand' => 0, 'minimum_stock_level' => 10, 'default_reorder_quantity' => 5,
    ]);

    $result = reorder([$orphan]);

    expect($result->createdAnything())->toBeFalse()
        ->and($result->withoutSupplier->pluck('id')->all())->toBe([$orphan->id])
        ->and(PurchaseOrder::query()->count())->toBe(0);
});

it('orders what it can, and reports the products it could not', function () {
    $supplier = Supplier::factory()->create();

    $orderable = Product::factory()->for($supplier, 'preferredSupplier')->create([
        'quantity_on_hand' => 0, 'minimum_stock_level' => 10, 'default_reorder_quantity' => 5,
    ]);
    $orphan = Product::factory()->withoutSupplier()->create([
        'quantity_on_hand' => 0, 'minimum_stock_level' => 10, 'default_reorder_quantity' => 5,
    ]);

    $result = reorder([$orderable, $orphan]);

    expect($result->purchaseOrders)->toHaveCount(1)
        ->and($result->withoutSupplier->pluck('id')->all())->toBe([$orphan->id]);

    $order = PurchaseOrder::query()->sole();

    expect($order->items)->toHaveCount(1)
        ->and($order->items->sole()->product_id)->toBe($orderable->id);
});

it('never creates a zero quantity line for a product that needs nothing', function () {
    $supplier = Supplier::factory()->create();

    $healthy = Product::factory()->for($supplier, 'preferredSupplier')->create([
        'quantity_on_hand' => 80, 'minimum_stock_level' => 10, 'default_reorder_quantity' => 5,
    ]);

    $result = reorder([$healthy]);

    expect($result->createdAnything())->toBeFalse()
        ->and($result->nothingToOrder->pluck('id')->all())->toBe([$healthy->id])
        ->and(PurchaseOrder::query()->count())->toBe(0)
        ->and(PurchaseOrderItem::query()->count())->toBe(0);
});

it('does not order again for a product whose replenishment is already on its way', function () {
    $supplier = Supplier::factory()->create();

    $pending = Product::factory()->for($supplier, 'preferredSupplier')->create([
        'quantity_on_hand' => 2, 'minimum_stock_level' => 10, 'default_reorder_quantity' => 5,
    ]);

    placeOnOrder($pending, quantityOrdered: 50);

    $result = reorder([withIncomingStock($pending)]);

    expect($result->createdAnything())->toBeFalse()
        ->and($result->nothingToOrder->pluck('id')->all())->toBe([$pending->id])
        // Only the order that was already open.
        ->and(PurchaseOrder::query()->count())->toBe(1);
});

it('creates nothing at all from an empty selection', function () {
    $result = reorder([]);

    expect($result->createdAnything())->toBeFalse()
        ->and(PurchaseOrder::query()->count())->toBe(0);
});

it('gives every order its own number', function () {
    $products = Supplier::factory()->count(3)->create()->map(
        fn (Supplier $supplier): Product => Product::factory()->for($supplier, 'preferredSupplier')->create([
            'quantity_on_hand' => 0, 'minimum_stock_level' => 5, 'default_reorder_quantity' => 5,
        ]),
    );

    $result = reorder($products);

    $numbers = $result->purchaseOrders->pluck('po_number');

    expect($numbers)->toHaveCount(3)
        ->and($numbers->unique())->toHaveCount(3)
        ->and($numbers->every(fn (string $number): bool => str_starts_with($number, 'PO-'.now()->year.'-')))->toBeTrue();
});

it('records who raised the orders', function () {
    $user = User::factory()->inventoryManager()->create();
    $supplier = Supplier::factory()->create();

    $product = Product::factory()->for($supplier, 'preferredSupplier')->create([
        'quantity_on_hand' => 0, 'minimum_stock_level' => 5, 'default_reorder_quantity' => 5,
    ]);

    reorder([$product], $user);

    expect(PurchaseOrder::query()->sole()->created_by)->toBe($user->id);
});

it('leaves no half-built orders behind when something fails midway', function () {
    $suppliers = Supplier::factory()->count(2)->create();

    $products = $suppliers->map(fn (Supplier $supplier): Product => Product::factory()
        ->for($supplier, 'preferredSupplier')
        ->create([
            'quantity_on_hand' => 0, 'minimum_stock_level' => 5, 'default_reorder_quantity' => 5,
        ]));

    // Blow up while the second supplier's order is being totalled, after the first
    // supplier's order has already been written.
    $this->mock(CalculatePurchaseOrderTotals::class, function ($mock) {
        $mock->shouldReceive('lineTotal')->andReturn(10.0);
        $mock->shouldReceive('__invoke')->once()->andReturnUsing(fn (PurchaseOrder $order): PurchaseOrder => $order);
        $mock->shouldReceive('__invoke')->once()->andThrow(new RuntimeException('Supplier pricing unavailable'));
    });

    expect(fn () => reorder($products))->toThrow(RuntimeException::class);

    // The first supplier's order and its lines were already written when the second
    // supplier's order blew up. Neither may survive.
    expect(PurchaseOrder::query()->count())->toBe(0)
        ->and(PurchaseOrderItem::query()->count())->toBe(0);
});
