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
                // Order by the numeric sequence, not lexically: once the sequence passes
                // 9999 the suffix grows a digit, and a plain string sort ranks
                // 'PO-2026-9999' above 'PO-2026-10000', handing 10000 out a second time.
                // Longest-first, then lexical, is the numeric order for a zero-padded
                // suffix of any width.
                ->orderByRaw('LENGTH(po_number) DESC, po_number DESC')
                ->lockForUpdate()
                ->value('po_number');

            $sequence = $latest === null
                ? 1
                : ((int) substr($latest, strlen($prefix))) + 1;

            return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
        });
    }
}
