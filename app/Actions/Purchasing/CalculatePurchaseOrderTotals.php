<?php

namespace App\Actions\Purchasing;

use App\Models\PurchaseOrder;

/**
 * The single authority on what a purchase order costs.
 *
 * Every line total, the subtotal, the tax and the grand total are worked out here and
 * nowhere else, so an order's arithmetic cannot disagree with itself. The tax rate comes
 * from `config('poolstock.tax_rate')` (Australian GST by default) rather than being
 * scattered through the codebase as a literal.
 *
 * Money is rounded to cents at each step, matching the decimal columns it is stored in.
 */
class CalculatePurchaseOrderTotals
{
    public function __invoke(PurchaseOrder $purchaseOrder): PurchaseOrder
    {
        $items = $purchaseOrder->relationLoaded('items')
            ? $purchaseOrder->items
            : $purchaseOrder->items()->get();

        $subtotal = $items->sum(
            fn ($item): float => $this->lineTotal((int) $item->quantity_ordered, (float) $item->unit_cost),
        );

        $subtotal = round($subtotal, 2);
        $tax = round($subtotal * $this->taxRate(), 2);

        $purchaseOrder->forceFill([
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => round($subtotal + $tax, 2),
        ])->save();

        return $purchaseOrder;
    }

    public function lineTotal(int $quantityOrdered, float $unitCost): float
    {
        return round($quantityOrdered * $unitCost, 2);
    }

    public function taxRate(): float
    {
        return (float) config('poolstock.tax_rate');
    }
}
