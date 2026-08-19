<?php

use App\Enums\StockMovementType;
use App\Filament\Actions\RecordStockMovementAction;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Resources\Products\RelationManagers\StockMovementsRelationManager;
use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

it('records a movement from the stock movement list', function () {
    $user = User::factory()->inventoryManager()->create();
    actingAs($user);

    $product = Product::factory()->create(['quantity_on_hand' => 10]);

    Livewire::test(ListStockMovements::class)
        ->callAction(RecordStockMovementAction::class, [
            'product_id' => $product->id,
            'type' => StockMovementType::ManualIncrease->value,
            'quantity' => 5,
            'reference' => 'Found in the back aisle',
        ])
        ->assertNotified();

    expect($product->fresh()->quantity_on_hand)->toBe(15);

    $movement = StockMovement::query()->sole();

    expect($movement->quantity)->toBe(5)
        ->and($movement->balance_after)->toBe(15)
        ->and($movement->user_id)->toBe($user->id)
        ->and($movement->reference)->toBe('Found in the back aisle');
});

it('records a movement against the product it was opened from', function () {
    actingAs(User::factory()->inventoryManager()->create());
    $product = Product::factory()->create(['quantity_on_hand' => 8]);

    Livewire::test(ViewProduct::class, ['record' => $product->id])
        ->callAction(RecordStockMovementAction::class, [
            'type' => StockMovementType::Sale->value,
            'quantity' => 3,
        ])
        ->assertNotified();

    expect($product->fresh()->quantity_on_hand)->toBe(5)
        ->and(StockMovement::query()->sole()->quantity)->toBe(-3);
});

it('validates the quantity', function (mixed $quantity, string $error) {
    actingAs(User::factory()->inventoryManager()->create());
    $product = Product::factory()->create(['quantity_on_hand' => 10]);

    Livewire::test(ListStockMovements::class)
        ->callAction(RecordStockMovementAction::class, [
            'product_id' => $product->id,
            'type' => StockMovementType::ManualIncrease->value,
            'quantity' => $quantity,
        ])
        ->assertHasFormErrors(['quantity' => $error]);

    expect(StockMovement::query()->count())->toBe(0)
        ->and($product->fresh()->quantity_on_hand)->toBe(10);
})->with([
    'zero is not a movement' => [0, 'min'],
    'negative quantities are entered as a decrease' => [-5, 'min'],
    'quantity is required' => [null, 'required'],
    'fractions of a unit make no sense' => [2.5, 'integer'],
]);

it('requires notes for a high risk movement type', function () {
    actingAs(User::factory()->inventoryManager()->create());
    $product = Product::factory()->create(['quantity_on_hand' => 10]);

    Livewire::test(ListStockMovements::class)
        ->callAction(RecordStockMovementAction::class, [
            'product_id' => $product->id,
            'type' => StockMovementType::Damaged->value,
            'quantity' => 2,
        ])
        ->assertHasFormErrors(['notes' => 'required']);

    expect($product->fresh()->quantity_on_hand)->toBe(10);
});

it('refuses to drive stock negative and says why', function () {
    actingAs(User::factory()->inventoryManager()->create());
    $product = Product::factory()->create(['quantity_on_hand' => 2]);

    Livewire::test(ListStockMovements::class)
        ->callAction(RecordStockMovementAction::class, [
            'product_id' => $product->id,
            'type' => StockMovementType::Sale->value,
            'quantity' => 5,
        ])
        ->assertNotified('Stock movement rejected');

    expect($product->fresh()->quantity_on_hand)->toBe(2)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('records a decreasing correction when the direction says so', function () {
    actingAs(User::factory()->inventoryManager()->create());
    $product = Product::factory()->create(['quantity_on_hand' => 10]);

    Livewire::test(ListStockMovements::class)
        ->callAction(RecordStockMovementAction::class, [
            'product_id' => $product->id,
            'type' => StockMovementType::Correction->value,
            'direction' => 'decrease',
            'quantity' => 4,
            'notes' => 'Stocktake found four fewer on the shelf.',
        ])
        ->assertNotified();

    expect($product->fresh()->quantity_on_hand)->toBe(6)
        ->and(StockMovement::query()->sole()->quantity)->toBe(-4);
});

it('hides the action from office staff', function () {
    actingAs(User::factory()->officeStaff()->create());
    Product::factory()->create();

    Livewire::test(ListStockMovements::class)
        ->assertActionHidden(RecordStockMovementAction::class);
});

it('refuses to even open the adjustment form for office staff', function () {
    actingAs(User::factory()->officeStaff()->create());
    $product = Product::factory()->create(['quantity_on_hand' => 10]);

    // Hidden actions are also disabled, so a forged mount request is dropped server-side
    // rather than merely hidden from the page.
    Livewire::test(ViewProduct::class, ['record' => $product->id])
        ->call('mountAction', 'recordStockMovement')
        ->assertActionNotMounted();

    expect($product->fresh()->quantity_on_hand)->toBe(10)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('shows the product activity on the product page, newest first', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['quantity_on_hand' => 20]);

    $oldest = StockMovement::factory()->for($product)->create(['occurred_at' => now()->subDays(10)]);
    $newest = StockMovement::factory()->for($product)->create(['occurred_at' => now()->subDay()]);
    $otherProduct = StockMovement::factory()->create();

    Livewire::test(StockMovementsRelationManager::class, [
        'ownerRecord' => $product,
        'pageClass' => ViewProduct::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords([$newest, $oldest], inOrder: true)
        ->assertCanNotSeeTableRecords([$otherProduct]);
});

it('records a movement straight from the product activity table', function () {
    actingAs(User::factory()->inventoryManager()->create());
    $product = Product::factory()->create(['quantity_on_hand' => 4]);

    Livewire::test(StockMovementsRelationManager::class, [
        'ownerRecord' => $product,
        'pageClass' => ViewProduct::class,
    ])
        ->callAction(TestAction::make(RecordStockMovementAction::class)->table(), [
            'type' => StockMovementType::CustomerReturn->value,
            'quantity' => 2,
        ])
        ->assertNotified();

    expect($product->fresh()->quantity_on_hand)->toBe(6);
});
