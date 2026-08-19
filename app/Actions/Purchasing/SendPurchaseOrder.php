<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrder;

/**
 * Commits a draft to the supplier.
 *
 * This is the moment an order stops being a wish list and starts being a promise, which
 * is why it is also the moment its outstanding quantities begin counting as incoming
 * stock. Only a draft can be sent, and only if it actually has something on it: sending
 * an empty order to a supplier is a phone call nobody wants to make.
 */
class SendPurchaseOrder
{
    public function __construct(private CalculatePurchaseOrderTotals $calculateTotals) {}

    public function __invoke(PurchaseOrder $purchaseOrder): PurchaseOrder
    {
        if ($purchaseOrder->status !== PurchaseOrderStatus::Draft) {
            throw PurchaseOrderException::invalidTransition($purchaseOrder, PurchaseOrderStatus::Sent);
        }

        if ($purchaseOrder->items()->doesntExist()) {
            throw PurchaseOrderException::cannotSendWithoutItems($purchaseOrder);
        }

        // The supplier is about to be quoted these numbers, so make sure they are right.
        ($this->calculateTotals)($purchaseOrder);

        $purchaseOrder->forceFill([
            'status' => PurchaseOrderStatus::Sent,
            'sent_at' => now(),
        ])->save();

        return $purchaseOrder;
    }
}
