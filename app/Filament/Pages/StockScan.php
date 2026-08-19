<?php

namespace App\Filament\Pages;

use App\Actions\Inventory\AdjustProductStock;
use App\Actions\Inventory\DetermineProductStockStatus;
use App\Actions\Inventory\FindProductByBarcode;
use App\Enums\ProductStockStatus;
use App\Enums\StockMovementType;
use App\Exceptions\StockAdjustmentException;
use App\Filament\Actions\RecordStockMovementAction;
use App\Models\Product;
use App\Models\StockMovement;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * The warehouse floor, on a phone.
 *
 * Somebody is standing in front of a shelf with a box in one hand. They scan it, see what
 * the system thinks is on the shelf, and put the difference right in two taps. That is the
 * whole page, and everything about it is shaped by being used one-handed: one big input
 * that keeps the focus, big buttons, and no navigating away between products.
 *
 * A handheld scanner is just a keyboard that types and presses enter, so the input needs no
 * special support to work with one. Typing a SKU by hand works too, for when the label has
 * worn off.
 *
 * The quick buttons are the two things people actually do at the shelf: found some, or took
 * some away. Anything more interesting (a correction, damaged stock, a customer return) goes
 * through the same full movement form the rest of the application uses, which is right here
 * on the page rather than somewhere else.
 */
class StockScan extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Scan';

    protected string $view = 'filament.pages.stock-scan';

    /**
     * What was scanned or typed. Bound to the input.
     */
    public string $code = '';

    /**
     * The product it resolved to, if it resolved to one.
     */
    public ?int $productId = null;

    /**
     * Only the roles that may move stock have any use for this page.
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->can('create', StockMovement::class) ?? false;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Scan a barcode, or type a barcode or SKU, to see what is on the shelf and put it right.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Barcode or SKU')
                    ->placeholder('Scan, or type and press enter')
                    ->autofocus()
                    ->autocomplete(false)
                    ->extraInputAttributes(['enterkeyhint' => 'search'])
                    ->helperText('A handheld scanner types the barcode and presses enter, so it just works.'),
            ]);
    }

    /**
     * Look the code up. An unknown code says so plainly and clears the box, ready for the
     * next scan: it never quietly leaves the previous product on screen, because the person
     * holding the box would adjust the wrong one.
     */
    public function lookUp(): void
    {
        $code = trim($this->code);

        $product = app(FindProductByBarcode::class)($code);

        if ($product === null) {
            $this->productId = null;
            $this->code = '';

            Notification::make()
                ->danger()
                ->title('No product with that code')
                ->body($code === ''
                    ? 'Scan a barcode, or type a barcode or SKU.'
                    : "Nothing in the catalogue has the barcode or SKU \"{$code}\".")
                ->send();

            return;
        }

        $this->productId = $product->getKey();
        $this->code = '';
    }

    public function getProduct(): ?Product
    {
        return $this->productId === null
            ? null
            : Product::query()->with(['category', 'preferredSupplier'])->find($this->productId);
    }

    public function getProductStatus(): ?ProductStockStatus
    {
        $product = $this->getProduct();

        if ($product === null) {
            return null;
        }

        return app(DetermineProductStockStatus::class)($product, $product->incomingQuantity());
    }

    public function receiveStockAction(): Action
    {
        return $this->quickAdjustment(
            name: 'receiveStock',
            label: 'Found stock',
            heading: 'Add stock to the shelf',
            description: 'For stock that is on the shelf but not in the system: a delivery booked in by hand, or a box found at the back.',
            type: StockMovementType::ManualIncrease,
            icon: Heroicon::Plus,
            color: 'success',
        );
    }

    public function removeStockAction(): Action
    {
        return $this->quickAdjustment(
            name: 'removeStock',
            label: 'Take stock',
            heading: 'Take stock off the shelf',
            description: 'For stock that has left without being sold. Say why: this is how a shrinking balance gets explained.',
            type: StockMovementType::ManualDecrease,
            icon: Heroicon::Minus,
            color: 'danger',
        );
    }

    /**
     * The full movement form, for the things the two quick buttons deliberately do not cover.
     */
    public function recordMovementAction(): Action
    {
        return RecordStockMovementAction::make()
            ->product($this->getProduct())
            ->label('Something else')
            ->icon(Heroicon::EllipsisHorizontal)
            ->color('gray')
            ->outlined()
            ->after(fn () => $this->dispatch('$refresh'));
    }

    private function quickAdjustment(
        string $name,
        string $label,
        string $heading,
        string $description,
        StockMovementType $type,
        Heroicon $icon,
        string $color,
    ): Action {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->size('lg')
            ->modalHeading($heading)
            ->modalDescription($description)
            ->modalSubmitActionLabel('Record it')
            ->visible(fn (): bool => $this->getProduct() !== null
                && (Auth::user()?->can('create', StockMovement::class) ?? false))
            ->schema([
                TextInput::make('quantity')
                    ->label('How many')
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->default(1)
                    ->autofocus(),

                TextInput::make('notes')
                    ->label('Reason')
                    ->maxLength(1000)
                    // The domain action requires notes for a manual decrease, so the form asks
                    // for them rather than letting the submission be rejected.
                    ->required($type->requiresNotes())
                    ->placeholder($type->requiresNotes() ? 'Damaged, used on a job, miscounted…' : 'Optional'),
            ])
            ->action(function (array $data) use ($type): void {
                $product = $this->getProduct();
                $user = Auth::user();

                abort_unless($user?->can('create', StockMovement::class) ?? false, 403);

                if ($product === null) {
                    return;
                }

                try {
                    $movement = app(AdjustProductStock::class)(
                        product: $product,
                        user: $user,
                        type: $type,
                        quantity: (int) $data['quantity'],
                        reference: 'Scanned at the shelf',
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
                    ->title('Stock updated')
                    ->body(sprintf(
                        '%s is now at %d %s.',
                        $product->name,
                        $movement->balance_after,
                        $product->unit,
                    ))
                    ->send();
            });
    }
}
