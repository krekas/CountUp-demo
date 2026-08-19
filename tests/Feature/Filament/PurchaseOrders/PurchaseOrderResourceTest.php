<?php

use App\Enums\PurchaseOrderStatus;
use App\Filament\Actions\CancelPurchaseOrderAction;
use App\Filament\Actions\SendPurchaseOrderAction;
use App\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('loads the list page', function () {
    actingAs(User::factory()->officeStaff()->create());

    $orders = PurchaseOrder::factory()->count(3)->create();

    Livewire::test(ListPurchaseOrders::class)
        ->assertOk()
        ->assertCanSeeTableRecords($orders);
});

it('creates a draft order, numbers it, and totals it', function () {
    $user = User::factory()->inventoryManager()->create();
    actingAs($user);

    $supplier = Supplier::factory()->create();
    $product = Product::factory()->create(['purchase_price' => 120.50]);

    Livewire::test(CreatePurchaseOrder::class)
        ->fillForm([
            'supplier_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity_ordered' => 4,
                    'unit_cost' => 120.50,
                    'line_total' => 482.00,
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $order = PurchaseOrder::query()->sole();

    $tax = round(482.00 * config('poolstock.tax_rate'), 2);

    expect($order->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($order->po_number)->toStartWith('PO-'.now()->year.'-')
        ->and($order->created_by)->toBe($user->id)
        ->and($order->items)->toHaveCount(1)
        ->and((float) $order->subtotal)->toBe(482.00)
        ->and((float) $order->tax)->toBe($tax)
        ->and((float) $order->total)->toBe(round(482.00 + $tax, 2));
});

it('requires a supplier and at least one item', function () {
    actingAs(User::factory()->inventoryManager()->create());

    Livewire::test(CreatePurchaseOrder::class)
        ->fillForm([
            'supplier_id' => null,
            'items' => [],
        ])
        ->call('create')
        ->assertHasFormErrors(['supplier_id' => 'required', 'items']);

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('refuses an item quantity below one', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $supplier = Supplier::factory()->create();
    $product = Product::factory()->create();

    Livewire::test(CreatePurchaseOrder::class)
        ->fillForm([
            'supplier_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $product->id, 'quantity_ordered' => 0, 'unit_cost' => 10, 'line_total' => 0],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['items.0.quantity_ordered' => 'min']);

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('refuses the same product on two lines of one order', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $supplier = Supplier::factory()->create();
    $product = Product::factory()->create(['purchase_price' => 10]);

    Livewire::test(CreatePurchaseOrder::class)
        ->fillForm([
            'supplier_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $product->id, 'quantity_ordered' => 2, 'unit_cost' => 10, 'line_total' => 20],
                ['product_id' => $product->id, 'quantity_ordered' => 3, 'unit_cost' => 10, 'line_total' => 30],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['items.1.product_id']);

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('recalculates the totals from the lines when an order is edited', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $order = PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::Draft]);
    $item = PurchaseOrderItem::factory()->for($order)->create([
        'quantity_ordered' => 2,
        'unit_cost' => 50.00,
        'line_total' => 100.00,
    ]);

    Livewire::test(EditPurchaseOrder::class, ['record' => $order->id])
        ->fillForm([
            'items' => [
                [
                    'product_id' => $item->product_id,
                    'quantity_ordered' => 5,
                    'unit_cost' => 50.00,
                    'line_total' => 250.00,
                ],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $tax = round(250.00 * config('poolstock.tax_rate'), 2);

    expect((float) $order->fresh()->subtotal)->toBe(250.00)
        ->and((float) $order->fresh()->total)->toBe(round(250.00 + $tax, 2));
});

it('sends a draft from the table', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $order = PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::Draft]);
    PurchaseOrderItem::factory()->for($order)->create();

    Livewire::test(ListPurchaseOrders::class)
        ->callAction(TestAction::make(SendPurchaseOrderAction::class)->table($order))
        ->assertNotified();

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Sent)
        ->and($order->fresh()->sent_at)->not->toBeNull();
});

it('cancels a draft from the table', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $order = PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::Draft]);
    PurchaseOrderItem::factory()->for($order)->create();

    Livewire::test(ListPurchaseOrders::class)
        ->callAction(TestAction::make(CancelPurchaseOrderAction::class)->table($order))
        ->assertNotified();

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Cancelled);
});

it('does not offer to send an order that is already on its way', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $order = PurchaseOrder::factory()->sent()->create();
    PurchaseOrderItem::factory()->for($order)->create();

    Livewire::test(ListPurchaseOrders::class)
        ->assertActionHidden(TestAction::make(SendPurchaseOrderAction::class)->table($order));
});

it('does not offer to cancel an order that has taken a delivery', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $order = PurchaseOrder::factory()->sent()->create();
    PurchaseOrderItem::factory()->for($order)->create([
        'quantity_ordered' => 10,
        'quantity_received' => 3,
    ]);

    Livewire::test(ListPurchaseOrders::class)
        ->assertActionHidden(TestAction::make(CancelPurchaseOrderAction::class)->table($order));
});

it('refuses to edit a received order, even by direct URL', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $order = PurchaseOrder::factory()->received()->create();

    get(PurchaseOrderResource::getUrl('edit', ['record' => $order]))->assertForbidden();
});

