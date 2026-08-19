<?php

namespace App\Filament\Widgets;

use App\Enums\PurchaseOrderStatus;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * What is supposed to turn up, soonest first, with the late ones at the top in red.
 */
class DeliveriesDueWidget extends BaseWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected static ?string $heading = 'Deliveries due';

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', PurchaseOrder::class) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => PurchaseOrder::query()
                ->incoming()
                ->with('supplier')
                // Orders with no promised date go last: there is nothing to chase them by.
                ->orderByRaw('expected_delivery_date is null')
                ->orderBy('expected_delivery_date'))
            ->columns([
                TextColumn::make('po_number')
                    ->label('PO number')
                    ->fontFamily('mono')
                    ->searchable()
                    ->weight(FontWeight::Medium),

                TextColumn::make('supplier.name')
                    ->label('Supplier')
                    ->searchable()
                    ->wrap(),

                TextColumn::make('expected_delivery_date')
                    ->label('Expected')
                    ->date('d/m/Y')
                    ->placeholder('Not given')
                    ->color(fn (PurchaseOrder $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (PurchaseOrder $record): ?string => $record->isOverdue() ? 'Overdue' : null),

                TextColumn::make('status')
                    ->badge(),

                TextColumn::make('outstanding')
                    ->label('Outstanding units')
                    ->alignEnd()
                    ->weight(FontWeight::Bold)
                    ->state(fn (PurchaseOrder $record): int => $record->outstandingQuantity()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        PurchaseOrderStatus::Sent->value => PurchaseOrderStatus::Sent->getLabel(),
                        PurchaseOrderStatus::PartiallyReceived->value => PurchaseOrderStatus::PartiallyReceived->getLabel(),
                    ]),
            ])
            ->recordUrl(fn (PurchaseOrder $record): string => PurchaseOrderResource::getUrl('view', ['record' => $record]))
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('Nothing on its way')
            ->emptyStateDescription('No sent orders are waiting to be delivered.');
    }
}
