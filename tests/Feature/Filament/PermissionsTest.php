<?php

use App\Enums\PurchaseOrderStatus;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\StockMovements\StockMovementResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('lets every member of staff read the catalogue and the history', function (string $role) {
    actingAs(User::factory()->{$role}()->create());

    Product::factory()->create();
    Supplier::factory()->create();
    Category::factory()->create();
    StockMovement::factory()->create();
    PurchaseOrder::factory()->create();

    // Answering the phone means being able to look things up, whoever you are.
    get(ProductResource::getUrl())->assertOk();
    get(SupplierResource::getUrl())->assertOk();
    get(CategoryResource::getUrl())->assertOk();
    get(StockMovementResource::getUrl())->assertOk();
    get(PurchaseOrderResource::getUrl())->assertOk();
})->with(['administrator', 'inventoryManager', 'officeStaff']);

it('lets the roles that run the warehouse change the catalogue', function (string $role) {
    actingAs(User::factory()->{$role}()->create());

    get(ProductResource::getUrl('create'))->assertOk();
    get(SupplierResource::getUrl('create'))->assertOk();
    get(CategoryResource::getUrl('create'))->assertOk();
})->with(['administrator', 'inventoryManager']);

it('stops office staff changing anything, by route and not merely by hiding the button', function () {
    actingAs(User::factory()->officeStaff()->create());

    $product = Product::factory()->create();
    $supplier = Supplier::factory()->create();
    $category = Category::factory()->create();
    $order = PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::Draft]);

    get(ProductResource::getUrl('create'))->assertForbidden();
    get(ProductResource::getUrl('edit', ['record' => $product]))->assertForbidden();
    get(SupplierResource::getUrl('create'))->assertForbidden();
    get(SupplierResource::getUrl('edit', ['record' => $supplier]))->assertForbidden();
    get(CategoryResource::getUrl('create'))->assertForbidden();
    get(CategoryResource::getUrl('edit', ['record' => $category]))->assertForbidden();
    get(PurchaseOrderResource::getUrl('create'))->assertForbidden();
    get(PurchaseOrderResource::getUrl('edit', ['record' => $order]))->assertForbidden();
});

it('never lets anybody rewrite the stock history, not even an administrator', function (string $role) {
    $user = User::factory()->{$role}()->create();
    $movement = StockMovement::factory()->create();

    // A stock movement resource has no edit or delete page at all, and the policy refuses
    // both abilities outright: a mistake is corrected by recording a new movement.
    expect($user->can('update', $movement))->toBeFalse()
        ->and($user->can('delete', $movement))->toBeFalse()
        ->and(array_keys(StockMovementResource::getPages()))->toBe(['index']);
})->with(['administrator', 'inventoryManager', 'officeStaff']);

it('keeps staff accounts to the administrators', function () {
    actingAs(User::factory()->administrator()->create());

    get(UserResource::getUrl())->assertOk();
    get(UserResource::getUrl('create'))->assertOk();

    Livewire::test(ListUsers::class)->assertOk();
});

it('does not let an inventory manager promote anybody, including themselves', function () {
    $manager = User::factory()->inventoryManager()->create();
    actingAs($manager);

    $other = User::factory()->officeStaff()->create();

    expect($manager->can('viewAny', User::class))->toBeFalse()
        ->and($manager->can('create', User::class))->toBeFalse()
        ->and($manager->can('update', $other))->toBeFalse()
        ->and($manager->can('update', $manager))->toBeFalse();

    get(UserResource::getUrl())->assertForbidden();
    get(UserResource::getUrl('create'))->assertForbidden();
    get(UserResource::getUrl('edit', ['record' => $other]))->assertForbidden();
});

it('keeps office staff out of staff accounts entirely', function () {
    actingAs(User::factory()->officeStaff()->create());

    get(UserResource::getUrl())->assertForbidden();
});

it('does not let an administrator delete themselves and lock everybody out', function () {
    $administrator = User::factory()->administrator()->create();
    $colleague = User::factory()->administrator()->create();

    expect($administrator->can('delete', $administrator))->toBeFalse()
        ->and($administrator->can('delete', $colleague))->toBeTrue();
});

it('gives only the data-handling roles the import and the exports', function () {
    $administrator = User::factory()->administrator()->create();
    $manager = User::factory()->inventoryManager()->create();
    $officeStaff = User::factory()->officeStaff()->create();

    foreach ([$administrator, $manager] as $allowed) {
        expect($allowed->can('import', Product::class))->toBeTrue()
            ->and($allowed->can('export', Product::class))->toBeTrue()
            ->and($allowed->can('export', StockMovement::class))->toBeTrue()
            ->and($allowed->can('export', PurchaseOrder::class))->toBeTrue();
    }

    // Office staff may read every one of these in the application, but not take a
    // spreadsheet of them out of the building.
    expect($officeStaff->can('import', Product::class))->toBeFalse()
        ->and($officeStaff->can('export', Product::class))->toBeFalse()
        ->and($officeStaff->can('export', StockMovement::class))->toBeFalse()
        ->and($officeStaff->can('export', PurchaseOrder::class))->toBeFalse();
});

it('only lets the warehouse roles move stock or take a delivery', function () {
    $manager = User::factory()->inventoryManager()->create();
    $officeStaff = User::factory()->officeStaff()->create();

    $sent = PurchaseOrder::factory()->sent()->create();

    expect($manager->can('create', StockMovement::class))->toBeTrue()
        ->and($manager->can('receive', $sent))->toBeTrue()
        ->and($officeStaff->can('create', StockMovement::class))->toBeFalse()
        ->and($officeStaff->can('receive', $sent))->toBeFalse();
});

it('refuses a delivery against an order that cannot take one, whoever asks', function (PurchaseOrderStatus $status) {
    $administrator = User::factory()->administrator()->create();

    $order = PurchaseOrder::factory()->create(['status' => $status]);

    expect($administrator->can('receive', $order))->toBeFalse();
})->with([
    'draft' => [PurchaseOrderStatus::Draft],
    'received' => [PurchaseOrderStatus::Received],
    'cancelled' => [PurchaseOrderStatus::Cancelled],
]);

it('turns a finished purchase order read-only for everybody', function (PurchaseOrderStatus $status) {
    $administrator = User::factory()->administrator()->create();

    $order = PurchaseOrder::factory()->create(['status' => $status]);

    expect($administrator->can('update', $order))->toBeFalse();
})->with([
    'received' => [PurchaseOrderStatus::Received],
    'cancelled' => [PurchaseOrderStatus::Cancelled],
]);

it('keeps a guest out of the panel altogether', function () {
    get(ProductResource::getUrl())->assertRedirect();
    get(PurchaseOrderResource::getUrl())->assertRedirect();
    get(UserResource::getUrl())->assertRedirect();
});
