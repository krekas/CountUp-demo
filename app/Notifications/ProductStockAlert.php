<?php

namespace App\Notifications;

use App\Enums\ProductStockStatus;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/**
 * Tells the office that a product has crossed a line it should not have: it has run low,
 * or run out entirely. Raised once per transition by `EvaluateProductStockAlert`, never
 * on every recount.
 */
class ProductStockAlert extends Notification
{
    public function __construct(
        public Product $product,
        public ProductStockStatus $status,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title($this->title())
            ->body($this->body())
            ->icon($this->status->getIcon())
            ->status($this->status === ProductStockStatus::OutOfStock ? 'danger' : 'warning')
            ->actions([
                Action::make('view')
                    ->label('View product')
                    ->url(ProductResource::getUrl('view', ['record' => $this->product]))
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }

    private function title(): string
    {
        return $this->status === ProductStockStatus::OutOfStock
            ? "Out of stock: {$this->product->name}"
            : "Low stock: {$this->product->name}";
    }

    private function body(): string
    {
        if ($this->status === ProductStockStatus::OutOfStock) {
            return sprintf(
                '%s has none left on the shelf, and nothing on order covers it.',
                $this->product->sku,
            );
        }

        return sprintf(
            '%s is down to %d %s, at or below its minimum of %d.',
            $this->product->sku,
            $this->product->quantity_on_hand,
            $this->product->unit,
            $this->product->minimum_stock_level,
        );
    }
}
