<?php

namespace App\Notifications;

use App\Models\PurchaseOrder;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Notifications\Notification;

/**
 * Tells the office that a supplier has missed a delivery date and nobody has chased it.
 * Raised once per order: `purchase_orders.overdue_notified_at` stops it nagging daily.
 */
class PurchaseOrderOverdue extends Notification
{
    public function __construct(public PurchaseOrder $purchaseOrder) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $daysLate = (int) $this->purchaseOrder->expected_delivery_date->diffInDays(now());

        return FilamentNotification::make()
            ->title("Overdue delivery: {$this->purchaseOrder->po_number}")
            ->body(sprintf(
                '%s was expected on %s, %s ago, and is still %s.',
                $this->purchaseOrder->supplier->name,
                $this->purchaseOrder->expected_delivery_date->format('d/m/Y'),
                $daysLate === 1 ? '1 day' : "{$daysLate} days",
                $this->purchaseOrder->status->getLabel(),
            ))
            ->icon(Heroicon::ExclamationTriangle)
            ->warning()
            ->getDatabaseMessage();
    }
}
