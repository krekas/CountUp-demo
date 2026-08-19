<?php

use App\Enums\StockMovementType;
use App\Filament\Pages\StockScan;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('renders the scanning controls for somebody who may move stock', function () {
    actingAs(User::factory()->inventoryManager()->create());

    Livewire::test(StockScan::class)
        ->assertOk()
        ->assertSee('Barcode or SKU');
});

it('finds the product behind a scanned barcode', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $chlorine = Product::factory()->create([
        'name' => 'Chlorine Tablets 20kg',
        'barcode' => '9312345678907',
        'quantity_on_hand' => 14,
        'storage_location' => 'C-04-2',
    ]);
    Product::factory()->create(['barcode' => '9300000000009']);

    Livewire::test(StockScan::class)
        ->set('code', '9312345678907')
        ->call('lookUp')
        ->assertSet('productId', $chlorine->id)
        // The box is cleared, ready for the next scan.
        ->assertSet('code', '')
        ->assertSee('Chlorine Tablets 20kg')
        ->assertSee('C-04-2');
});

it('finds the product by SKU too, for when the label has worn off', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['sku' => 'CHL-TAB-20', 'barcode' => null]);

    Livewire::test(StockScan::class)
        ->set('code', 'CHL-TAB-20')
        ->call('lookUp')
        ->assertSet('productId', $product->id);
});

it('says plainly when a code matches nothing, and holds on to no product', function () {
    actingAs(User::factory()->inventoryManager()->create());

    Product::factory()->create(['barcode' => '9312345678907']);

    Livewire::test(StockScan::class)
        ->set('code', '0000000000000')
        ->call('lookUp')
        ->assertNotified('No product with that code')
        ->assertSet('productId', null)
        ->assertSet('code', '');
});

it('drops the previous product when the next scan fails, rather than leaving the wrong one on screen', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['barcode' => '9312345678907']);

    // Somebody standing at the shelf with a box would otherwise adjust the wrong product.
    Livewire::test(StockScan::class)
        ->set('code', '9312345678907')
        ->call('lookUp')
        ->assertSet('productId', $product->id)
        ->set('code', 'NOT-A-REAL-CODE')
        ->call('lookUp')
        ->assertSet('productId', null)
        ->assertNotified('No product with that code');
});

it('adds found stock to the shelf as a movement', function () {
    $user = User::factory()->inventoryManager()->create();
    actingAs($user);

    $product = Product::factory()->create(['barcode' => '9312345678907', 'quantity_on_hand' => 10]);

    Livewire::test(StockScan::class)
        ->set('code', '9312345678907')
        ->call('lookUp')
        ->callAction('receiveStock', ['quantity' => 4])
        ->assertNotified();

    $movement = StockMovement::query()->sole();

    expect($product->fresh()->quantity_on_hand)->toBe(14)
        ->and($movement->type)->toBe(StockMovementType::ManualIncrease)
        ->and($movement->quantity)->toBe(4)
        ->and($movement->balance_after)->toBe(14)
        ->and($movement->user_id)->toBe($user->id)
        ->and($movement->reference)->toBe('Scanned at the shelf');
});

it('takes stock off the shelf as a negative movement, once it has been explained', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['barcode' => '9312345678907', 'quantity_on_hand' => 10]);

    Livewire::test(StockScan::class)
        ->set('code', '9312345678907')
        ->call('lookUp')
        ->callAction('removeStock', ['quantity' => 3, 'notes' => 'Used on the Henderson job'])
        ->assertNotified();

    $movement = StockMovement::query()->sole();

    expect($product->fresh()->quantity_on_hand)->toBe(7)
        ->and($movement->type)->toBe(StockMovementType::ManualDecrease)
        ->and($movement->quantity)->toBe(-3)
        ->and($movement->notes)->toBe('Used on the Henderson job');
});

it('will not let stock be taken without a reason', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['barcode' => '9312345678907', 'quantity_on_hand' => 10]);

    Livewire::test(StockScan::class)
        ->set('code', '9312345678907')
        ->call('lookUp')
        ->callAction('removeStock', ['quantity' => 3])
        ->assertHasFormErrors(['notes' => 'required']);

    expect($product->fresh()->quantity_on_hand)->toBe(10)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('still refuses to drive stock negative from the shelf', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['barcode' => '9312345678907', 'quantity_on_hand' => 2]);

    Livewire::test(StockScan::class)
        ->set('code', '9312345678907')
        ->call('lookUp')
        ->callAction('removeStock', ['quantity' => 5, 'notes' => 'Miscounted'])
        ->assertNotified('Stock movement rejected');

    expect($product->fresh()->quantity_on_hand)->toBe(2)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('rejects a quantity of nothing', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['barcode' => '9312345678907', 'quantity_on_hand' => 10]);

    Livewire::test(StockScan::class)
        ->set('code', '9312345678907')
        ->call('lookUp')
        ->callAction('receiveStock', ['quantity' => 0])
        ->assertHasFormErrors(['quantity' => 'min']);

    expect($product->fresh()->quantity_on_hand)->toBe(10);
});

it('keeps office staff off the scanning page altogether', function () {
    actingAs(User::factory()->officeStaff()->create());

    expect(StockScan::canAccess())->toBeFalse();

    get(StockScan::getUrl())->assertForbidden();
});
