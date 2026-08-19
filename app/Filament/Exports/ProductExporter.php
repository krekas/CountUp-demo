<?php

namespace App\Filament\Exports;

use App\Actions\Inventory\CalculateSuggestedReorderQuantity;
use App\Actions\Inventory\DetermineProductStockStatus;
use App\Models\Product;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;

/**
 * The catalogue, and what is on the shelves, as a spreadsheet.
 *
 * The same exporter serves the product list and the low stock list, because the columns the
 * office wants are the same in both cases: what it is, how much there is, how much is coming,
 * and how much to order. The rows differ only because the table it is run from differs, and an
 * export always follows the filters that were applied to that table.
 */
class ProductExporter extends Exporter
{
    protected static ?string $model = Product::class;

    /**
     * @return array<int, ExportColumn>
     */
    public static function getColumns(): array
    {
        return [
            ExportColumn::make('sku')->label('SKU'),
            ExportColumn::make('name'),
            ExportColumn::make('barcode'),
            ExportColumn::make('brand'),
            ExportColumn::make('category.name')->label('Category'),
            ExportColumn::make('preferredSupplier.name')->label('Preferred supplier'),
            ExportColumn::make('supplier_product_code')->label('Supplier product code'),
            ExportColumn::make('unit'),
            ExportColumn::make('storage_location')->label('Storage location'),
            ExportColumn::make('quantity_on_hand')->label('Quantity on hand'),
            ExportColumn::make('minimum_stock_level')->label('Minimum stock level'),
            ExportColumn::make('default_reorder_quantity')->label('Default reorder quantity'),

            ExportColumn::make('incoming_quantity')
                ->label('Incoming quantity')
                ->state(fn (Product $record): int => $record->incomingQuantity()),

            ExportColumn::make('suggested_reorder_quantity')
                ->label('Suggested reorder quantity')
                ->state(fn (Product $record): int => app(CalculateSuggestedReorderQuantity::class)(
                    $record,
                    $record->incomingQuantity(),
                )),

            ExportColumn::make('stock_status')
                ->label('Stock status')
                ->state(fn (Product $record): string => app(DetermineProductStockStatus::class)(
                    $record,
                    $record->incomingQuantity(),
                )->getLabel()),

            ExportColumn::make('purchase_price')
                ->label('Purchase price (AUD)')
                ->formatStateUsing(fn ($state): string => number_format((float) $state, 2, '.', '')),

            ExportColumn::make('selling_price')
                ->label('Selling price (AUD)')
                ->formatStateUsing(fn ($state): ?string => $state === null ? null : number_format((float) $state, 2, '.', '')),

            ExportColumn::make('stock_value')
                ->label('Stock value (AUD)')
                ->state(fn (Product $record): string => number_format(
                    $record->quantity_on_hand * (float) $record->purchase_price,
                    2,
                    '.',
                    '',
                )),

            ExportColumn::make('is_active')
                ->label('Active')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Yes' : 'No'),

            ExportColumn::make('discontinued_at')
                ->label('Discontinued on')
                ->formatStateUsing(fn ($state): ?string => $state?->format('d/m/Y')),
        ];
    }

    /**
     * Everything the columns need, in one query rather than one per row.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['category', 'preferredSupplier'])->withIncomingStock();
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your product export has completed and '.number_format($export->successful_rows).' '.str('row')->plural($export->successful_rows).' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.number_format($failedRowsCount).' '.str('row')->plural($failedRowsCount).' failed to export.';
        }

        return $body;
    }
}
