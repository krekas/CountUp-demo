<?php

namespace App\Filament\Pages\Tables;

use App\Actions\Inventory\CalculateSuggestedReorderQuantity;
use App\Actions\Inventory\DetermineProductStockStatus;
use App\Actions\Purchasing\CreatePurchaseOrdersFromReorderSelection;
use App\Actions\Purchasing\ReorderResult;
use App\Enums\ProductStockStatus;
use App\Filament\Exports\ProductExporter;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\Product;
use App\Models\PurchaseOrder;
use Filament\Actions\Action as NotificationAction;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class LowStockTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => self::baseQuery())
            ->columns([
                TextColumn::make('name')
                    ->searchable(['name', 'sku'])
                    ->sortable()
                    ->weight(FontWeight::Medium)
                    ->description(fn (Product $record): string => $record->sku)
                    ->wrap(),

                TextColumn::make('category.name')
                    ->label('Category')
                    ->badge()
                    ->color('gray')
                    ->toggleable(),

                TextColumn::make('preferredSupplier.name')
                    ->label('Supplier')
                    ->placeholder('No supplier')
                    ->color(fn (Product $record): ?string => $record->preferred_supplier_id === null ? 'danger' : null)
                    ->description(fn (Product $record): ?string => $record->preferred_supplier_id === null
                        ? 'Cannot be ordered'
                        : null),

                TextColumn::make('quantity_on_hand')
                    ->label('On hand')
                    ->numeric()
                    ->sortable()
                    ->alignEnd()
                    ->weight(FontWeight::Bold)
                    ->color(fn (Product $record): string => $record->quantity_on_hand <= 0 ? 'danger' : 'warning'),

                TextColumn::make('minimum_stock_level')
                    ->label('Minimum')
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),

                TextColumn::make('incoming_quantity')
                    ->label('Incoming')
                    ->numeric()
                    ->sortable()
                    ->alignEnd()
                    ->placeholder('—')
                    ->color('info')
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? "+{$state}" : '—'),

                TextColumn::make('expected_replenishment_date')
                    ->label('Expected')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('suggested_reorder_quantity')
                    ->label('Suggested order')
                    ->alignEnd()
                    ->weight(FontWeight::Bold)
                    ->state(fn (Product $record): int => self::suggestedQuantity($record))
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? (string) $state : '—')
                    ->color(fn (int $state): string => $state > 0 ? 'primary' : 'gray'),

                TextColumn::make('stock_status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Product $record): ProductStockStatus => self::status($record)),
            ])
            ->defaultSort('quantity_on_hand')
            ->filters([
                SelectFilter::make('preferred_supplier_id')
                    ->label('Supplier')
                    ->relationship('preferredSupplier', 'name')
                    ->searchable()
                    ->preload()
                    ->multiple(),

                SelectFilter::make('category_id')
                    ->label('Category')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->multiple(),

                SelectFilter::make('stock_status')
                    ->label('Status')
                    ->options([
                        ProductStockStatus::OutOfStock->value => ProductStockStatus::OutOfStock->getLabel(),
                        ProductStockStatus::LowStock->value => ProductStockStatus::LowStock->getLabel(),
                        ProductStockStatus::ReorderPending->value => ProductStockStatus::ReorderPending->getLabel(),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        ProductStockStatus::OutOfStock->value => $query->needingReorder()->where('quantity_on_hand', '<=', 0),
                        ProductStockStatus::LowStock->value => $query->needingReorder()->where('quantity_on_hand', '>', 0),
                        // Everything on this page is at or below its minimum, so whatever is
                        // not still needing an order has already been ordered.
                        ProductStockStatus::ReorderPending->value => $query->whereNotIn(
                            'products.id',
                            Product::query()->needingReorder()->select('products.id'),
                        ),
                        default => $query,
                    }),

                Filter::make('without_supplier')
                    ->label('No preferred supplier')
                    ->query(fn (Builder $query): Builder => $query->whereNull('preferred_supplier_id')),
            ])
            ->recordActions([
                EditAction::make()
                    ->url(fn (Product $record): string => ProductResource::getUrl('edit', ['record' => $record])),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(ProductExporter::class)
                    ->label('Export reorder list')
                    ->visible(fn (): bool => Auth::user()?->can('export', Product::class) ?? false),
            ])
            ->toolbarActions([
                self::createPurchaseOrdersAction(),
            ])
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading('Nothing needs ordering')
            ->emptyStateDescription('Every product is above its minimum stock level.');
    }

    /**
     * Everything at or below its minimum level, including the products whose replenishment
     * is already on its way: the office still wants to see those, so that it knows not to
     * order them a second time.
     *
     * @return Builder<Product>
     */
    public static function baseQuery(): Builder
    {
        return Product::query()
            ->active()
            ->atOrBelowMinimum()
            ->withIncomingStock()
            ->with(['category', 'preferredSupplier']);
    }

    /**
     * The subset that still needs a purchase order raised. Used for the navigation badge.
     *
     * @return Builder<Product>
     */
    public static function needsAttentionQuery(): Builder
    {
        return Product::query()->needingReorder();
    }

    private static function createPurchaseOrdersAction(): BulkAction
    {
        return BulkAction::make('createPurchaseOrders')
            ->label('Create purchase orders')
            ->icon(Heroicon::ShoppingCart)
            ->color('primary')
            ->modalHeading('Create draft purchase orders')
            ->modalDescription('The selected products will be grouped by their preferred supplier, and one draft order raised for each. Nothing is sent to a supplier until you send it.')
            ->modalSubmitActionLabel('Create drafts')
            ->visible(fn (): bool => Auth::user()?->can('create', PurchaseOrder::class) ?? false)
            ->action(function (Collection $records): void {
                $user = Auth::user();

                abort_unless($user?->can('create', PurchaseOrder::class) ?? false, 403);

                $result = app(CreatePurchaseOrdersFromReorderSelection::class)($records, $user);

                self::reportOutcome($result);
            })
            ->deselectRecordsAfterCompletion();
    }

    private static function reportOutcome(ReorderResult $result): void
    {
        if (! $result->createdAnything()) {
            Notification::make()
                ->warning()
                ->title('No purchase orders created')
                ->body(self::skippedSummary($result) ?? 'Nothing in the selection needed ordering.')
                ->send();

            return;
        }

        $orderCount = $result->purchaseOrders->count();

        Notification::make()
            ->success()
            ->title($orderCount === 1
                ? '1 draft purchase order created'
                : "{$orderCount} draft purchase orders created")
            ->body(collect([
                sprintf(
                    '%d product %s ordered across %s.',
                    $result->orderedLineCount(),
                    $result->orderedLineCount() === 1 ? 'line' : 'lines',
                    $result->purchaseOrders->pluck('po_number')->join(', ', ' and '),
                ),
                self::skippedSummary($result),
            ])->filter()->implode(' '))
            ->actions([
                NotificationAction::make('view')
                    ->label('View drafts')
                    ->url(PurchaseOrderResource::getUrl())
                    ->markAsRead(),
            ])
            ->send();
    }

    private static function skippedSummary(ReorderResult $result): ?string
    {
        $parts = [];

        if ($result->withoutSupplier->isNotEmpty()) {
            $parts[] = sprintf(
                '%d had no preferred supplier and %s left out (%s).',
                $result->withoutSupplier->count(),
                $result->withoutSupplier->count() === 1 ? 'was' : 'were',
                $result->withoutSupplier->pluck('sku')->join(', ', ' and '),
            );
        }

        if ($result->nothingToOrder->isNotEmpty()) {
            $parts[] = sprintf(
                '%d already had enough stock on order.',
                $result->nothingToOrder->count(),
            );
        }

        return $parts === [] ? null : implode(' ', $parts);
    }

    private static function status(Product $product): ProductStockStatus
    {
        return app(DetermineProductStockStatus::class)($product, $product->incomingQuantity());
    }

    private static function suggestedQuantity(Product $product): int
    {
        return app(CalculateSuggestedReorderQuantity::class)($product, $product->incomingQuantity());
    }
}
