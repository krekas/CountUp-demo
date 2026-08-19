<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum UserRole: string implements HasColor, HasLabel
{
    case Administrator = 'administrator';
    case InventoryManager = 'inventory_manager';
    case OfficeStaff = 'office_staff';

    public function getLabel(): string
    {
        return match ($this) {
            self::Administrator => 'Administrator',
            self::InventoryManager => 'Inventory Manager',
            self::OfficeStaff => 'Office Staff',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Administrator => 'danger',
            self::InventoryManager => 'warning',
            self::OfficeStaff => 'gray',
        };
    }

    /**
     * Roles allowed to create, update and delete catalogue records.
     */
    public function managesCatalogue(): bool
    {
        return in_array($this, [self::Administrator, self::InventoryManager], strict: true);
    }

    /**
     * Roles allowed to move stock and receive deliveries.
     */
    public function managesInventory(): bool
    {
        return in_array($this, [self::Administrator, self::InventoryManager], strict: true);
    }

    /**
     * Roles allowed to take inventory data out of the system, or bring it in in bulk.
     *
     * Office staff can read everything in the application, because they answer the phone and
     * need to. Taking a spreadsheet of every cost price out of the building is a different
     * thing, and it belongs to the people who own the stock.
     */
    public function exchangesData(): bool
    {
        return in_array($this, [self::Administrator, self::InventoryManager], strict: true);
    }

    /**
     * Only administrators manage staff accounts, and so only administrators can grant the
     * administrator role.
     */
    public function managesUsers(): bool
    {
        return $this === self::Administrator;
    }
}
