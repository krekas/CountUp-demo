<?php

namespace App\Actions\Inventory;

use App\Enums\ProductStockStatus;
use App\Models\Product;
use App\Models\User;
use App\Notifications\ProductStockAlert;
use Illuminate\Support\Facades\Notification;

/**
 * Decides whether a product's current condition is worth telling anyone about.
 *
 * An alert is raised on a *transition*, not on a state. `products.stock_alert_status`
 * remembers the condition the product was last announced in, so:
 *
 * - Falling to low stock alerts once, however many times the levels are recalculated.
 * - Sliding from low stock on to out of stock alerts again: it got worse, and that is news.
 * - Recovering (healthy, or replenishment now on order) clears the flag silently, which
 *   arms the alert again for the next genuine fall.
 *
 * The flag is written before the notification is sent, so a failure to notify cannot
 * leave the product armed to alert again on the very next run.
 */
class EvaluateProductStockAlert
{
    public function __construct(private DetermineProductStockStatus $determineStockStatus) {}

    /**
     * @return bool Whether an alert was raised.
     */
    public function __invoke(Product $product, ?int $incomingQuantity = null): bool
    {
        $incomingQuantity ??= $product->incomingQuantity();

        $status = ($this->determineStockStatus)($product, $incomingQuantity);

        if (! $status->needsAttention()) {
            $this->rememberAlertedStatus($product, null);

            return false;
        }

        if ($product->stock_alert_status === $status) {
            return false;
        }

        $this->rememberAlertedStatus($product, $status);

        Notification::send(
            User::query()->managingInventory()->get(),
            new ProductStockAlert($product, $status),
        );

        return true;
    }

    private function rememberAlertedStatus(Product $product, ?ProductStockStatus $status): void
    {
        if ($product->stock_alert_status === $status) {
            return;
        }

        // Alert state is bookkeeping, not something a form may set.
        $product->forceFill(['stock_alert_status' => $status])->save();
    }
}
