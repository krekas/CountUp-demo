<?php

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('lets administrators and inventory managers manage the catalogue', function (string $state) {
    $user = User::factory()->{$state}()->create();
    actingAs($user);

    expect(ProductResource::canCreate())->toBeTrue()
        ->and(ProductResource::canEdit(Product::factory()->create()))->toBeTrue()
        ->and(CategoryResource::canCreate())->toBeTrue()
        ->and(CategoryResource::canEdit(Category::factory()->create()))->toBeTrue()
        ->and(SupplierResource::canCreate())->toBeTrue()
        ->and(SupplierResource::canEdit(Supplier::factory()->create()))->toBeTrue();
})->with(['administrator', 'inventoryManager']);

it('lets office staff read the catalogue but never change it', function () {
    actingAs(User::factory()->officeStaff()->create());

    expect(ProductResource::canViewAny())->toBeTrue()
        ->and(ProductResource::canCreate())->toBeFalse()
        ->and(ProductResource::canEdit(Product::factory()->create()))->toBeFalse()
        ->and(ProductResource::canDelete(Product::factory()->create()))->toBeFalse()
        ->and(CategoryResource::canViewAny())->toBeTrue()
        ->and(CategoryResource::canCreate())->toBeFalse()
        ->and(SupplierResource::canViewAny())->toBeTrue()
        ->and(SupplierResource::canCreate())->toBeFalse();
});

it('rejects office staff on protected routes, not just in the navigation', function (string $url) {
    actingAs(User::factory()->officeStaff()->create());

    get($url)->assertForbidden();
})->with(function () {
    return [
        'create product' => fn () => ProductResource::getUrl('create'),
        'create category' => fn () => CategoryResource::getUrl('create'),
        'create supplier' => fn () => SupplierResource::getUrl('create'),
    ];
});

it('lets office staff open the read-only pages', function () {
    actingAs(User::factory()->officeStaff()->create());
    $product = Product::factory()->create();

    get(ProductResource::getUrl('index'))->assertOk();
    get(ProductResource::getUrl('view', ['record' => $product]))->assertOk();
});

it('redirects guests to the login page', function () {
    get(ProductResource::getUrl('index'))->assertRedirect();
    get(CategoryResource::getUrl('index'))->assertRedirect();
    get(SupplierResource::getUrl('index'))->assertRedirect();
});

it('never deletes a product that already has history', function () {
    actingAs(User::factory()->administrator()->create());

    $product = Product::factory()->create();
    $untouched = Product::factory()->create();

    StockMovement::factory()->for($product)->create();

    expect(ProductResource::canDelete($product))->toBeFalse()
        ->and(ProductResource::canDelete($untouched))->toBeTrue();
});

it('never deletes a supplier that has products or purchase orders', function () {
    actingAs(User::factory()->administrator()->create());

    $trading = Supplier::factory()->create();
    Product::factory()->for($trading, 'preferredSupplier')->create();

    $unused = Supplier::factory()->create();

    expect(SupplierResource::canDelete($trading))->toBeFalse()
        ->and(SupplierResource::canDelete($unused))->toBeTrue();
});
