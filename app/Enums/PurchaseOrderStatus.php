<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum PurchaseOrderStatus: string implements HasColor, HasIcon, HasLabel
{
    case Draft = 'draft';
    case Sent = 'sent';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Sent => 'Sent',
            self::PartiallyReceived => 'Partially received',
            self::Received => 'Received',
            self::Cancelled => 'Cancelled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Sent => 'info',
            self::PartiallyReceived => 'warning',
            self::Received => 'success',
            self::Cancelled => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draft => Heroicon::PencilSquare,
            self::Sent => Heroicon::PaperAirplane,
            self::PartiallyReceived => Heroicon::Truck,
            self::Received => Heroicon::CheckCircle,
            self::Cancelled => Heroicon::XCircle,
        };
    }

    /**
     * Statuses whose outstanding quantities still count as incoming stock.
     */
    public function countsAsIncomingStock(): bool
    {
        return in_array($this, [self::Sent, self::PartiallyReceived], strict: true);
    }

    /**
     * An order that is still going through the purchasing workflow.
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::Draft, self::Sent, self::PartiallyReceived], strict: true);
    }

    /**
     * Orders that may still receive a delivery.
     */
    public function isReceivable(): bool
    {
        return in_array($this, [self::Sent, self::PartiallyReceived], strict: true);
    }

    /**
     * Orders whose items and supplier may still be edited.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Sent], strict: true);
    }

    /**
     * @return array<int, self>
     */
    public static function incomingStockStatuses(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $status): bool => $status->countsAsIncomingStock(),
        ));
    }
}
