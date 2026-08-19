<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Actions\Purchasing\CalculatePurchaseOrderTotals;
use App\Filament\Actions\CancelPurchaseOrderAction;
use App\Filament\Actions\SendPurchaseOrderAction;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditPurchaseOrder extends EditRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            SendPurchaseOrderAction::make(),
            CancelPurchaseOrderAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        // Lines may have been added, removed or repriced: the totals are recalculated from
        // the items themselves rather than trusted from the form.
        app(CalculatePurchaseOrderTotals::class)($this->getRecord());
    }
}
