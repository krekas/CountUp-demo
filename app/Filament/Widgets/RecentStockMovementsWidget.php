<?php

namespace App\Filament\Widgets;

use App\Enums\StockMovementType;
use App\Filament\Resources\StockMovements\StockMovementResource;
use App\Models\StockMovement;
use Filament\Actions\Action;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * What has moved lately: the last thing anyone wants is stock changing without anybody
 * noticing, so the newest movements sit on the dashboard.
 */
class RecentStockMovementsWidget extends BaseWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected static ?string $heading = 'Recent stock movements';

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', StockMovement::class) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => StockMovement::query()
                ->with(['product', 'user'])
                ->latest('occurred_at')
                ->latest('id'))
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('When')
                    ->dateTime('d/m/Y H:i'),

                TextColumn::make('product.name')
                    ->label('Product')
                    ->searchable()
                    ->description(fn (StockMovement $record): string => $record->product->sku)
                    ->wrap(),

                TextColumn::make('type')
                    ->badge(),

                TextColumn::make('quantity')
                    ->label('Change')
                    ->alignEnd()
                    ->weight(FontWeight::Bold)
                    ->color(fn (StockMovement $record): string => $record->isIncoming() ? 'success' : 'danger')
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '').$state),

                TextColumn::make('balance_after')
                    ->label('Balance')
                    ->numeric()
                    ->alignEnd(),

                TextColumn::make('user.name')
                    ->label('By')
                    ->placeholder('System'),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Movement type')
                    ->options(StockMovementType::class)
                    ->multiple(),
            ])
            ->headerActions([
                Action::make('openMovements')
                    ->label('Open the full history')
                    ->link()
                    ->url(StockMovementResource::getUrl()),
            ])
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('No stock has moved yet');
    }
}
