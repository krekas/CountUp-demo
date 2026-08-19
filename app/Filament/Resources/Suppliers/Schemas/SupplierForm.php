<?php

namespace App\Filament\Resources\Suppliers\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SupplierForm
{
    /**
     * @var array<string, string>
     */
    private const STATES = [
        'NSW' => 'New South Wales',
        'VIC' => 'Victoria',
        'QLD' => 'Queensland',
        'SA' => 'South Australia',
        'WA' => 'Western Australia',
        'TAS' => 'Tasmania',
        'NT' => 'Northern Territory',
        'ACT' => 'Australian Capital Territory',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Company')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Company name')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('account_reference')
                            ->label('Account reference')
                            ->maxLength(255)
                            ->helperText('Your account number with this supplier.'),

                        TextInput::make('contact_name')
                            ->label('Contact person')
                            ->maxLength(255),

                        TextInput::make('email')
                            ->email()
                            ->maxLength(255),

                        TextInput::make('phone')
                            ->tel()
                            ->maxLength(255),

                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true)
                            ->helperText('Inactive suppliers cannot be chosen for new purchase orders.'),
                    ]),

                Section::make('Address')
                    ->collapsible()
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('address_line_1')
                                ->label('Address line 1')
                                ->maxLength(255),

                            TextInput::make('address_line_2')
                                ->label('Address line 2')
                                ->maxLength(255),

                            TextInput::make('suburb')
                                ->maxLength(255),

                            Select::make('state')
                                ->options(self::STATES)
                                ->searchable(),

                            TextInput::make('postcode')
                                ->maxLength(4),

                            TextInput::make('country')
                                ->default('Australia')
                                ->maxLength(255),
                        ]),
                    ]),

                Section::make('Purchasing defaults')
                    ->columns(2)
                    ->schema([
                        TextInput::make('default_lead_time_days')
                            ->label('Lead time (days)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(365)
                            ->helperText('Typical days between sending an order and receiving it.'),

                        Textarea::make('notes')
                            ->rows(3)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
