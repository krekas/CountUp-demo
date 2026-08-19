<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum StockMovementType: string implements HasColor, HasIcon, HasLabel
{
    case Initial = 'initial';
    case PurchaseReceived = 'purchase_received';
    case Sale = 'sale';
    case ManualIncrease = 'manual_increase';
    case ManualDecrease = 'manual_decrease';
    case Damaged = 'damaged';
    case CustomerReturn = 'customer_return';
    case ReturnedToSupplier = 'returned_to_supplier';
    case Correction = 'correction';

    public function getLabel(): string
    {
        return match ($this) {
            self::Initial => 'Initial stock',
            self::PurchaseReceived => 'Purchase received',
            self::Sale => 'Sale',
            self::ManualIncrease => 'Manual increase',
            self::ManualDecrease => 'Manual decrease',
            self::Damaged => 'Damaged',
            self::CustomerReturn => 'Customer return',
            self::ReturnedToSupplier => 'Returned to supplier',
            self::Correction => 'Correction',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Initial => 'gray',
            self::PurchaseReceived, self::CustomerReturn, self::ManualIncrease => 'success',
            self::Sale, self::ManualDecrease, self::ReturnedToSupplier => 'warning',
            self::Damaged => 'danger',
            self::Correction => 'info',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Initial => Heroicon::Flag,
            self::PurchaseReceived => Heroicon::Truck,
            self::Sale => Heroicon::ShoppingCart,
            self::ManualIncrease => Heroicon::ArrowUp,
            self::ManualDecrease => Heroicon::ArrowDown,
            self::Damaged => Heroicon::ExclamationTriangle,
            self::CustomerReturn => Heroicon::ArrowUturnLeft,
            self::ReturnedToSupplier => Heroicon::ArrowUturnRight,
            self::Correction => Heroicon::WrenchScrewdriver,
        };
    }

    /**
     * The natural direction of the movement.
     *
     * A `Correction` has no natural direction: the caller decides the sign.
     */
    public function direction(): StockMovementDirection
    {
        return match ($this) {
            self::Initial, self::PurchaseReceived, self::ManualIncrease, self::CustomerReturn => StockMovementDirection::Incoming,
            self::Sale, self::ManualDecrease, self::Damaged, self::ReturnedToSupplier => StockMovementDirection::Outgoing,
            self::Correction => StockMovementDirection::Either,
        };
    }

    public function isIncoming(): bool
    {
        return $this->direction() === StockMovementDirection::Incoming;
    }

    public function isOutgoing(): bool
    {
        return $this->direction() === StockMovementDirection::Outgoing;
    }

    /**
     * High-risk movements that must be explained by the operator.
     */
    public function requiresNotes(): bool
    {
        return in_array($this, [self::Correction, self::Damaged, self::ManualDecrease], strict: true);
    }

    /**
     * Movements that are only ever created by the system, never chosen by a user.
     */
    public function isSystemGenerated(): bool
    {
        return $this === self::PurchaseReceived;
    }

    /**
     * @return array<string, string>
     */
    public static function optionsForManualAdjustment(): array
    {
        return collect(self::cases())
            ->reject(fn (self $type): bool => $type->isSystemGenerated())
            ->mapWithKeys(fn (self $type): array => [$type->value => $type->getLabel()])
            ->all();
    }
}
