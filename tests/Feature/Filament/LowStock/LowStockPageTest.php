<?php

use App\Filament\Pages\LowStock;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

function lowStockBulkAction(): TestAction
{
    return TestAction::make('createPurchaseOrders')->table()->bulk();
}

it('loads for a member of staff', function () {
    actingAs(User::factory()->officeStaff()->create());

    Livewire::test(LowStock::class)->assertOk();
});

it('lists the products that have run low, and leaves the healthy ones alone', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $low = Product::factory()->create(['quantity_on_hand' => 3, 'minimum_stock_level' => 10]);
    $empty = Product::factory()->create(['quantity_on_hand' => 0, 'minimum_stock_level' => 10]);
    $healthy = Product::factory()->create(['quantity_on_hand' => 80, 'minimum_stock_level' => 10]);

    Livewire::test(LowStock::class)
        ->assertCanSeeTableRecords([$low, $empty])
        ->assertCanNotSeeTableRecords([$healthy]);
});

it('leaves out discontinued products, which are never reordered', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $discontinued = Product::factory()->discontinued()->create([
        'quantity_on_hand' => 0,
        'minimum_stock_level' => 10,
    ]);

    Livewire::test(LowStock::class)->assertCanNotSeeTableRecords([$discontinued]);
});

it('still lists a product whose replenishment is already on order, so that nobody orders it twice', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $pending = Product::factory()->create(['quantity_on_hand' => 2, 'minimum_stock_level' => 10]);
    placeOnOrder($pending, quantityOrdered: 50);

    Livewire::test(LowStock::class)
        ->assertCanSeeTableRecords([$pending])
        // The incoming quantity is what tells the office it has been dealt with.
        ->assertTableColumnStateSet('incoming_quantity', 50, $pending)
        ->assertTableColumnStateSet('suggested_reorder_quantity', 0, $pending);
});

it('shows the suggested reorder quantity for a product that still needs ordering', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 40,
        'default_reorder_quantity' => 5,
    ]);

    Livewire::test(LowStock::class)
        ->assertTableColumnStateSet('suggested_reorder_quantity', 39, $product)
        ->assertTableColumnStateSet('incoming_quantity', 0, $product);
});

it('filters by supplier', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $supplier = Supplier::factory()->create();

    $theirs = Product::factory()->for($supplier, 'preferredSupplier')->create([
        'quantity_on_hand' => 1, 'minimum_stock_level' => 10,
    ]);
    $someoneElses = Product::factory()->create(['quantity_on_hand' => 1, 'minimum_stock_level' => 10]);

    Livewire::test(LowStock::class)
        ->filterTable('preferred_supplier_id', [$supplier->id])
        ->assertCanSeeTableRecords([$theirs])
        ->assertCanNotSeeTableRecords([$someoneElses]);
});

it('filters by category', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $category = Category::factory()->create();

    $inCategory = Product::factory()->for($category)->create(['quantity_on_hand' => 1, 'minimum_stock_level' => 10]);
    $elsewhere = Product::factory()->create(['quantity_on_hand' => 1, 'minimum_stock_level' => 10]);

    Livewire::test(LowStock::class)
        ->filterTable('category_id', [$category->id])
        ->assertCanSeeTableRecords([$inCategory])
        ->assertCanNotSeeTableRecords([$elsewhere]);
});

it('singles out the products that have nobody to order them from', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $orphan = Product::factory()->withoutSupplier()->create(['quantity_on_hand' => 1, 'minimum_stock_level' => 10]);
    $supplied = Product::factory()->create(['quantity_on_hand' => 1, 'minimum_stock_level' => 10]);

    Livewire::test(LowStock::class)
        ->filterTable('without_supplier')
        ->assertCanSeeTableRecords([$orphan])
        ->assertCanNotSeeTableRecords([$supplied]);
});

it('separates what still needs ordering from what has already been ordered', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $needsOrdering = Product::factory()->create(['quantity_on_hand' => 1, 'minimum_stock_level' => 10]);
    $alreadyOrdered = Product::factory()->create(['quantity_on_hand' => 1, 'minimum_stock_level' => 10]);
    placeOnOrder($alreadyOrdered, quantityOrdered: 50);

    Livewire::test(LowStock::class)
        ->filterTable('stock_status', 'low_stock')
        ->assertCanSeeTableRecords([$needsOrdering])
        ->assertCanNotSeeTableRecords([$alreadyOrdered]);

    Livewire::test(LowStock::class)
        ->filterTable('stock_status', 'reorder_pending')
        ->assertCanSeeTableRecords([$alreadyOrdered])
        ->assertCanNotSeeTableRecords([$needsOrdering]);
});

it('raises supplier-grouped draft orders from the selected products', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $pumps = Supplier::factory()->create();
    $chemicals = Supplier::factory()->create();

    $pump = Product::factory()->for($pumps, 'preferredSupplier')->create([
        'quantity_on_hand' => 0, 'minimum_stock_level' => 5, 'default_reorder_quantity' => 5,
    ]);
    $chlorine = Product::factory()->for($chemicals, 'preferredSupplier')->create([
        'quantity_on_hand' => 1, 'minimum_stock_level' => 10, 'default_reorder_quantity' => 4,
    ]);

    Livewire::test(LowStock::class)
        ->selectTableRecords([$pump->id, $chlorine->id])
        ->callAction(lowStockBulkAction())
        ->assertNotified();

    expect(PurchaseOrder::query()->count())->toBe(2);

    $pumpOrder = PurchaseOrder::query()->where('supplier_id', $pumps->id)->sole();

    // Empty shelf, minimum of 5: 6 lands it one clear of the minimum, which beats the
    // default pack size of 5.
    expect($pumpOrder->items->sole()->quantity_ordered)->toBe(6)
        ->and($pumpOrder->items->sole()->product_id)->toBe($pump->id);
});

it('creates nothing when the selection has nobody to order from', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $orphan = Product::factory()->withoutSupplier()->create([
        'quantity_on_hand' => 0, 'minimum_stock_level' => 10,
    ]);

    Livewire::test(LowStock::class)
        ->selectTableRecords([$orphan->id])
        ->callAction(lowStockBulkAction())
        ->assertNotified('No purchase orders created');

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('hides the reorder action from office staff', function () {
    actingAs(User::factory()->officeStaff()->create());

    $product = Product::factory()->create(['quantity_on_hand' => 0, 'minimum_stock_level' => 10]);

    Livewire::test(LowStock::class)
        ->selectTableRecords([$product->id])
        ->assertActionHidden(lowStockBulkAction());
});

it('refuses to raise orders for office staff, even if the request is forged', function () {
    actingAs(User::factory()->officeStaff()->create());

    $supplier = Supplier::factory()->create();
    $product = Product::factory()->for($supplier, 'preferredSupplier')->create([
        'quantity_on_hand' => 0, 'minimum_stock_level' => 10,
    ]);

    // A hidden action is also a disabled one: mounting it by hand is dropped server-side,
    // rather than merely being kept off the page.
    Livewire::test(LowStock::class)
        ->selectTableRecords([$product->id])
        ->call('mountAction', 'createPurchaseOrders', [], ['table' => true, 'bulk' => true])
        ->assertActionNotMounted();

    expect(PurchaseOrder::query()->count())->toBe(0);
});
