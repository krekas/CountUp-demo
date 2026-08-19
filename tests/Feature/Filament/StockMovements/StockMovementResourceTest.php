<?php

use App\Enums\StockMovementType;
use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\Resources\StockMovements\StockMovementResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('loads the stock movement list', function () {
    actingAs(User::factory()->inventoryManager()->create());
    $movements = StockMovement::factory()->count(3)->create();

    Livewire::test(ListStockMovements::class)
        ->assertOk()
        ->assertCanSeeTableRecords($movements);
});

it('has no create, edit or delete pages at all', function () {
    expect(StockMovementResource::getPages())->toHaveKeys(['index'])
        ->and(StockMovementResource::getPages())->toHaveCount(1);
});

it('never lets anybody edit or delete a completed movement', function (string $role) {
    $user = User::factory()->{$role}()->create();
    actingAs($user);

    $movement = StockMovement::factory()->create();

    expect(StockMovementResource::canEdit($movement))->toBeFalse()
        ->and(StockMovementResource::canDelete($movement))->toBeFalse()
        ->and($user->can('update', $movement))->toBeFalse()
        ->and($user->can('delete', $movement))->toBeFalse();
})->with(['administrator', 'inventoryManager', 'officeStaff']);

it('only lets inventory roles record new movements', function () {
    $manager = User::factory()->inventoryManager()->create();
    $admin = User::factory()->administrator()->create();
    $office = User::factory()->officeStaff()->create();

    expect($manager->can('create', StockMovement::class))->toBeTrue()
        ->and($admin->can('create', StockMovement::class))->toBeTrue()
        ->and($office->can('create', StockMovement::class))->toBeFalse();
});

it('lets office staff read the movement history', function () {
    actingAs(User::factory()->officeStaff()->create());
    StockMovement::factory()->count(2)->create();

    get(StockMovementResource::getUrl('index'))->assertOk();
});

it('filters movements by type, direction and product', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create();
    $otherProduct = Product::factory()->create();

    $damaged = StockMovement::factory()->for($product)->create([
        'type' => StockMovementType::Damaged,
        'quantity' => -3,
    ]);

    $received = StockMovement::factory()->for($otherProduct)->create([
        'type' => StockMovementType::PurchaseReceived,
        'quantity' => 10,
    ]);

    Livewire::test(ListStockMovements::class)
        ->filterTable('type', [StockMovementType::Damaged->value])
        ->assertCanSeeTableRecords([$damaged])
        ->assertCanNotSeeTableRecords([$received]);

    Livewire::test(ListStockMovements::class)
        ->filterTable('direction', 'incoming')
        ->assertCanSeeTableRecords([$received])
        ->assertCanNotSeeTableRecords([$damaged]);

    Livewire::test(ListStockMovements::class)
        ->filterTable('product_id', [$product->id])
        ->assertCanSeeTableRecords([$damaged])
        ->assertCanNotSeeTableRecords([$received]);
});

it('filters movements by category and supplier', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $category = Category::factory()->create();
    $supplier = Supplier::factory()->create();

    $tracked = StockMovement::factory()
        ->for(Product::factory()->for($category)->for($supplier, 'preferredSupplier'))
        ->create();

    $other = StockMovement::factory()->create();

    Livewire::test(ListStockMovements::class)
        ->filterTable('category', [$category->id])
        ->assertCanSeeTableRecords([$tracked])
        ->assertCanNotSeeTableRecords([$other]);

    Livewire::test(ListStockMovements::class)
        ->filterTable('supplier', [$supplier->id])
        ->assertCanSeeTableRecords([$tracked])
        ->assertCanNotSeeTableRecords([$other]);
});

it('filters movements by date range and user', function () {
    $manager = User::factory()->inventoryManager()->create();
    actingAs($manager);

    $recent = StockMovement::factory()->for($manager)->create(['occurred_at' => now()->subDay()]);
    $ancient = StockMovement::factory()->create(['occurred_at' => now()->subYear()]);

    Livewire::test(ListStockMovements::class)
        ->filterTable('occurred_at', ['from' => now()->subWeek()->toDateString()])
        ->assertCanSeeTableRecords([$recent])
        ->assertCanNotSeeTableRecords([$ancient]);

    Livewire::test(ListStockMovements::class)
        ->filterTable('user_id', [$manager->id])
        ->assertCanSeeTableRecords([$recent])
        ->assertCanNotSeeTableRecords([$ancient]);
});

it('shows the linked purchase order on a receipt movement', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $item = PurchaseOrderItem::factory()->create();
    $movement = StockMovement::factory()->for($item)->create([
        'type' => StockMovementType::PurchaseReceived,
        'quantity' => 5,
    ]);

    Livewire::test(ListStockMovements::class)
        ->assertCanSeeTableRecords([$movement])
        ->assertSee($item->purchaseOrder->po_number);
});
