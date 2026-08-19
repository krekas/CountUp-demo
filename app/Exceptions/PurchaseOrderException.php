<?php

namespace App\Exceptions;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use RuntimeException;

class PurchaseOrderException extends RuntimeException
{
    public static function invalidTransition(PurchaseOrder $purchaseOrder, PurchaseOrderStatus $to): self
    {
        return new self(sprintf(
            '%s is %s, and cannot be marked %s.',
            $purchaseOrder->po_number,
            $purchaseOrder->status->getLabel(),
            $to->getLabel(),
        ));
    }

    public static function cannotSendWithoutItems(PurchaseOrder $purchaseOrder): self
    {
        return new self("{$purchaseOrder->po_number} has no items on it, so there is nothing to order.");
    }

    public static function cannotCancelAfterDelivery(PurchaseOrder $purchaseOrder): self
    {
        return new self(sprintf(
            '%s has already had stock delivered against it. Cancelling would leave that stock unexplained: return it to the supplier instead.',
            $purchaseOrder->po_number,
        ));
    }

    public static function cannotReceive(PurchaseOrder $purchaseOrder): self
    {
        return new self(sprintf(
            '%s is %s, so no delivery can be booked in against it. Only sent and partially received orders can take a delivery.',
            $purchaseOrder->po_number,
            $purchaseOrder->status->getLabel(),
        ));
    }

    public static function nothingReceived(): self
    {
        return new self('A delivery has to contain something. Enter the quantity of at least one product that arrived.');
    }

    public static function negativeQuantityReceived(PurchaseOrderItem $item): self
    {
        return new self(sprintf(
            'A negative quantity of %s cannot arrive. To take stock back off the shelf, record a movement against the product.',
            $item->product->name,
        ));
    }

    public static function receivedMoreThanOrdered(PurchaseOrderItem $item, int $quantity): self
    {
        return new self(sprintf(
            'Only %d of %s are still outstanding, but %d were entered. Order the extra separately rather than over-receiving this one.',
            $item->quantityRemaining(),
            $item->product->name,
            $quantity,
        ));
    }

    public static function itemNotOnOrder(PurchaseOrder $purchaseOrder, int $itemId): self
    {
        return new self("Line {$itemId} is not on {$purchaseOrder->po_number}, so nothing can be received against it.");
    }
}
