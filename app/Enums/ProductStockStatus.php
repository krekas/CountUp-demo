<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum ProductStockStatus: string implements HasColor, HasIcon, HasLabel
{
    case Healthy = 'healthy';
    case LowStock = 'low_stock';
    case OutOfStock = 'out_of_stock';
    case ReorderPending = 'reorder_pending';
    case Discontinued = 'discontinued';

    public function getLabel(): string
    {
        return match ($this) {
            self::Healthy => 'Healthy',
            self::LowStock => 'Low stock',
            self::OutOfStock => 'Out of stock',
            self::ReorderPending => 'Reorder pending',
            self::Discontinued => 'Discontinued',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Healthy => 'success',
            self::LowStock => 'warning',
            self::OutOfStock => 'danger',
            self::ReorderPending => 'info',
            self::Discontinued => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Healthy => Heroicon::CheckCircle,
            self::LowStock => Heroicon::ExclamationTriangle,
            self::OutOfStock => Heroicon::XCircle,
            self::ReorderPending => Heroicon::Truck,
            self::Discontinued => Heroicon::ArchiveBox,
        };
    }

    /**
     * Statuses that need a purchasing decision from the office.
     */
    public function needsAttention(): bool
    {
        return in_array($this, [self::LowStock, self::OutOfStock], strict: true);
    }
}
