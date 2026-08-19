<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Actions\RecordStockMovementAction;
use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewProduct extends ViewRecord
{
    protected static string $resource = ProductResource::class;

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            RecordStockMovementAction::make(),
            EditAction::make(),
        ];
    }
}
