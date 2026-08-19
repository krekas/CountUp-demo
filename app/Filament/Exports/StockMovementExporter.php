<?php

namespace App\Filament\Exports;

use App\Models\StockMovement;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;

/**
 * The audit trail, as a spreadsheet. Exported from the stock movement list, so it carries
 * whatever date range, product or movement type was filtered there.
 */
class StockMovementExporter extends Exporter
{
    protected static ?string $model = StockMovement::class;

    /**
     * @return array<int, ExportColumn>
     */
    public static function getColumns(): array
    {
        return [
            ExportColumn::make('occurred_at')
                ->label('Occurred')
                ->formatStateUsing(fn ($state): string => $state->format('d/m/Y H:i')),

            ExportColumn::make('product.sku')->label('SKU'),
            ExportColumn::make('product.name')->label('Product'),
            ExportColumn::make('product.category.name')->label('Category'),

            ExportColumn::make('type')
                ->label('Movement type')
                ->formatStateUsing(fn ($state): string => $state->getLabel()),

            ExportColumn::make('quantity')->label('Change'),
            ExportColumn::make('balance_after')->label('Balance after'),
            ExportColumn::make('reference'),
            ExportColumn::make('purchaseOrderItem.purchaseOrder.po_number')->label('Purchase order'),
            ExportColumn::make('user.name')->label('Recorded by'),
            ExportColumn::make('notes'),
        ];
    }

    /**
     * @param  Builder<StockMovement>  $query
     * @return Builder<StockMovement>
     */
    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with([
            'product.category',
            'user',
            'purchaseOrderItem.purchaseOrder',
        ]);
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return 'Your stock movement export has completed and '.number_format($export->successful_rows).' '.str('row')->plural($export->successful_rows).' exported.';
    }
}
