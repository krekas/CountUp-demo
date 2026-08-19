<?php

use App\Enums\PurchaseOrderStatus;

it('counts only sent and partially received orders as incoming stock', function () {
    expect(PurchaseOrderStatus::Sent->countsAsIncomingStock())->toBeTrue()
        ->and(PurchaseOrderStatus::PartiallyReceived->countsAsIncomingStock())->toBeTrue()
        ->and(PurchaseOrderStatus::Draft->countsAsIncomingStock())->toBeFalse()
        ->and(PurchaseOrderStatus::Received->countsAsIncomingStock())->toBeFalse()
        ->and(PurchaseOrderStatus::Cancelled->countsAsIncomingStock())->toBeFalse();

    expect(PurchaseOrderStatus::incomingStockStatuses())
        ->toBe([PurchaseOrderStatus::Sent, PurchaseOrderStatus::PartiallyReceived]);
});

it('treats draft, sent and partially received orders as open', function () {
    expect(PurchaseOrderStatus::Draft->isOpen())->toBeTrue()
        ->and(PurchaseOrderStatus::Sent->isOpen())->toBeTrue()
        ->and(PurchaseOrderStatus::PartiallyReceived->isOpen())->toBeTrue()
        ->and(PurchaseOrderStatus::Received->isOpen())->toBeFalse()
        ->and(PurchaseOrderStatus::Cancelled->isOpen())->toBeFalse();
});

it('only allows deliveries against sent and partially received orders', function () {
    expect(PurchaseOrderStatus::Sent->isReceivable())->toBeTrue()
        ->and(PurchaseOrderStatus::PartiallyReceived->isReceivable())->toBeTrue()
        ->and(PurchaseOrderStatus::Draft->isReceivable())->toBeFalse()
        ->and(PurchaseOrderStatus::Received->isReceivable())->toBeFalse()
        ->and(PurchaseOrderStatus::Cancelled->isReceivable())->toBeFalse();
});

it('locks editing once an order is completed or cancelled', function () {
    expect(PurchaseOrderStatus::Draft->isEditable())->toBeTrue()
        ->and(PurchaseOrderStatus::Sent->isEditable())->toBeTrue()
        ->and(PurchaseOrderStatus::Received->isEditable())->toBeFalse()
        ->and(PurchaseOrderStatus::Cancelled->isEditable())->toBeFalse();
});
