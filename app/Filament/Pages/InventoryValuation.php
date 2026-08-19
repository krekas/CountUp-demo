<?php

namespace App\Filament\Pages;

use App\Models\Product;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;
use Xplodman\CountUp\Tables\Columns\CountUpColumn;

/**
 * What the stock on the shelves is worth: the report the accountant asks for at the end of
 * the year, and the one the owner asks for when the warehouse looks too full.
 *
 * Value is `quantity on hand × purchase price`, at cost. Stock can never go negative, so
 * every line contributes nothing or something positive, and the column total is simply the
 * sum of the lines.
 */
class InventoryValuation extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Stock valuation';

    protected string $view = 'filament.pages.inventory-valuation';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Product::class) ?? false;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Quantity on hand at purchase price. Group by category, or narrow it down with the filters.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Product::query()
                ->with(['category'])
                ->addSelect(['*'])
                ->selectRaw('quantity_on_hand * purchase_price as stock_value'))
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
                    ->sortable(),

                CountUpColumn::make('quantity_on_hand')
                    ->label('On hand')
                    ->countUpDecimals(0)
                    ->countUpDuration(750)
                    ->sortable()
                    ->alignEnd()
                    ->summarize(Sum::make()->label('Total units')),

                CountUpColumn::make('purchase_price')
                    ->label('Unit cost')
                    ->countUpDecimals(2)
                    ->countUpPrefix('$')
                    ->countUpDuration(750)
                    ->sortable()
                    ->alignEnd(),

                CountUpColumn::make('stock_value')
                    ->label('Stock value')
                    ->countUpDecimals(2)
                    ->countUpPrefix('$')
                    ->countUpDuration(750)
                    ->sortable()
                    ->alignEnd()
                    ->weight(FontWeight::Bold)
                    ->summarize(
                        Sum::make()
                            ->label('Total value')
                            ->money('AUD')
                            ->using(fn (Builder $query): float => (float) $query->sum(
                                DB::raw('quantity_on_hand * purchase_price'),
                            )),
                    ),
            ])
            ->defaultSort('stock_value', 'desc')
            ->filters([
                SelectFilter::make('category_id')
                    ->label('Category')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->multiple(),

                TernaryFilter::make('is_active')
                    ->label('Active')
                    ->placeholder('All products')
                    ->default(true),

                TernaryFilter::make('has_stock')
                    ->label('Holding stock')
                    ->placeholder('All products')
                    ->trueLabel('Something on the shelf')
                    ->falseLabel('Nothing on the shelf')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('quantity_on_hand', '>', 0),
                        false: fn (Builder $query): Builder => $query->where('quantity_on_hand', '<=', 0),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('Nothing to value')
            ->emptyStateDescription('No products match these filters.');
    }
}
