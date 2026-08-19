<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Models\Product;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * The everyday product form.
 *
 * `quantity_on_hand` is deliberately absent: stock only ever changes through a stock
 * movement, so the balance is shown here as read-only context and can never be typed
 * over. See the stock adjustment action for the supported way to change it.
 */
class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Product')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        TextInput::make('sku')
                            ->label('SKU')
                            ->required()
                            ->maxLength(255)
                            ->unique()
                            ->helperText('Your internal product code. Must be unique.'),

                        TextInput::make('barcode')
                            ->maxLength(255)
                            ->unique()
                            ->helperText('Optional, but must be unique when supplied.'),

                        TextInput::make('brand')
                            ->maxLength(255),

                        Select::make('category_id')
                            ->label('Category')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),

                        Textarea::make('description')
                            ->rows(3)
                            ->maxLength(2000)
                            ->columnSpanFull(),

                        FileUpload::make('image_path')
                            ->label('Image')
                            ->image()
                            ->disk('public')
                            ->directory('products')
                            ->visibility('public')
                            ->imageEditor()
                            ->maxSize(2048)
                            ->columnSpanFull(),
                    ]),

                Section::make('Supply')
                    ->description('Where this product is bought from, and what it costs.')
                    ->columns(2)
                    ->schema([
                        Select::make('preferred_supplier_id')
                            ->label('Preferred supplier')
                            ->relationship('preferredSupplier', 'name')
                            ->searchable()
                            ->preload()
                            ->helperText('Products without a supplier cannot be reordered automatically.'),

                        TextInput::make('supplier_product_code')
                            ->label('Supplier product code')
                            ->maxLength(255),

                        TextInput::make('purchase_price')
                            ->label('Purchase price')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->prefix('A$')
                            ->step('0.01'),

                        TextInput::make('selling_price')
                            ->label('Selling price')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('A$')
                            ->step('0.01'),
                    ]),

                Section::make('Stock settings')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('quantity_on_hand_display')
                            ->label('Quantity on hand')
                            ->state(fn (?Product $record): string => $record
                                ? $record->quantity_on_hand.' '.Str::plural($record->unit, $record->quantity_on_hand)
                                : 'Nothing yet')
                            ->helperText('Stock is changed by recording a stock movement, never by editing this form.')
                            ->hiddenOn('create'),

                        TextInput::make('minimum_stock_level')
                            ->label('Minimum level')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->helperText('The product is flagged as low stock at or below this level.'),

                        TextInput::make('default_reorder_quantity')
                            ->label('Default reorder quantity')
                            ->required()
                            ->numeric()
                            ->minValue(1)
                            ->default(1)
                            ->helperText('Suggested quantity when raising a purchase order.'),

                        TextInput::make('unit')
                            ->required()
                            ->maxLength(50)
                            ->default('item')
                            ->datalist(['item', 'unit', 'kg', 'litre', 'metre', 'pack']),

                        TextInput::make('storage_location')
                            ->label('Storage location')
                            ->maxLength(255)
                            ->placeholder('A-04-2'),
                    ]),

                Section::make('Availability')
                    ->columns(2)
                    ->schema([
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true)
                            ->helperText('Inactive products are hidden from day-to-day purchasing.'),

                        DateTimePicker::make('discontinued_at')
                            ->label('Discontinued on')
                            ->native(false)
                            ->displayFormat('d/m/Y H:i')
                            ->helperText('Set this to retire the product. Discontinued products keep their history.'),

                        TextEntry::make('discontinued_hint')
                            ->hiddenLabel()
                            ->state('This product is discontinued and will not be suggested for reordering.')
                            ->color('gray')
                            ->visible(fn (Get $get): bool => filled($get('discontinued_at')))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
