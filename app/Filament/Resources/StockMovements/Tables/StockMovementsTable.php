<?php

namespace App\Filament\Resources\StockMovements\Tables;

use App\Enums\StockMovementType;
use App\Filament\Exports\StockMovementExporter;
use App\Models\Category;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Filament\Actions\ExportAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class StockMovementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'product',
                'user',
                'purchaseOrderItem.purchaseOrder',
            ]))
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('When')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('product.name')
                    ->label('Product')
                    ->searchable()
                    ->sortable()
                    ->description(fn (StockMovement $record): string => $record->product->sku)
                    ->wrap(),

                TextColumn::make('type')
                    ->badge()
                    ->sortable(),

                TextColumn::make('quantity')
                    ->label('Change')
                    ->alignEnd()
                    ->sortable()
                    ->weight(FontWeight::Bold)
                    ->color(fn (StockMovement $record): string => $record->isIncoming() ? 'success' : 'danger')
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '').$state),

                TextColumn::make('balance_after')
                    ->label('Balance')
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('user.name')
                    ->label('Recorded by')
                    ->placeholder('System')
                    ->toggleable(),

                TextColumn::make('reference')
                    ->placeholder('None')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('purchaseOrderItem.purchaseOrder.po_number')
                    ->label('Purchase order')
                    ->placeholder('—')
                    ->fontFamily('mono')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('notes')
                    ->placeholder('None')
                    ->wrap()
                    ->limit(60)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('occurred_at', 'desc')
            ->filters([
                SelectFilter::make('product_id')
                    ->label('Product')
                    ->relationship('product', 'name')
                    ->searchable()
                    ->preload()
                    ->multiple(),

                SelectFilter::make('category')
                    ->label('Category')
                    ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->multiple()
                    ->query(fn (Builder $query, array $data): Builder => filled($data['values'] ?? [])
                        ? $query->whereHas('product', fn (Builder $product) => $product->whereIn('category_id', $data['values']))
                        : $query),

                SelectFilter::make('supplier')
                    ->label('Supplier')
                    ->options(fn (): array => Supplier::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->multiple()
                    ->query(fn (Builder $query, array $data): Builder => filled($data['values'] ?? [])
                        ? $query->whereHas('product', fn (Builder $product) => $product->whereIn('preferred_supplier_id', $data['values']))
                        : $query),

                SelectFilter::make('type')
                    ->label('Movement type')
                    ->options(StockMovementType::class)
                    ->multiple(),

                SelectFilter::make('user_id')
                    ->label('Recorded by')
                    ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->multiple(),

                SelectFilter::make('direction')
                    ->label('Direction')
                    ->options([
                        'incoming' => 'Stock in',
                        'outgoing' => 'Stock out',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'incoming' => $query->incoming(),
                        'outgoing' => $query->outgoing(),
                        default => $query,
                    }),

                Filter::make('occurred_at')
                    ->schema([
                        DatePicker::make('from')->label('Occurred from')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('until')->label('Occurred until')->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('occurred_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('occurred_at', '<=', $date)))
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['from'] ?? null) {
                            $indicators[] = 'From '.Carbon::parse($data['from'])->format('d/m/Y');
                        }

                        if ($data['until'] ?? null) {
                            $indicators[] = 'Until '.Carbon::parse($data['until'])->format('d/m/Y');
                        }

                        return $indicators;
                    }),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(StockMovementExporter::class)
                    ->label('Export')
                    ->visible(fn (): bool => Auth::user()?->can('export', StockMovement::class) ?? false),
            ])
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('No stock movements yet')
            ->emptyStateDescription('Every change to a product balance is recorded here.');
    }
}
