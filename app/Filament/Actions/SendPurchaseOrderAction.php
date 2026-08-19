<?php

namespace App\Filament\Actions;

use App\Actions\Purchasing\SendPurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrder;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Marks a draft as sent to the supplier. The domain action has the final say on whether
 * the transition is legal, so hiding the button is a convenience, not the protection.
 */
class SendPurchaseOrderAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'send';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Mark as sent')
            ->icon(Heroicon::PaperAirplane)
            ->color('info')
            ->requiresConfirmation()
            ->modalHeading('Mark this order as sent?')
            ->modalDescription('The quantities on it will start counting as incoming stock, and the products on it will stop appearing as needing an order.')
            ->modalSubmitActionLabel('Mark as sent')
            ->visible(fn (PurchaseOrder $record): bool => $record->status === PurchaseOrderStatus::Draft
                && (Auth::user()?->can('update', $record) ?? false))
            ->action(function (PurchaseOrder $record): void {
                abort_unless(Auth::user()?->can('update', $record) ?? false, 403);

                try {
                    app(SendPurchaseOrder::class)($record);
                } catch (PurchaseOrderException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Could not send the order')
                        ->body($exception->getMessage())
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title("{$record->po_number} marked as sent")
                    ->body('Its quantities now count as incoming stock.')
                    ->send();
            });
    }
}
