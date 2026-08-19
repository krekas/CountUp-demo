<?php

use App\Actions\Inventory\AdjustProductStock;
use App\Enums\StockMovementType;
use App\Exceptions\StockAdjustmentException;
use App\Models\Product;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->adjust = app(AdjustProductStock::class);
    $this->user = User::factory()->inventoryManager()->create();
});

it('increases stock and records the movement', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 10]);

    $movement = ($this->adjust)(
        product: $product,
        user: $this->user,
        type: StockMovementType::ManualIncrease,
        quantity: 15,
    );

    expect($product->fresh()->quantity_on_hand)->toBe(25)
        ->and($movement->quantity)->toBe(15)
        ->and($movement->balance_after)->toBe(25)
        ->and($movement->type)->toBe(StockMovementType::ManualIncrease)
        ->and($movement->product_id)->toBe($product->id);
});

it('decreases stock for an outgoing movement whatever sign the caller passes', function (int $quantity) {
    $product = Product::factory()->create(['quantity_on_hand' => 10]);

    $movement = ($this->adjust)(
        product: $product,
        user: $this->user,
        type: StockMovementType::Sale,
        quantity: $quantity,
    );

    expect($product->fresh()->quantity_on_hand)->toBe(6)
        ->and($movement->quantity)->toBe(-4);
})->with([
    'positive input' => 4,
    'negative input' => -4,
]);

it('lets a correction move stock in either direction', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 10]);

    ($this->adjust)(
        product: $product,
        user: $this->user,
        type: StockMovementType::Correction,
        quantity: -3,
        notes: 'Shelf count found three fewer.',
    );

    expect($product->fresh()->quantity_on_hand)->toBe(7);

    ($this->adjust)(
        product: $product,
        user: $this->user,
        type: StockMovementType::Correction,
        quantity: 5,
        notes: 'Carton found in the back aisle.',
    );

    expect($product->fresh()->quantity_on_hand)->toBe(12);
});

it('always lands balance_after on the resulting product quantity', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 0]);

    foreach ([20, -5, 8, -3] as $quantity) {
        $movement = ($this->adjust)(
            product: $product,
            user: $this->user,
            type: $quantity > 0 ? StockMovementType::ManualIncrease : StockMovementType::Sale,
            quantity: $quantity,
        );

        expect($movement->balance_after)->toBe($product->fresh()->quantity_on_hand);
    }

    expect($product->fresh()->quantity_on_hand)->toBe(20);
});

it('refuses to take out more stock than there is', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 3]);

    expect(fn () => ($this->adjust)(
        product: $product,
        user: $this->user,
        type: StockMovementType::Sale,
        quantity: 4,
    ))->toThrow(StockAdjustmentException::class);

    expect($product->fresh()->quantity_on_hand)->toBe(3)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('refuses a zero quantity movement', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 5]);

    expect(fn () => ($this->adjust)(
        product: $product,
        user: $this->user,
        type: StockMovementType::ManualIncrease,
        quantity: 0,
    ))->toThrow(StockAdjustmentException::class, 'at least one unit');

    expect(StockMovement::query()->count())->toBe(0);
});

it('requires notes for high risk movement types', function (StockMovementType $type) {
    $product = Product::factory()->create(['quantity_on_hand' => 20]);

    expect(fn () => ($this->adjust)(
        product: $product,
        user: $this->user,
        type: $type,
        quantity: 2,
    ))->toThrow(StockAdjustmentException::class);

    expect(StockMovement::query()->count())->toBe(0)
        ->and($product->fresh()->quantity_on_hand)->toBe(20);

    $movement = ($this->adjust)(
        product: $product,
        user: $this->user,
        type: $type,
        quantity: 2,
        notes: 'Explained.',
    );

    expect($movement->notes)->toBe('Explained.');
})->with([
    StockMovementType::Correction,
    StockMovementType::Damaged,
    StockMovementType::ManualDecrease,
]);

it('does not require notes for everyday movements', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 10]);

    $movement = ($this->adjust)(
        product: $product,
        user: $this->user,
        type: StockMovementType::Sale,
        quantity: 2,
    );

    expect($movement->notes)->toBeNull()
        ->and($product->fresh()->quantity_on_hand)->toBe(8);
});

it('stores the user, reference, notes, occurrence date and purchase order item', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 0]);
    $item = PurchaseOrderItem::factory()->for($product)->create();
    $occurredAt = Carbon::parse('2026-06-01 09:15:00');

    $movement = ($this->adjust)(
        product: $product,
        user: $this->user,
        type: StockMovementType::PurchaseReceived,
        quantity: 12,
        reference: 'PO-2026-0004',
        notes: 'Delivered by courier.',
        purchaseOrderItem: $item,
        occurredAt: $occurredAt,
    );

    expect($movement->user_id)->toBe($this->user->id)
        ->and($movement->reference)->toBe('PO-2026-0004')
        ->and($movement->notes)->toBe('Delivered by courier.')
        ->and($movement->purchase_order_item_id)->toBe($item->id)
        ->and($movement->occurred_at->toDateTimeString())->toBe('2026-06-01 09:15:00')
        ->and($item->fresh()->stockMovements)->toHaveCount(1);
});

it('rolls the balance back when the movement cannot be written', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 10]);
    $missingItem = PurchaseOrderItem::factory()->create();
    $missingItemId = $missingItem->id;
    $missingItem->delete();

    $ghost = new PurchaseOrderItem;
    $ghost->id = $missingItemId;
    $ghost->exists = true;

    expect(fn () => ($this->adjust)(
        product: $product,
        user: $this->user,
        type: StockMovementType::ManualIncrease,
        quantity: 5,
        purchaseOrderItem: $ghost,
    ))->toThrow(QueryException::class);

    expect($product->fresh()->quantity_on_hand)->toBe(10)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('reads the balance from the database, not from a stale model', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 10]);

    // Somebody else sells five units while this request was holding an old copy.
    $stale = Product::query()->find($product->id);
    Product::query()->whereKey($product->id)->update(['quantity_on_hand' => 5]);

    $movement = ($this->adjust)(
        product: $stale,
        user: $this->user,
        type: StockMovementType::ManualIncrease,
        quantity: 3,
    );

    expect($movement->balance_after)->toBe(8)
        ->and($product->fresh()->quantity_on_hand)->toBe(8);
});

it('keeps repeated adjustments consistent', function () {
    $product = Product::factory()->create(['quantity_on_hand' => 0]);

    foreach (range(1, 10) as $i) {
        ($this->adjust)(
            product: $product,
            user: $this->user,
            type: StockMovementType::ManualIncrease,
            quantity: 3,
        );
    }

    $balances = StockMovement::query()->orderBy('id')->pluck('balance_after')->all();

    expect($balances)->toBe([3, 6, 9, 12, 15, 18, 21, 24, 27, 30])
        ->and($product->fresh()->quantity_on_hand)->toBe(30);
});
