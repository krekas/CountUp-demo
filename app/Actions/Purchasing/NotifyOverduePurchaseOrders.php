<?php

namespace App\Actions\Purchasing;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\PurchaseOrderOverdue;
use Illuminate\Support\Facades\Notification;

/**
 * Chases up deliveries that never arrived.
 *
 * An order is overdue when it can still receive stock (sent, or partially received) and
 * its expected delivery date has passed. Each order is announced once: `overdue_notified_at`
 * is stamped as it goes out, so a supplier who is a month late is mentioned once, not thirty
 * times. Receiving or cancelling the order takes it out of scope entirely.
 */
class NotifyOverduePurchaseOrders
{
    /**
     * @return int The number of orders newly reported as overdue.
     */
    public function __invoke(): int
    {
        $overdue = PurchaseOrder::query()
            ->overdue()
            ->whereNull('overdue_notified_at')
            ->with('supplier')
            ->get();

        if ($overdue->isEmpty()) {
            return 0;
        }

        $recipients = User::query()->managingInventory()->get();

        foreach ($overdue as $purchaseOrder) {
            $purchaseOrder->forceFill(['overdue_notified_at' => now()])->save();

            Notification::send($recipients, new PurchaseOrderOverdue($purchaseOrder));
        }

        return $overdue->count();
    }
}
