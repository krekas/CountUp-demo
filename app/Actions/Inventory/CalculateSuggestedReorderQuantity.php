<?php

namespace App\Actions\Inventory;

use App\Models\Product;

/**
 * How much of a product the office should put on the next purchase order.
 *
 * The rule, in order:
 *
 * 1. A discontinued product is never reordered.
 * 2. A product above its minimum level needs nothing.
 * 3. A product whose incoming stock already lifts it clear of the minimum needs nothing
 *    either: the replenishment has been ordered, it just has not landed yet.
 * 4. Otherwise order enough to clear the minimum, but never less than the product's
 *    default reorder quantity, which is how the supplier likes to sell it:
 *
 *        target    = minimum stock level + 1
 *        shortfall = target - quantity on hand - incoming quantity
 *        suggested = max(default reorder quantity, shortfall)
 *
 * The order aims one unit *past* the minimum rather than exactly at it, because the
 * minimum is a reorder point, not a destination: a balance sitting precisely on it is
 * still a product that needs reordering, so an order that only restored it to the
 * minimum would land and immediately ask to be placed again.
 *
 * That keeps two invariants with `DetermineProductStockStatus`:
 *
 * - The suggestion is greater than zero exactly when the status is `LowStock` or
 *   `OutOfStock`. `ReorderPending`, `Healthy` and `Discontinued` all suggest nothing.
 * - Ordering the suggested quantity, and receiving it, always leaves the product `Healthy`.
 *
 * A product with a zero minimum level and an empty shelf is still out of stock, so it
 * suggests its default reorder quantity rather than a shortfall of one.
 */
class CalculateSuggestedReorderQuantity
{
    public function __invoke(Product $product, ?int $incomingQuantity = null): int
    {
        if ($product->isDiscontinued()) {
            return 0;
        }

        $incomingQuantity ??= $product->incomingQuantity();

        $needsRestock = $product->quantity_on_hand <= $product->minimum_stock_level;

        if (! $needsRestock) {
            return 0;
        }

        $alreadyCovered = $product->quantity_on_hand + $incomingQuantity > $product->minimum_stock_level;

        if ($alreadyCovered) {
            return 0;
        }

        $target = $product->minimum_stock_level + 1;
        $shortfall = $target - $product->quantity_on_hand - $incomingQuantity;

        return max(0, $product->default_reorder_quantity, $shortfall);
    }
}
