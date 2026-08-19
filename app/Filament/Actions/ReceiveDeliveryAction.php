<?php

namespace App\Filament\Actions;

use App\Actions\Purchasing\ReceivePurchaseOrderDelivery;
use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * "The van is here." The form lists every line still owed, pre-filled with the quantity
 * outstanding, because a delivery that arrives in full is the common case and should take
 * one click.
 *
 * The idempotency key is minted when the modal is opened and travels with the submission,
 * so a double-clicked button books the delivery in once. The domain action enforces every
 * rule again on the way through: the interface is a convenience, not the guard.
 */
class ReceiveDeliveryAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'receiveDelivery';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Receive delivery')
            ->icon(Heroicon::Truck)
            ->color('success')
            ->modalHeading('Receive delivery')
            ->modalDescription('Enter what actually turned up. Anything you leave at zero stays outstanding on the order.')
            ->modalSubmitActionLabel('Book it in')
            ->modalWidth(Width::TwoExtraLarge)
            ->visible(fn (PurchaseOrder $record): bool => Auth::user()?->can('receive', $record) ?? false)
            ->schema(fn (PurchaseOrder $record): array => $this->buildSchema($record))
            ->action(fn (array $data, PurchaseOrder $record) => $this->receive($data, $record));
    }

    /**
     * @return array<int, Component>
     */
    protected function buildSchema(PurchaseOrder $purchaseOrder): array
    {
        $outstanding = $purchaseOrder->items()
            ->with('product')
            ->get()
            ->filter(fn (PurchaseOrderItem $item): bool => ! $item->isFullyReceived());

        return [
            // Minted once, when the modal opens: resubmitting the same form reuses it, and
            // the delivery is only ever applied once.
            Hidden::make('idempotency_key')
                ->default(fn (): string => (string) Str::uuid()),

            Section::make('What arrived')
                ->schema(
                    $outstanding
                        ->map(fn (PurchaseOrderItem $item): Component => TextInput::make("quantities.{$item->id}")
                            ->label("{$item->product->name} ({$item->product->sku})")
                            ->helperText(sprintf(
                                'Ordered %d, already received %d, outstanding %d.',
                                $item->quantity_ordered,
                                $item->quantity_received,
                                $item->quantityRemaining(),
                            ))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue($item->quantityRemaining())
                            ->default($item->quantityRemaining())
                            ->required())
                        ->all(),
                ),

            TextInput::make('reference')
                ->label('Delivery reference')
                ->maxLength(255)
                ->placeholder('Docket number from the driver')
                ->helperText('Stored against every stock movement this delivery creates.'),

            Textarea::make('notes')
                ->rows(2)
                ->maxLength(1000)
                ->placeholder('Anything unusual about the delivery'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function receive(array $data, PurchaseOrder $purchaseOrder): void
    {
        $user = Auth::user();

        abort_unless($user?->can('receive', $purchaseOrder) ?? false, 403);

        /** @var array<int, int> $quantities */
        $quantities = collect($data['quantities'] ?? [])
            ->mapWithKeys(fn ($quantity, $itemId): array => [(int) $itemId => (int) $quantity])
            ->all();

        try {
            $receipt = app(ReceivePurchaseOrderDelivery::class)(
                purchaseOrder: $purchaseOrder,
                user: $user,
                quantitiesByItemId: $quantities,
                reference: $data['reference'] ?? null,
                notes: $data['notes'] ?? null,
                idempotencyKey: $data['idempotency_key'] ?? null,
            );
        } catch (PurchaseOrderException $exception) {
            Notification::make()
                ->danger()
                ->title('Delivery not booked in')
                ->body($exception->getMessage())
                ->send();

            return;
        }

        $purchaseOrder->refresh();

        Notification::make()
            ->success()
            ->title('Delivery booked in')
            ->body(sprintf(
                '%d %s received against %s, which is now %s.',
                $receipt->totalQuantity(),
                $receipt->totalQuantity() === 1 ? 'unit' : 'units',
                $purchaseOrder->po_number,
                $purchaseOrder->status->getLabel(),
            ))
            ->send();
    }
}
