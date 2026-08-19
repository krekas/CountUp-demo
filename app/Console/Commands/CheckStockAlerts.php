<?php

namespace App\Console\Commands;

use App\Actions\Inventory\EvaluateProductStockAlert;
use App\Actions\Purchasing\NotifyOverduePurchaseOrders;
use App\Models\Product;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * The nightly sweep that keeps the office honest: anything that has quietly run low, run
 * out, or failed to turn up is reported once, on the morning it becomes true.
 *
 * Two things can put a product into trouble without any stock moving at all: somebody
 * raises its minimum level, or a supplier misses a delivery date. That is what this sweep
 * is for.
 */
#[Signature('poolstock:check-stock-alerts')]
#[Description('Raise alerts for products that have run low or out, and for purchase orders that are overdue')]
class CheckStockAlerts extends Command
{
    public function handle(
        EvaluateProductStockAlert $evaluateProductStockAlert,
        NotifyOverduePurchaseOrders $notifyOverduePurchaseOrders,
    ): int {
        $alerted = 0;

        Product::query()
            ->active()
            ->withIncomingStock()
            ->chunkById(200, function (Collection $products) use ($evaluateProductStockAlert, &$alerted): void {
                foreach ($products as $product) {
                    if ($evaluateProductStockAlert($product, $product->incomingQuantity())) {
                        $alerted++;
                    }
                }
            });

        $overdue = $notifyOverduePurchaseOrders();

        $this->info("Raised {$alerted} stock alert(s) and reported {$overdue} overdue purchase order(s).");

        return self::SUCCESS;
    }
}
