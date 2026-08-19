<?php

namespace App\Filament\Actions;

use App\Actions\Purchasing\CancelPurchaseOrder;
use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrder;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Calls an order off. Only offered while nothing has been delivered against it: once stock
 * has landed, cancelling would orphan the movements that brought it in.
 */
class CancelPurchaseOrderAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'cancel';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Cancel order')
            ->icon(Heroicon::XCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Cancel this order?')
            ->modalDescription('The order stays on file for the audit trail, but stops counting as incoming stock. This cannot be undone.')
            ->modalSubmitActionLabel('Cancel the order')
            ->visible(fn (PurchaseOrder $record): bool => $record->status->isEditable()
                && ! $record->hasReceivedAnything()
                && (Auth::user()?->can('update', $record) ?? false))
            ->action(function (PurchaseOrder $record): void {
                abort_unless(Auth::user()?->can('update', $record) ?? false, 403);

                try {
                    app(CancelPurchaseOrder::class)($record);
                } catch (PurchaseOrderException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Could not cancel the order')
                        ->body($exception->getMessage())
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title("{$record->po_number} cancelled")
                    ->send();
            });
    }
}
