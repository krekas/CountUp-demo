<?php

namespace App\Filament\Resources\Products\Tables;

use App\Actions\Inventory\DetermineProductStockStatus;
use App\Enums\ProductStockStatus;
use App\Filament\Actions\RecordStockMovementAction;
use App\Filament\Exports\ProductExporter;
use App\Filament\Imports\ProductImporter;
use App\Models\Product;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ImportAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['category', 'preferredSupplier'])
                ->withIncomingStock())
            ->columns([
                ImageColumn::make('image_path')
                    ->label('')
                    ->disk('public')
                    ->circular()
                    ->defaultImageUrl(asset('images/product-placeholder.svg')),

                TextColumn::make('name')
                    ->searchable(['name', 'sku', 'barcode', 'brand', 'supplier_product_code'])
                    ->sortable()
                    ->description(fn (Product $record): ?string => $record->brand)
                    ->wrap(),

                TextColumn::make('sku')
                    ->label('SKU')
                    ->fontFamily('mono')
                    ->sortable()
                    ->copyable(),

                TextColumn::make('category.name')
                    ->label('Category')
                    ->badge()
                    ->color('gray')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('preferredSupplier.name')
                    ->label('Supplier')
                    ->placeholder('None')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('quantity_on_hand')
                    ->label('On hand')
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),

                // The stock status badge already says whether the balance is under the
                // minimum, so the number itself is available but out of the way.
                TextColumn::make('minimum_stock_level')
                    ->label('Minimum')
                    ->numeric()
                    ->sortable()
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('incoming_quantity')
                    ->label('Incoming')
                    ->alignEnd()
                    ->sortable()
                    ->color('info')
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? "+{$state}" : '—')
                    ->toggleable(),

                TextColumn::make('stock_status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Product $record): ProductStockStatus => app(DetermineProductStockStatus::class)(
                        $record,
                        $record->incomingQuantity(),
                    )),

                TextColumn::make('purchase_price')
                    ->label('Cost')
                    ->money('AUD')
                    ->sortable()
                    ->alignEnd(),

                TextColumn::make('storage_location')
                    ->label('Location')
                    ->placeholder('Not set')
                    ->toggleable(isToggledHiddenByDefault: true),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('category')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->multiple(),

                SelectFilter::make('preferred_supplier_id')
                    ->label('Supplier')
                    ->relationship('preferredSupplier', 'name')
                    ->searchable()
                    ->preload()
                    ->multiple(),

                SelectFilter::make('stock_condition')
                    ->label('Stock condition')
                    ->options([
                        'out_of_stock' => 'Out of stock',
                        'low_stock' => 'Low stock',
                        'needs_attention' => 'Low or out of stock',
                        'healthy' => 'Healthy',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'out_of_stock' => $query->outOfStock(),
                        'low_stock' => $query->atOrBelowMinimum()->where('quantity_on_hand', '>', 0),
                        'needs_attention' => $query->atOrBelowMinimum(),
                        'healthy' => $query->whereColumn('quantity_on_hand', '>', 'minimum_stock_level'),
                        default => $query,
                    }),

                TernaryFilter::make('is_active')
                    ->label('Active')
                    ->placeholder('All products'),

                TernaryFilter::make('discontinued')
                    ->label('Discontinued')
                    ->placeholder('All products')
                    ->trueLabel('Discontinued only')
                    ->falseLabel('Still stocked')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('discontinued_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('discontinued_at'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->headerActions([
                ImportAction::make()
                    ->importer(ProductImporter::class)
                    ->label('Import products')
                    ->modalDescription('Valid rows are imported and any rows that fail come back as a CSV you can fix and re-upload. A SKU that already exists is updated rather than duplicated.')
                    ->visible(fn (): bool => Auth::user()?->can('import', Product::class) ?? false),

                ExportAction::make()
                    ->exporter(ProductExporter::class)
                    ->label('Export')
                    // An export carries whatever filters are on the table, so the low stock
                    // filter produces a reorder list and no filter produces the catalogue.
                    ->visible(fn (): bool => Auth::user()?->can('export', Product::class) ?? false),
            ])
            ->recordActions([
                RecordStockMovementAction::make()
                    ->label('Adjust stock')
                    ->button()
                    ->outlined(),
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('printLabels')
                    ->label('Print shelf labels')
                    ->icon(Heroicon::QrCode)
                    ->color('gray')
                    ->deselectRecordsAfterCompletion()
                    ->openUrlInNewTab()
                    ->url(fn (Collection $records): string => route('products.labels', [
                        'products' => $records->pluck('id')->join(','),
                    ])),
            ])
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('No products found')
            ->emptyStateDescription('Add products, or clear the filters to see the whole catalogue.');
    }
}
