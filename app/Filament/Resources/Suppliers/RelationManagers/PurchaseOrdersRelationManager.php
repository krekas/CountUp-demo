<?php

namespace App\Filament\Resources\Suppliers\RelationManagers;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Purchasing history with this supplier: what is still open, and what has landed.
 */
class PurchaseOrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'purchaseOrders';

    protected static ?string $title = 'Purchase orders';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('po_number')
            ->columns([
                TextColumn::make('po_number')
                    ->label('PO number')
                    ->searchable()
                    ->sortable()
                    ->fontFamily('mono'),

                TextColumn::make('status')
                    ->badge()
                    ->sortable(),

                TextColumn::make('order_date')
                    ->label('Ordered')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('expected_delivery_date')
                    ->label('Expected')
                    ->date('d/m/Y')
                    ->placeholder('Not set')
                    ->color(fn (PurchaseOrder $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->sortable(),

                TextColumn::make('received_at')
                    ->label('Received')
                    ->date('d/m/Y')
                    ->placeholder('Not yet')
                    ->sortable(),

                TextColumn::make('total')
                    ->money('AUD')
                    ->sortable(),
            ])
            ->defaultSort('order_date', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(PurchaseOrderStatus::class)
                    ->multiple(),
            ])
            ->emptyStateHeading('No purchase orders raised with this supplier yet');
    }
}
