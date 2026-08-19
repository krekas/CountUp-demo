<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Enums\StockMovementType;
use App\Filament\Actions\RecordStockMovementAction;
use App\Models\StockMovement;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The product's recent activity: what moved, when, who recorded it, and where the
 * balance landed. Read-only, like the rest of the audit trail.
 */
class StockMovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'stockMovements';

    protected static ?string $title = 'Stock activity';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['user', 'purchaseOrderItem.purchaseOrder']))
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('When')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('type')
                    ->badge()
                    ->sortable(),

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

                TextColumn::make('purchaseOrderItem.purchaseOrder.po_number')
                    ->label('Purchase order')
                    ->placeholder('—')
                    ->fontFamily('mono'),

                TextColumn::make('reference')
                    ->placeholder('None')
                    ->searchable(),

                TextColumn::make('user.name')
                    ->label('Recorded by')
                    ->placeholder('System'),

                TextColumn::make('notes')
                    ->placeholder('None')
                    ->wrap()
                    ->limit(60),
            ])
            ->defaultSort('occurred_at', 'desc')
            ->filters([
                SelectFilter::make('type')
                    ->label('Movement type')
                    ->options(StockMovementType::class)
                    ->multiple(),
            ])
            ->headerActions([
                RecordStockMovementAction::make()
                    ->product($this->getOwnerRecord()),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->emptyStateHeading('No stock movements recorded for this product yet');
    }
}
