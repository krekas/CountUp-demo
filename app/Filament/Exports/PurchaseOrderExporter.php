<?php

namespace App\Filament\Exports;

use App\Models\PurchaseOrder;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;

/**
 * Purchase orders as a spreadsheet, carrying whatever status, supplier or date filters were
 * applied to the table it was run from: the open orders list and the overdue orders list are
 * the same export with different filters.
 */
class PurchaseOrderExporter extends Exporter
{
    protected static ?string $model = PurchaseOrder::class;

    /**
     * @return array<int, ExportColumn>
     */
    public static function getColumns(): array
    {
        return [
            ExportColumn::make('po_number')->label('PO number'),
            ExportColumn::make('supplier.name')->label('Supplier'),

            ExportColumn::make('status')
                ->formatStateUsing(fn ($state): string => $state->getLabel()),

            ExportColumn::make('order_date')
                ->label('Order date')
                ->formatStateUsing(fn ($state): string => $state->format('d/m/Y')),

            ExportColumn::make('expected_delivery_date')
                ->label('Expected delivery')
                ->formatStateUsing(fn ($state): ?string => $state?->format('d/m/Y')),

            ExportColumn::make('received_at')
                ->label('Received')
                ->formatStateUsing(fn ($state): ?string => $state?->format('d/m/Y H:i')),

            ExportColumn::make('is_overdue')
                ->label('Overdue')
                ->state(fn (PurchaseOrder $record): string => $record->isOverdue() ? 'Yes' : 'No'),

            ExportColumn::make('items_count')
                ->label('Lines')
                ->counts('items'),

            ExportColumn::make('outstanding_quantity')
                ->label('Outstanding units')
                ->state(fn (PurchaseOrder $record): int => $record->outstandingQuantity()),

            ExportColumn::make('subtotal')
                ->label('Subtotal (AUD)')
                ->formatStateUsing(fn ($state): string => number_format((float) $state, 2, '.', '')),

            ExportColumn::make('tax')
                ->label('GST (AUD)')
                ->formatStateUsing(fn ($state): string => number_format((float) $state, 2, '.', '')),

            ExportColumn::make('total')
                ->label('Total (AUD)')
                ->formatStateUsing(fn ($state): string => number_format((float) $state, 2, '.', '')),

            ExportColumn::make('supplier_reference')->label('Supplier reference'),
            ExportColumn::make('creator.name')->label('Raised by'),
        ];
    }

    /**
     * @param  Builder<PurchaseOrder>  $query
     * @return Builder<PurchaseOrder>
     */
    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['supplier', 'creator']);
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return 'Your purchase order export has completed and '.number_format($export->successful_rows).' '.str('row')->plural($export->successful_rows).' exported.';
    }
}
