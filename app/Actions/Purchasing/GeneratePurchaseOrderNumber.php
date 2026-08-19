<?php

namespace App\Actions\Purchasing;

use App\Models\PurchaseOrder;
use Illuminate\Support\Facades\DB;

/**
 * Human-readable purchase order numbers, sequential within a calendar year: PO-2026-0001.
 *
 * Two people creating an order at the same moment must not be handed the same number.
 * The sequence is therefore read inside a transaction with the year's existing rows
 * locked, and `purchase_orders.po_number` carries a unique index as the final word: a
 * racing insert fails loudly rather than quietly duplicating a number.
 */
class GeneratePurchaseOrderNumber
{
    public function __invoke(?int $year = null): string
    {
        $year ??= (int) now()->year;

        return DB::transaction(function () use ($year): string {
            $prefix = "PO-{$year}-";

            $latest = PurchaseOrder::query()
                ->where('po_number', 'like', $prefix.'%')
                ->orderByDesc('po_number')
                ->lockForUpdate()
                ->value('po_number');

            $sequence = $latest === null
                ? 1
                : ((int) substr($latest, strlen($prefix))) + 1;

            return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
        });
    }
}
