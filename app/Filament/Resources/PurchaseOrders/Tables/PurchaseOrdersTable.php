<?php

namespace App\Filament\Resources\PurchaseOrders\Tables;

use App\Enums\PurchaseOrderStatus;
use App\Filament\Actions\CancelPurchaseOrderAction;
use App\Filament\Actions\ReceiveDeliveryAction;
use App\Filament\Actions\SendPurchaseOrderAction;
use App\Filament\Exports\PurchaseOrderExporter;
use App\Models\PurchaseOrder;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class PurchaseOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['supplier', 'creator'])
                ->withCount('items'))
            ->columns([
                TextColumn::make('po_number')
                    ->label('PO number')
                    ->fontFamily('mono')
                    ->weight(FontWeight::Medium)
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                TextColumn::make('supplier.name')
                    ->label('Supplier')
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('status')
                    ->badge()
                    ->sortable(),

                TextColumn::make('order_date')
                    ->label('Ordered')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('expected_delivery_date')
                    ->label('Expected')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->sortable()
                    // An order that is late, and still able to arrive, is the whole point of
                    // this column.
                    ->color(fn (PurchaseOrder $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (PurchaseOrder $record): ?string => $record->isOverdue() ? 'Overdue' : null),

                TextColumn::make('items_count')
                    ->label('Lines')
                    ->alignEnd()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('total')
                    ->money('AUD')
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('creator.name')
                    ->label('Raised by')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('order_date', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(PurchaseOrderStatus::class)
                    ->multiple(),

                SelectFilter::make('supplier_id')
                    ->label('Supplier')
                    ->relationship('supplier', 'name')
                    ->searchable()
                    ->preload()
                    ->multiple(),

                Filter::make('open')
                    ->label('Open orders only')
                    ->query(fn (Builder $query): Builder => $query->open()),

                Filter::make('overdue')
                    ->label('Overdue')
                    ->query(fn (Builder $query): Builder => $query->overdue()),

                Filter::make('expected_delivery_date')
                    ->schema([
                        DatePicker::make('expected_from')->label('Expected from')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('expected_until')->label('Expected until')->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['expected_from'] ?? null, fn (Builder $query, $date) => $query->whereDate('expected_delivery_date', '>=', $date))
                        ->when($data['expected_until'] ?? null, fn (Builder $query, $date) => $query->whereDate('expected_delivery_date', '<=', $date)))
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['expected_from'] ?? null) {
                            $indicators[] = 'Expected from '.Carbon::parse($data['expected_from'])->format('d/m/Y');
                        }

                        if ($data['expected_until'] ?? null) {
                            $indicators[] = 'Expected until '.Carbon::parse($data['expected_until'])->format('d/m/Y');
                        }

                        return $indicators;
                    }),

                Filter::make('order_date')
                    ->schema([
                        DatePicker::make('ordered_from')->label('Ordered from')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('ordered_until')->label('Ordered until')->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['ordered_from'] ?? null, fn (Builder $query, $date) => $query->whereDate('order_date', '>=', $date))
                        ->when($data['ordered_until'] ?? null, fn (Builder $query, $date) => $query->whereDate('order_date', '<=', $date)))
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['ordered_from'] ?? null) {
                            $indicators[] = 'Ordered from '.Carbon::parse($data['ordered_from'])->format('d/m/Y');
                        }

                        if ($data['ordered_until'] ?? null) {
                            $indicators[] = 'Ordered until '.Carbon::parse($data['ordered_until'])->format('d/m/Y');
                        }

                        return $indicators;
                    }),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(PurchaseOrderExporter::class)
                    ->label('Export')
                    ->visible(fn (): bool => Auth::user()?->can('export', PurchaseOrder::class) ?? false),
            ])
            ->recordActions([
                ReceiveDeliveryAction::make()
                    ->button()
                    ->outlined(),
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    SendPurchaseOrderAction::make(),
                    CancelPurchaseOrderAction::make(),
                ]),
            ])
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('No purchase orders')
            ->emptyStateDescription('Raise one here, or from the low stock list.');
    }
}
