<?php

use App\Enums\StockMovementType;

it('knows which movements bring stock in', function () {
    expect(StockMovementType::PurchaseReceived->isIncoming())->toBeTrue()
        ->and(StockMovementType::CustomerReturn->isIncoming())->toBeTrue()
        ->and(StockMovementType::ManualIncrease->isIncoming())->toBeTrue()
        ->and(StockMovementType::Initial->isIncoming())->toBeTrue();
});

it('knows which movements take stock out', function () {
    expect(StockMovementType::Sale->isOutgoing())->toBeTrue()
        ->and(StockMovementType::Damaged->isOutgoing())->toBeTrue()
        ->and(StockMovementType::ManualDecrease->isOutgoing())->toBeTrue()
        ->and(StockMovementType::ReturnedToSupplier->isOutgoing())->toBeTrue();
});

it('lets a correction move stock in either direction', function () {
    expect(StockMovementType::Correction->isIncoming())->toBeFalse()
        ->and(StockMovementType::Correction->isOutgoing())->toBeFalse();
});

it('requires notes for the high risk movement types', function () {
    expect(StockMovementType::Correction->requiresNotes())->toBeTrue()
        ->and(StockMovementType::Damaged->requiresNotes())->toBeTrue()
        ->and(StockMovementType::ManualDecrease->requiresNotes())->toBeTrue()
        ->and(StockMovementType::Sale->requiresNotes())->toBeFalse()
        ->and(StockMovementType::ManualIncrease->requiresNotes())->toBeFalse();
});

it('hides system generated movements from the manual adjustment form', function () {
    $options = StockMovementType::optionsForManualAdjustment();

    expect($options)->not->toHaveKey(StockMovementType::PurchaseReceived->value)
        ->and($options)->toHaveKey(StockMovementType::Sale->value)
        ->and($options)->toHaveKey(StockMovementType::Correction->value);
});
