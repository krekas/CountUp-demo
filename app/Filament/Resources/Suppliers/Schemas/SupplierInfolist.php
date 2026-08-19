<?php

namespace App\Filament\Resources\Suppliers\Schemas;

use App\Enums\PurchaseOrderStatus;
use App\Models\Supplier;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SupplierInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Contact details')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')->label('Company'),
                        TextEntry::make('contact_name')->label('Contact person')->placeholder('Not recorded'),
                        IconEntry::make('is_active')->label('Active')->boolean(),
                        TextEntry::make('email')->copyable()->placeholder('Not recorded'),
                        TextEntry::make('phone')->placeholder('Not recorded'),
                        TextEntry::make('full_address')->label('Address')->columnSpanFull(),
                    ]),

                Section::make('Purchasing defaults')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('account_reference')->label('Account reference')->placeholder('Not recorded'),
                        TextEntry::make('default_lead_time_days')->label('Lead time')->suffix(' days')->placeholder('Not recorded'),
                        TextEntry::make('notes')->placeholder('No notes')->columnSpanFull(),
                    ]),

                Section::make('Trading summary')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('active_products')
                            ->label('Active products')
                            ->state(fn (Supplier $record): int => $record->products()->active()->count()),

                        TextEntry::make('open_purchase_orders')
                            ->label('Open purchase orders')
                            ->state(fn (Supplier $record): int => $record->purchaseOrders()->open()->count()),

                        TextEntry::make('total_purchased_value')
                            ->label('Total purchased')
                            ->money('AUD')
                            ->helperText('Every order except cancelled ones.')
                            ->state(fn (Supplier $record): float => (float) $record->purchaseOrders()
                                ->where('status', '!=', PurchaseOrderStatus::Cancelled)
                                ->sum('total')),
                    ]),
            ]);
    }
}
