<?php

namespace App\Filament\Resources\PurchaseOrders\Schemas;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderReceipt;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;

class PurchaseOrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Order')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('po_number')->label('PO number')->fontFamily('mono')->copyable(),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('supplier.name')->label('Supplier'),
                        TextEntry::make('supplier_reference')->label('Their reference')->placeholder('None'),
                        TextEntry::make('order_date')->label('Ordered')->date('d/m/Y'),
                        TextEntry::make('expected_delivery_date')
                            ->label(fn (PurchaseOrder $record): string => $record->isOverdue() ? 'Expected (overdue)' : 'Expected')
                            ->date('d/m/Y')
                            ->placeholder('Not given')
                            ->color(fn (PurchaseOrder $record): ?string => $record->isOverdue() ? 'danger' : null),
                        TextEntry::make('sent_at')->label('Sent')->dateTime('d/m/Y H:i')->placeholder('Not sent'),
                        TextEntry::make('received_at')->label('Received')->dateTime('d/m/Y H:i')->placeholder('Not received'),
                    ]),

                Section::make('Items')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->table([
                                RepeatableEntry\TableColumn::make('Product'),
                                RepeatableEntry\TableColumn::make('Ordered')->alignEnd(),
                                RepeatableEntry\TableColumn::make('Received')->alignEnd(),
                                RepeatableEntry\TableColumn::make('Outstanding')->alignEnd(),
                                RepeatableEntry\TableColumn::make('Unit cost')->alignEnd(),
                                RepeatableEntry\TableColumn::make('Line total')->alignEnd(),
                            ])
                            ->schema([
                                TextEntry::make('product.name')
                                    ->hiddenLabel()
                                    ->state(fn (PurchaseOrderItem $record): string => "{$record->product->name} ({$record->product->sku})"),
                                TextEntry::make('quantity_ordered')->hiddenLabel()->numeric()->alignEnd(),
                                TextEntry::make('quantity_received')->hiddenLabel()->numeric()->alignEnd(),
                                TextEntry::make('outstanding')
                                    ->hiddenLabel()
                                    ->alignEnd()
                                    ->state(fn (PurchaseOrderItem $record): int => $record->quantityRemaining())
                                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'success'),
                                TextEntry::make('unit_cost')->hiddenLabel()->money('AUD')->alignEnd(),
                                TextEntry::make('line_total')->hiddenLabel()->money('AUD')->alignEnd(),
                            ]),
                    ]),

                Section::make('Totals')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('subtotal')->money('AUD'),
                        TextEntry::make('tax')
                            ->label(fn (): string => 'GST ('.number_format((float) config('poolstock.tax_rate') * 100, 0).'%)')
                            ->money('AUD'),
                        TextEntry::make('total')->money('AUD')->weight(FontWeight::Bold)->size(TextSize::Large),
                    ]),

                Section::make('Deliveries')
                    ->description('Every delivery booked in against this order.')
                    ->visible(fn (PurchaseOrder $record): bool => $record->receipts()->exists())
                    ->schema([
                        RepeatableEntry::make('receipts')
                            ->hiddenLabel()
                            ->table([
                                RepeatableEntry\TableColumn::make('Received'),
                                RepeatableEntry\TableColumn::make('Reference'),
                                RepeatableEntry\TableColumn::make('Booked in by'),
                                RepeatableEntry\TableColumn::make('Units')->alignEnd(),
                                RepeatableEntry\TableColumn::make('Notes'),
                            ])
                            ->schema([
                                TextEntry::make('received_at')->hiddenLabel()->dateTime('d/m/Y H:i'),
                                TextEntry::make('reference')->hiddenLabel()->placeholder('None'),
                                TextEntry::make('receiver.name')->hiddenLabel(),
                                TextEntry::make('quantity')
                                    ->hiddenLabel()
                                    ->alignEnd()
                                    ->state(fn (PurchaseOrderReceipt $record): int => $record->totalQuantity()),
                                TextEntry::make('notes')->hiddenLabel()->placeholder('None'),
                            ]),
                    ]),

                Section::make('Notes')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('supplier_notes')->label('Notes for the supplier')->placeholder('None'),
                        TextEntry::make('internal_notes')->label('Internal notes')->placeholder('None'),
                    ]),
            ]);
    }
}
