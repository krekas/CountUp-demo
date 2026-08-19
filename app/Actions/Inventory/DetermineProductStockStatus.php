<?php

namespace App\Actions\Inventory;

use App\Enums\ProductStockStatus;
use App\Models\Product;

/**
 * The single authority on what a product's stock status is.
 *
 * The rules are checked in this order:
 *
 * 1. Discontinued    - the product has been retired, its balance no longer matters.
 * 2. ReorderPending  - it is low or out of stock, but enough replenishment is already
 *                      on an open purchase order to bring it back above the minimum.
 * 3. OutOfStock      - nothing on the shelf.
 * 4. LowStock        - the balance has reached, or fallen below, the minimum level.
 * 5. Healthy         - anything else.
 *
 * `$incomingQuantity` is the outstanding quantity on purchase orders that still count
 * as incoming stock (sent and partially received). Callers that do not track incoming
 * stock may leave it at zero.
 */
class DetermineProductStockStatus
{
    public function __invoke(Product $product, int $incomingQuantity = 0): ProductStockStatus
    {
        if ($product->isDiscontinued()) {
            return ProductStockStatus::Discontinued;
        }

        $isBelowMinimum = $product->quantity_on_hand <= $product->minimum_stock_level;

        if (! $isBelowMinimum) {
            return ProductStockStatus::Healthy;
        }

        if ($incomingQuantity > 0 && $product->quantity_on_hand + $incomingQuantity > $product->minimum_stock_level) {
            return ProductStockStatus::ReorderPending;
        }

        if ($product->quantity_on_hand <= 0) {
            return ProductStockStatus::OutOfStock;
        }

        return ProductStockStatus::LowStock;
    }
}
