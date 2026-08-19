<?php

namespace App\Filament\Actions;

use App\Actions\Inventory\AdjustProductStock;
use App\Enums\StockMovementType;
use App\Exceptions\StockAdjustmentException;
use App\Models\Product;
use App\Models\StockMovement;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * The quick "move some stock" form, reused from the stock movement list, the product
 * table and the product page.
 *
 * The form previews the resulting balance before anything is written, but the domain
 * action has the final say: no zero movements, notes on high-risk types, and never a
 * negative balance are all enforced again when it runs.
 */
class RecordStockMovementAction extends Action
{
    /**
     * The product to adjust, when the action already knows it (a product row, the product
     * page, or the product's activity table). Left null, the form asks for one.
     */
    protected ?Product $product = null;

    public static function getDefaultName(): ?string
    {
        return 'recordStockMovement';
    }

    public function product(?Product $product): static
    {
        $this->product = $product;

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Record stock movement')
            ->icon(Heroicon::ArrowsRightLeft)
            ->modalHeading('Record stock movement')
            ->modalDescription('Stock only ever changes by recording a movement, which is kept as a permanent audit record.')
            ->modalSubmitActionLabel('Record movement')
            ->visible(fn (): bool => Auth::user()?->can('create', StockMovement::class) ?? false)
            ->schema(fn (?Product $record): array => $this->buildSchema($this->product ?? $record))
            ->action(fn (array $data, ?Product $record) => $this->recordMovement($data, $this->product ?? $record));
    }

    /**
     * @return array<int, Component>
     */
    protected function buildSchema(?Product $product): array
    {
        return [
            Select::make('product_id')
                ->label('Product')
                ->required()
                ->live()
                ->default($product?->getKey())
                ->hidden($product !== null)
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => Product::query()
                    ->where(fn ($query) => $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('barcode', 'like', "%{$search}%"))
                    ->orderBy('name')
                    ->limit(50)
                    ->get()
                    ->mapWithKeys(fn (Product $result): array => [$result->id => "{$result->name} ({$result->sku})"])
                    ->all())
                ->getOptionLabelUsing(function ($value): ?string {
                    $result = Product::query()->find($value);

                    return $result ? "{$result->name} ({$result->sku})" : null;
                }),

            Select::make('type')
                ->label('Movement type')
                ->required()
                ->live()
                ->options(StockMovementType::optionsForManualAdjustment())
                ->afterStateUpdated(fn (Set $set) => $set('direction', 'increase'))
                ->helperText('Purchase receipts are recorded by receiving a delivery, not here.'),

            Radio::make('direction')
                ->label('Direction')
                ->options([
                    'increase' => 'Increase stock',
                    'decrease' => 'Decrease stock',
                ])
                ->default('increase')
                ->inline()
                ->live()
                ->required()
                ->visible(fn (Get $get): bool => self::typeFrom($get('type')) === StockMovementType::Correction)
                ->helperText('A correction can go either way.'),

            TextInput::make('quantity')
                ->label('Quantity')
                ->required()
                ->numeric()
                ->integer()
                ->minValue(1)
                ->live(onBlur: true),

            TextEntry::make('preview')
                ->label('Preview')
                ->state(fn (Get $get): string => self::preview($get, $product))
                ->color(fn (Get $get): string => self::previewIsValid($get, $product) ? 'success' : 'danger')
                ->columnSpanFull(),

            TextInput::make('reference')
                ->label('Reference')
                ->maxLength(255)
                ->placeholder('INV-10023, stocktake, delivery docket…'),

            Textarea::make('notes')
                ->rows(3)
                ->maxLength(1000)
                ->required(fn (Get $get): bool => self::typeFrom($get('type'))?->requiresNotes() ?? false)
                ->helperText(fn (Get $get): ?string => (self::typeFrom($get('type'))?->requiresNotes() ?? false)
                    ? 'Corrections, damages and manual decreases must be explained.'
                    : null),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function recordMovement(array $data, ?Product $product): void
    {
        $user = Auth::user();

        abort_unless($user?->can('create', StockMovement::class) ?? false, 403);

        $product ??= Product::query()->findOrFail($data['product_id']);
        $type = StockMovementType::from($data['type']);

        $quantity = (int) $data['quantity'];

        if ($type === StockMovementType::Correction && ($data['direction'] ?? 'increase') === 'decrease') {
            $quantity = -$quantity;
        }

        try {
            $movement = app(AdjustProductStock::class)(
                product: $product,
                user: $user,
                type: $type,
                quantity: $quantity,
                reference: $data['reference'] ?? null,
                notes: $data['notes'] ?? null,
            );
        } catch (StockAdjustmentException $exception) {
            Notification::make()
                ->danger()
                ->title('Stock movement rejected')
                ->body($exception->getMessage())
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Stock movement recorded')
            ->body(sprintf(
                '%s is now at %d %s.',
                $product->name,
                $movement->balance_after,
                $product->unit,
            ))
            ->send();
    }

    private static function typeFrom(mixed $value): ?StockMovementType
    {
        return filled($value) ? StockMovementType::tryFrom($value) : null;
    }

    private static function preview(Get $get, ?Product $product): string
    {
        $product = self::resolveProduct($get, $product);
        $change = self::change($get);

        if ($product === null) {
            return 'Choose a product to preview the resulting balance.';
        }

        if ($change === null) {
            return sprintf('%s currently holds %d %s.', $product->name, $product->quantity_on_hand, $product->unit);
        }

        return sprintf(
            'Current stock %d → %s%d → resulting stock %d',
            $product->quantity_on_hand,
            $change > 0 ? '+' : '',
            $change,
            $product->quantity_on_hand + $change,
        );
    }

    private static function previewIsValid(Get $get, ?Product $product): bool
    {
        $product = self::resolveProduct($get, $product);
        $change = self::change($get);

        if ($product === null || $change === null) {
            return true;
        }

        return $product->quantity_on_hand + $change >= 0;
    }

    private static function resolveProduct(Get $get, ?Product $product): ?Product
    {
        if ($product !== null) {
            return $product;
        }

        $productId = $get('product_id');

        return filled($productId) ? Product::query()->find($productId) : null;
    }

    /**
     * The signed change the current form state would apply, or null while it is incomplete.
     */
    private static function change(Get $get): ?int
    {
        $type = self::typeFrom($get('type'));
        $quantity = (int) $get('quantity');

        if ($type === null || $quantity <= 0) {
            return null;
        }

        if ($type === StockMovementType::Correction) {
            return $get('direction') === 'decrease' ? -$quantity : $quantity;
        }

        return $type->isOutgoing() ? -$quantity : $quantity;
    }
}
