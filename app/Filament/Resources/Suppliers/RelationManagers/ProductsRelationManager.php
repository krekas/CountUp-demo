<?php

namespace App\Filament\Resources\Suppliers\RelationManagers;

use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * The products this supplier is the preferred source for. Read-only: products are
 * created and edited in the product resource, where the full form lives.
 */
class ProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    protected static ?string $title = 'Products supplied';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('sku')
                    ->label('SKU')
                    ->searchable()
                    ->fontFamily('mono'),

                TextColumn::make('supplier_product_code')
                    ->label('Supplier code')
                    ->searchable()
                    ->placeholder('Not recorded'),

                TextColumn::make('quantity_on_hand')
                    ->label('On hand')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('purchase_price')
                    ->label('Cost')
                    ->money('AUD')
                    ->sortable(),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Active')
                    ->placeholder('All products'),
            ])
            ->recordActions([
                ViewAction::make()
                    ->url(fn ($record): string => ProductResource::getUrl('view', ['record' => $record])),
            ])
            ->emptyStateHeading('No products sourced from this supplier');
    }
}
