<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * The paper version of an order: the thing that actually gets emailed to a supplier.
 *
 * It lives outside the panel because it needs a clean page with no navigation, but it is
 * protected by exactly the same policy as the order it prints, so a direct link to it
 * gives nobody access they did not already have.
 */
class PurchaseOrderPrintController extends Controller
{
    public function __invoke(PurchaseOrder $purchaseOrder): View
    {
        Gate::authorize('view', $purchaseOrder);

        $purchaseOrder->load(['supplier', 'items.product', 'creator']);

        return view('purchase-orders.print', [
            'purchaseOrder' => $purchaseOrder,
            'company' => config('poolstock.company'),
        ]);
    }
}
