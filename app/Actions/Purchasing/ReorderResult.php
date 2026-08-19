<?php

namespace App\Actions\Purchasing;

use App\Models\Product;
use App\Models\PurchaseOrder;
use Illuminate\Support\Collection;

/**
 * What a bulk reorder actually did, so the interface can tell the whole story: the
 * orders it raised, and the products it deliberately left out rather than silently
 * dropping.
 *
 * @property-read Collection<int, PurchaseOrder> $purchaseOrders
 * @property-read Collection<int, Product> $withoutSupplier
 * @property-read Collection<int, Product> $nothingToOrder
 */
readonly class ReorderResult
{
    /**
     * @param  Collection<int, PurchaseOrder>  $purchaseOrders  Draft orders that were created.
     * @param  Collection<int, Product>  $withoutSupplier  Products with no preferred supplier to order from.
     * @param  Collection<int, Product>  $nothingToOrder  Products that turned out not to need anything.
     */
    public function __construct(
        public Collection $purchaseOrders,
        public Collection $withoutSupplier,
        public Collection $nothingToOrder,
    ) {}

    public function createdAnything(): bool
    {
        return $this->purchaseOrders->isNotEmpty();
    }

    public function orderedLineCount(): int
    {
        return $this->purchaseOrders->sum(fn (PurchaseOrder $order): int => $order->items->count());
    }
}
