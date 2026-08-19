<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrder;

/**
 * Calls an order off.
 *
 * A draft can always be abandoned, and a sent order can be cancelled while the supplier
 * has not shipped anything. What cannot happen is cancelling an order that has already
 * delivered stock: those goods are on the shelf and their movements are in the audit
 * trail, and pretending the order never existed would leave that stock unexplained. Send
 * it back to the supplier instead, which is a movement of its own.
 */
class CancelPurchaseOrder
{
    public function __invoke(PurchaseOrder $purchaseOrder): PurchaseOrder
    {
        if (! in_array($purchaseOrder->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Sent], strict: true)) {
            throw PurchaseOrderException::invalidTransition($purchaseOrder, PurchaseOrderStatus::Cancelled);
        }

        if ($purchaseOrder->hasReceivedAnything()) {
            throw PurchaseOrderException::cannotCancelAfterDelivery($purchaseOrder);
        }

        $purchaseOrder->forceFill(['status' => PurchaseOrderStatus::Cancelled])->save();

        return $purchaseOrder;
    }
}
