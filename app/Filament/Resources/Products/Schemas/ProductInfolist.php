<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Actions\Inventory\DetermineProductStockStatus;
use App\Enums\ProductStockStatus;
use App\Models\Product;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Product')
                    ->columns(3)
                    ->schema([
                        ImageEntry::make('image_path')
                            ->label('Image')
                            ->disk('public')
                            ->height(120)
                            ->placeholder('No image'),

                        TextEntry::make('name')->columnSpan(2),

                        TextEntry::make('sku')->label('SKU')->fontFamily('mono')->copyable(),
                        TextEntry::make('barcode')->placeholder('Not recorded')->fontFamily('mono'),
                        TextEntry::make('brand')->placeholder('Not recorded'),

                        TextEntry::make('category.name')->label('Category')->badge()->color('gray'),
                        TextEntry::make('preferredSupplier.name')->label('Preferred supplier')->placeholder('None'),
                        TextEntry::make('supplier_product_code')->label('Supplier code')->placeholder('Not recorded'),

                        TextEntry::make('description')->placeholder('No description')->columnSpanFull(),
                    ]),

                Section::make('Stock')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('stock_status')
                            ->label('Status')
                            ->badge()
                            ->state(fn (Product $record): ProductStockStatus => app(DetermineProductStockStatus::class)($record)),

                        TextEntry::make('quantity_on_hand')
                            ->label('On hand')
                            ->numeric()
                            ->suffix(fn (Product $record): string => ' '.$record->unit),

                        TextEntry::make('minimum_stock_level')->label('Minimum level')->numeric(),
                        TextEntry::make('default_reorder_quantity')->label('Reorder quantity')->numeric(),
                        TextEntry::make('storage_location')->label('Storage location')->placeholder('Not set'),
                        TextEntry::make('purchase_price')->label('Purchase price')->money('AUD'),
                        TextEntry::make('selling_price')->label('Selling price')->money('AUD')->placeholder('Not set'),

                        IconEntry::make('is_active')->label('Active')->boolean(),
                    ]),

                Section::make('Availability')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('discontinued_at')
                            ->label('Discontinued on')
                            ->dateTime('d/m/Y H:i')
                            ->placeholder('Still stocked'),

                        TextEntry::make('updated_at')
                            ->label('Last updated')
                            ->dateTime('d/m/Y H:i'),
                    ]),
            ]);
    }
}
