<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Actions\Purchasing\CalculatePurchaseOrderTotals;
use App\Actions\Purchasing\GeneratePurchaseOrderNumber;
use App\Enums\PurchaseOrderStatus;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Every order starts as a draft, numbered and owned by whoever raised it. None of those
 * three things are the user's to choose, so none of them are on the form.
 */
class CreatePurchaseOrder extends CreateRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Model {
            $data['po_number'] = app(GeneratePurchaseOrderNumber::class)();
            $data['status'] = PurchaseOrderStatus::Draft;
            $data['created_by'] = Auth::id();

            /** @var PurchaseOrder $purchaseOrder */
            $purchaseOrder = static::getModel()::create($data);

            return $purchaseOrder;
        });
    }

    protected function afterCreate(): void
    {
        // The items were saved by the repeater relationship, so the order can only be
        // totalled once they exist.
        app(CalculatePurchaseOrderTotals::class)($this->getRecord());
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
