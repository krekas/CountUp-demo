<?php

namespace App\Filament\Resources\StockMovements\Pages;

use App\Filament\Actions\RecordStockMovementAction;
use App\Filament\Resources\StockMovements\StockMovementResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListStockMovements extends ListRecords
{
    protected static string $resource = StockMovementResource::class;

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            RecordStockMovementAction::make(),
        ];
    }
}