it('refuses to edit a cancelled order, even by direct URL', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $order = PurchaseOrder::factory()->cancelled()->create();

    get(PurchaseOrderResource::getUrl('edit', ['record' => $order]))->assertForbidden();
});

it('keeps office staff out of purchasing', function () {
    actingAs(User::factory()->officeStaff()->create());

    $order = PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::Draft]);
    PurchaseOrderItem::factory()->for($order)->create();

    get(PurchaseOrderResource::getUrl('create'))->assertForbidden();
    get(PurchaseOrderResource::getUrl('edit', ['record' => $order]))->assertForbidden();

    Livewire::test(ListPurchaseOrders::class)
        ->assertActionHidden(TestAction::make(SendPurchaseOrderAction::class)->table($order))
        ->assertActionHidden(TestAction::make(CancelPurchaseOrderAction::class)->table($order));

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Draft);
});

it('lets office staff look, but not touch', function () {
    actingAs(User::factory()->officeStaff()->create());

    $order = PurchaseOrder::factory()->create();

    get(PurchaseOrderResource::getUrl('view', ['record' => $order]))->assertOk();
});

it('searches by PO number and by supplier', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $pool = Supplier::factory()->create(['name' => 'Poolrite Distribution']);
    $other = Supplier::factory()->create(['name' => 'Astral Supplies']);

    $poolOrder = PurchaseOrder::factory()->for($pool)->create(['po_number' => 'PO-2026-7001']);
    $otherOrder = PurchaseOrder::factory()->for($other)->create(['po_number' => 'PO-2026-7002']);

    Livewire::test(ListPurchaseOrders::class)
        ->searchTable('PO-2026-7001')
        ->assertCanSeeTableRecords([$poolOrder])
        ->assertCanNotSeeTableRecords([$otherOrder])
        ->searchTable('Poolrite')
        ->assertCanSeeTableRecords([$poolOrder])
        ->assertCanNotSeeTableRecords([$otherOrder]);
});

it('filters by status', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $draft = PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::Draft]);
    $received = PurchaseOrder::factory()->received()->create();

    Livewire::test(ListPurchaseOrders::class)
        ->filterTable('status', [PurchaseOrderStatus::Draft->value])
        ->assertCanSeeTableRecords([$draft])
        ->assertCanNotSeeTableRecords([$received]);
});

it('filters by supplier', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $supplier = Supplier::factory()->create();

    $theirs = PurchaseOrder::factory()->for($supplier)->create();
    $someoneElses = PurchaseOrder::factory()->create();

    Livewire::test(ListPurchaseOrders::class)
        ->filterTable('supplier_id', [$supplier->id])
        ->assertCanSeeTableRecords([$theirs])
        ->assertCanNotSeeTableRecords([$someoneElses]);
});

it('filters down to the orders that are late', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $overdue = PurchaseOrder::factory()->overdue()->create();
    $onTime = PurchaseOrder::factory()->sent()->create(['expected_delivery_date' => now()->addWeek()]);
    // A late order that has already arrived is not late, it is done.
    $received = PurchaseOrder::factory()->received()->create(['expected_delivery_date' => now()->subMonth()]);

    Livewire::test(ListPurchaseOrders::class)
        ->filterTable('overdue')
        ->assertCanSeeTableRecords([$overdue])
        ->assertCanNotSeeTableRecords([$onTime, $received]);
});

it('shows the items and totals on the view page', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['name' => 'Onga Pantera Pump']);
    $order = PurchaseOrder::factory()->sent()->create();
    PurchaseOrderItem::factory()->for($order)->for($product)->create([
        'quantity_ordered' => 3,
        'unit_cost' => 100.00,
        'line_total' => 300.00,
    ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertOk()
        ->assertSee('Onga Pantera Pump')
        ->assertSee($order->po_number);
});

it('prints an order for the supplier', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $supplier = Supplier::factory()->create(['name' => 'Poolrite Distribution']);
    $product = Product::factory()->create(['name' => 'Onga Pantera Pump', 'sku' => 'ONG-PAN-750']);

    $order = PurchaseOrder::factory()->for($supplier)->sent()->create([
        'supplier_notes' => 'Deliver to the rear roller door.',
        'internal_notes' => 'Chase Dave if it is late.',
        'subtotal' => 300.00,
        'tax' => 30.00,
        'total' => 330.00,
    ]);

    PurchaseOrderItem::factory()->for($order)->for($product)->create([
        'quantity_ordered' => 3,
        'unit_cost' => 100.00,
        'line_total' => 300.00,
    ]);

    get(route('purchase-orders.print', $order))
        ->assertOk()
        ->assertSee($order->po_number)
        ->assertSee('Poolrite Distribution')
        ->assertSee('Onga Pantera Pump')
        ->assertSee('ONG-PAN-750')
        ->assertSee('$330.00')
        ->assertSee('Deliver to the rear roller door.')
        ->assertSee(config('poolstock.company.name'))
        // Internal notes are ours, not the supplier's.
        ->assertDontSee('Chase Dave if it is late.');
});

it('does not print an order for a stranger', function () {
    $order = PurchaseOrder::factory()->create();

    get(route('purchase-orders.print', $order))->assertRedirect();
});
