<?php

use App\Filament\Resources\Suppliers\Pages\CreateSupplier;
use App\Filament\Resources\Suppliers\Pages\EditSupplier;
use App\Filament\Resources\Suppliers\Pages\ListSuppliers;
use App\Filament\Resources\Suppliers\Pages\ViewSupplier;
use App\Filament\Resources\Suppliers\RelationManagers\ProductsRelationManager;
use App\Filament\Resources\Suppliers\RelationManagers\PurchaseOrdersRelationManager;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(function () {
    $this->actingAs(User::factory()->inventoryManager()->create());
});

it('loads the supplier list and view page', function () {
    $supplier = Supplier::factory()->create();

    Livewire::test(ListSuppliers::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$supplier]);

    Livewire::test(ViewSupplier::class, ['record' => $supplier->id])
        ->assertOk();
});

it('creates a supplier', function () {
    Livewire::test(CreateSupplier::class)
        ->fillForm([
            'name' => 'Aquatech Distribution Pty Ltd',
            'contact_name' => 'Greg Mullins',
            'email' => 'orders@aquatechdist.com.au',
            'phone' => '02 9634 8811',
            'state' => 'NSW',
            'postcode' => '2164',
            'account_reference' => 'AQUA-1042',
            'default_lead_time_days' => 5,
        ])
        ->call('create')
        ->assertNotified()
        ->assertHasNoFormErrors();

    assertDatabaseHas(Supplier::class, [
        'name' => 'Aquatech Distribution Pty Ltd',
        'account_reference' => 'AQUA-1042',
        'country' => 'Australia',
        'is_active' => true,
    ]);
});

it('validates the supplier email', function () {
    Livewire::test(CreateSupplier::class)
        ->fillForm(['name' => 'Bad Email Supplier', 'email' => 'not-an-email'])
        ->call('create')
        ->assertHasFormErrors(['email' => 'email']);
});

it('edits a supplier', function () {
    $supplier = Supplier::factory()->create();

    Livewire::test(EditSupplier::class, ['record' => $supplier->id])
        ->fillForm(['contact_name' => 'Dana Petrov', 'default_lead_time_days' => 14])
        ->call('save')
        ->assertNotified()
        ->assertHasNoFormErrors();

    assertDatabaseHas(Supplier::class, [
        'id' => $supplier->id,
        'contact_name' => 'Dana Petrov',
        'default_lead_time_days' => 14,
    ]);
});

it('searches suppliers by company name, contact and account reference', function () {
    $target = Supplier::factory()->create([
        'name' => 'Reef Pool Technologies',
        'contact_name' => 'Nadia Okafor',
        'account_reference' => 'REEF-2277',
    ]);

    $other = Supplier::factory()->create(['name' => 'Blue Horizon Chemicals']);

    Livewire::test(ListSuppliers::class)
        ->searchTable('Reef Pool')
        ->assertCanSeeTableRecords([$target])
        ->assertCanNotSeeTableRecords([$other])
        ->searchTable('REEF-2277')
        ->assertCanSeeTableRecords([$target])
        ->assertCanNotSeeTableRecords([$other]);
});

it('filters suppliers by active status and lead time', function () {
    $fast = Supplier::factory()->shortLeadTime()->create();
    $slow = Supplier::factory()->longLeadTime()->create();
    $closed = Supplier::factory()->inactive()->create();

    Livewire::test(ListSuppliers::class)
        ->filterTable('lead_time', 'short')
        ->assertCanSeeTableRecords([$fast])
        ->assertCanNotSeeTableRecords([$slow])
        ->filterTable('lead_time', 'long')
        ->assertCanSeeTableRecords([$slow])
        ->assertCanNotSeeTableRecords([$fast]);

    Livewire::test(ListSuppliers::class)
        ->filterTable('is_active', false)
        ->assertCanSeeTableRecords([$closed])
        ->assertCanNotSeeTableRecords([$fast, $slow]);
});

it('shows related products and purchase orders on the supplier page', function () {
    $supplier = Supplier::factory()->create();
    $product = Product::factory()->for($supplier, 'preferredSupplier')->create();
    $otherProduct = Product::factory()->create();
    $purchaseOrder = PurchaseOrder::factory()->for($supplier)->create();
    $otherPurchaseOrder = PurchaseOrder::factory()->create();

    Livewire::test(ProductsRelationManager::class, [
        'ownerRecord' => $supplier,
        'pageClass' => ViewSupplier::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords([$product])
        ->assertCanNotSeeTableRecords([$otherProduct]);

    Livewire::test(PurchaseOrdersRelationManager::class, [
        'ownerRecord' => $supplier,
        'pageClass' => ViewSupplier::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords([$purchaseOrder])
        ->assertCanNotSeeTableRecords([$otherPurchaseOrder]);
});

it('summarises trading history on the supplier view page', function () {
    $supplier = Supplier::factory()->create();
    Product::factory()->count(2)->for($supplier, 'preferredSupplier')->create();
    PurchaseOrder::factory()->for($supplier)->sent()->create(['total' => 1500.00]);
    PurchaseOrder::factory()->for($supplier)->cancelled()->create(['total' => 999.00]);

    Livewire::test(ViewSupplier::class, ['record' => $supplier->id])
        ->assertOk()
        ->assertSee('Trading summary')
        ->assertSee('$1,500.00');
});
