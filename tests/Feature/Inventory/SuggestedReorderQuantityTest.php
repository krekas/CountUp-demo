<?php

use App\Actions\Inventory\CalculateSuggestedReorderQuantity;
use App\Actions\Inventory\DetermineProductStockStatus;
use App\Enums\ProductStockStatus;
use App\Models\Product;

it('suggests nothing for a healthy product', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 50,
        'minimum_stock_level' => 10,
        'default_reorder_quantity' => 20,
    ]);

    expect(suggestionFor($product))->toBe(0);
});

it('suggests nothing for a discontinued product, however empty the shelf is', function () {
    $product = Product::factory()->discontinued()->create([
        'quantity_on_hand' => 0,
        'minimum_stock_level' => 10,
        'default_reorder_quantity' => 20,
    ]);

    expect(suggestionFor($product))->toBe(0);
});

it('falls back to the default reorder quantity when it more than covers the shortfall', function () {
    // Short by 4, but the supplier sells them in boxes of 20.
    $product = Product::factory()->create([
        'quantity_on_hand' => 6,
        'minimum_stock_level' => 10,
        'default_reorder_quantity' => 20,
    ]);

    expect(suggestionFor($product))->toBe(20);
});

it('orders enough to clear the minimum when the shortfall is bigger than the default', function () {
    // 2 on the shelf against a minimum of 40: it needs 39 to land one clear of the minimum,
    // and a default of 5 would leave it still low the moment it arrived.
    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 40,
        'default_reorder_quantity' => 5,
    ]);

    expect(suggestionFor($product))->toBe(39);
});

it('reduces the suggestion by the quantity already on its way', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 40,
        'default_reorder_quantity' => 5,
    ]);

    expect(suggestionFor($product))->toBe(39);

    placeOnOrder($product, quantityOrdered: 20);

    // Shortfall is now 41 - 2 - 20 = 19.
    expect(suggestionFor($product))->toBe(19);
});

it('suggests nothing when enough stock is already on order', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 40,
        'default_reorder_quantity' => 5,
    ]);

    placeOnOrder($product, quantityOrdered: 100);

    expect(suggestionFor($product))->toBe(0);
});

it('still suggests the default quantity for an out of stock product with no minimum level', function () {
    // Nothing on the shelf is a problem even when no minimum was ever configured.
    $product = Product::factory()->create([
        'quantity_on_hand' => 0,
        'minimum_stock_level' => 0,
        'default_reorder_quantity' => 12,
    ]);

    expect(suggestionFor($product))->toBe(12);
});

it('refills an empty shelf to just past the minimum', function () {
    $product = Product::factory()->create([
        'quantity_on_hand' => 0,
        'minimum_stock_level' => 25,
        'default_reorder_quantity' => 5,
    ]);

    expect(suggestionFor($product))->toBe(26);
});

it('always suggests enough to leave the product healthy once it lands', function (int $onHand, int $minimum, int $default) {
    $product = Product::factory()->create([
        'quantity_on_hand' => $onHand,
        'minimum_stock_level' => $minimum,
        'default_reorder_quantity' => $default,
    ]);

    $suggestion = suggestionFor($product);

    // Ordering the suggestion must not leave the product sitting on its reorder point,
    // or the delivery would arrive and immediately ask to be ordered again.
    $product->forceFill(['quantity_on_hand' => $onHand + $suggestion])->save();

    expect(statusOf($product))->toBe(ProductStockStatus::Healthy);
})->with([
    'short by a lot' => [2, 40, 5],
    'short by a little' => [9, 10, 3],
    'exactly on the minimum' => [10, 10, 4],
    'empty shelf' => [0, 25, 5],
    'empty shelf, no minimum set' => [0, 0, 12],
    'big default pack size' => [6, 10, 20],
]);

it('suggests a quantity exactly when the product needs attention', function (int $onHand, int $minimum, int $incoming) {
    $product = Product::factory()->create([
        'quantity_on_hand' => $onHand,
        'minimum_stock_level' => $minimum,
        'default_reorder_quantity' => 10,
    ]);

    if ($incoming > 0) {
        placeOnOrder($product, quantityOrdered: $incoming);
    }

    $loaded = Product::query()->withIncomingStock()->find($product->id);
    $status = app(DetermineProductStockStatus::class)($loaded, $loaded->incomingQuantity());
    $suggestion = app(CalculateSuggestedReorderQuantity::class)($loaded, $loaded->incomingQuantity());

    // The two calculations must never disagree about whether there is a problem.
    expect($suggestion > 0)->toBe($status->needsAttention());
})->with([
    'healthy' => [50, 10, 0],
    'low, nothing coming' => [5, 10, 0],
    'low, not enough coming' => [5, 10, 2],
    'low, plenty coming' => [5, 10, 30],
    'empty, nothing coming' => [0, 10, 0],
    'empty, plenty coming' => [0, 10, 30],
    'at the minimum' => [10, 10, 0],
]);
