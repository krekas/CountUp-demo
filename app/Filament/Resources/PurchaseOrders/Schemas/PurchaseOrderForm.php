<?php

namespace App\Filament\Resources\PurchaseOrders\Schemas;

use App\Actions\Purchasing\CalculatePurchaseOrderTotals;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

class PurchaseOrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Order')
                    ->columns(2)
                    ->schema([
                        Select::make('supplier_id')
                            ->label('Supplier')
                            ->relationship('supplier', 'name', fn ($query) => $query->active())
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->helperText('Inactive suppliers cannot be given new orders.')
                            ->afterStateUpdated(function (Set $set, Get $get, $state): void {
                                $supplier = Supplier::query()->find($state);

                                if ($supplier?->default_lead_time_days === null) {
                                    return;
                                }

                                $orderDate = Carbon::parse($get('order_date') ?? now());

                                $set('expected_delivery_date', $orderDate
                                    ->addDays($supplier->default_lead_time_days)
                                    ->toDateString());
                            }),

                        TextInput::make('supplier_reference')
                            ->label('Supplier reference')
                            ->maxLength(255)
                            ->helperText('Their quote or order number, if you have one.'),

                        DatePicker::make('order_date')
                            ->label('Order date')
                            ->required()
                            ->default(now())
                            ->native(false)
                            ->displayFormat('d/m/Y'),

                        DatePicker::make('expected_delivery_date')
                            ->label('Expected delivery')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->afterOrEqual('order_date')
                            ->helperText('Defaults to the supplier lead time when you pick a supplier.'),
                    ]),

                Section::make('Items')
                    ->description('What you are ordering. The unit cost starts from the product purchase price, and can be overridden if the supplier has quoted something else.')
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->relationship()
                            ->table([
                                TableColumn::make('Product')->width('40%'),
                                TableColumn::make('Quantity')->width('15%'),
                                TableColumn::make('Unit cost')->width('20%'),
                                TableColumn::make('Line total')->width('25%'),
                            ])
                            ->schema([
                                Select::make('product_id')
                                    ->hiddenLabel()
                                    ->required()
                                    ->searchable()
                                    ->preload()
                                    ->relationship('product', 'name')
                                    // One product, one line: the same thing ordered twice on
                                    // one order is a merge waiting to go wrong, and the
                                    // database rejects it anyway.
                                    ->distinct()
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, Get $get, $state): void {
                                        $product = Product::query()->find($state);

                                        if ($product === null) {
                                            return;
                                        }

                                        $set('unit_cost', (float) $product->purchase_price);
                                        self::recalculateLine($set, $get);
                                    }),

                                TextInput::make('quantity_ordered')
                                    ->hiddenLabel()
                                    ->required()
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->default(1)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateLine($set, $get)),

                                TextInput::make('unit_cost')
                                    ->hiddenLabel()
                                    ->required()
                                    ->numeric()
                                    ->minValue(0)
                                    ->prefix('$')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateLine($set, $get)),

                                TextInput::make('line_total')
                                    ->hiddenLabel()
                                    ->numeric()
                                    ->prefix('$')
                                    // Derived from the quantity and the unit cost, never typed.
                                    ->readOnly()
                                    ->dehydrated(),
                            ])
                            ->addActionLabel('Add a product')
                            ->reorderable(false)
                            ->minItems(1)
                            ->columnSpanFull(),
                    ]),

                Section::make('Notes')
                    ->columns(2)
                    ->collapsed(fn (?PurchaseOrder $record): bool => blank($record?->internal_notes) && blank($record?->supplier_notes))
                    ->schema([
                        Textarea::make('supplier_notes')
                            ->label('Notes for the supplier')
                            ->rows(3)
                            ->maxLength(1000)
                            ->helperText('Printed on the order.'),

                        Textarea::make('internal_notes')
                            ->label('Internal notes')
                            ->rows(3)
                            ->maxLength(1000)
                            ->helperText('Never shown to the supplier.'),
                    ]),
            ]);
    }

    /**
     * Keep the line total honest while the form is being filled in. The authoritative
     * arithmetic still runs server-side when the order is saved.
     */
    private static function recalculateLine(Set $set, Get $get): void
    {
        $set('line_total', app(CalculatePurchaseOrderTotals::class)->lineTotal(
            (int) $get('quantity_ordered'),
            (float) $get('unit_cost'),
        ));
    }
}
