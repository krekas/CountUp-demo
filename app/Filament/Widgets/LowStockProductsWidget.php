<?php

namespace App\Filament\Widgets;

use App\Actions\Inventory\CalculateSuggestedReorderQuantity;
use App\Filament\Pages\LowStock;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * What to order today. The worst-off products first, because that is the order the office
 * would work through them in.
 */
class LowStockProductsWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected static ?string $heading = 'Products that need ordering';

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', Product::class) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Product::query()
                ->needingReorder()
                ->withIncomingStock()
                ->with(['preferredSupplier'])
                ->orderBy('quantity_on_hand'))
            ->columns([
                TextColumn::make('name')
                    ->searchable(['name', 'sku'])
                    ->weight(FontWeight::Medium)
                    ->description(fn (Product $record): string => $record->sku)
                    ->wrap(),

                TextColumn::make('quantity_on_hand')
                    ->label('On hand')
                    ->numeric()
                    ->alignEnd()
                    ->weight(FontWeight::Bold)
                    ->color(fn (Product $record): string => $record->quantity_on_hand <= 0 ? 'danger' : 'warning'),

                TextColumn::make('minimum_stock_level')
                    ->label('Minimum')
                    ->numeric()
                    ->alignEnd(),

                TextColumn::make('incoming_quantity')
                    ->label('Incoming')
                    ->alignEnd()
                    ->color('info')
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? "+{$state}" : '—'),

                TextColumn::make('suggested_reorder_quantity')
                    ->label('Suggested order')
                    ->alignEnd()
                    ->weight(FontWeight::Bold)
                    ->color('primary')
                    ->state(fn (Product $record): int => app(CalculateSuggestedReorderQuantity::class)(
                        $record,
                        $record->incomingQuantity(),
                    )),

                TextColumn::make('preferredSupplier.name')
                    ->label('Supplier')
                    ->placeholder('No supplier')
                    ->color(fn (Product $record): ?string => $record->preferred_supplier_id === null ? 'danger' : null),
            ])
            ->headerActions([
                Action::make('openLowStock')
                    ->label('Open the low stock list')
                    ->link()
                    ->url(LowStock::getUrl()),
            ])
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('Nothing needs ordering')
            ->emptyStateDescription('Every product is above its minimum stock level.');
    }
}
