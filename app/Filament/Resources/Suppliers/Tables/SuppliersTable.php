<?php

namespace App\Filament\Resources\Suppliers\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SuppliersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Company')
                    ->searchable()
                    ->sortable()
                    ->description(fn ($record): ?string => $record->contact_name)
                    ->color(fn ($record): ?string => $record->is_active ? null : 'gray'),

                TextColumn::make('email')
                    ->searchable()
                    ->copyable()
                    ->toggleable(),

                TextColumn::make('phone')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('state')
                    ->badge()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('account_reference')
                    ->label('Account')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('default_lead_time_days')
                    ->label('Lead time')
                    ->suffix(' days')
                    ->sortable()
                    ->placeholder('Not set'),

                TextColumn::make('products_count')
                    ->label('Products')
                    ->counts('products')
                    ->badge()
                    ->sortable(),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Active')
                    ->placeholder('All suppliers')
                    ->trueLabel('Active only')
                    ->falseLabel('Inactive only'),

                SelectFilter::make('lead_time')
                    ->label('Lead time')
                    ->options([
                        'short' => 'Short (up to 7 days)',
                        'medium' => 'Medium (8 to 21 days)',
                        'long' => 'Long (over 21 days)',
                        'unknown' => 'Not recorded',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'short' => $query->whereBetween('default_lead_time_days', [0, 7]),
                        'medium' => $query->whereBetween('default_lead_time_days', [8, 21]),
                        'long' => $query->where('default_lead_time_days', '>', 21),
                        'unknown' => $query->whereNull('default_lead_time_days'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('Suppliers with products or purchase orders cannot be deleted. Mark them inactive instead.'),
            ])
            ->emptyStateHeading('No suppliers yet')
            ->emptyStateDescription('Add the companies you buy pool equipment from.');
    }
}
