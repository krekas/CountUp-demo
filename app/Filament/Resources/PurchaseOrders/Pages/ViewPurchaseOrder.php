<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Actions\CancelPurchaseOrderAction;
use App\Filament\Actions\ReceiveDeliveryAction;
use App\Filament\Actions\SendPurchaseOrderAction;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewPurchaseOrder extends ViewRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print')
                ->icon(Heroicon::Printer)
                ->color('gray')
                ->url(fn (): string => route('purchase-orders.print', $this->getRecord()))
                ->openUrlInNewTab(),
            EditAction::make(),
            ReceiveDeliveryAction::make(),
            SendPurchaseOrderAction::make(),
            CancelPurchaseOrderAction::make(),
        ];
    }
}
