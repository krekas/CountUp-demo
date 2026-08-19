<?php

namespace App\Filament\Widgets;

use App\Actions\Reporting\InventoryStatistics;
use App\Enums\ProductStockStatus;
use App\Filament\Pages\LowStock;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\Product;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The state of the business in eight numbers.
 *
 * The ones that represent a problem are coloured and clickable, because a dashboard that
 * only reports is a dashboard nobody uses: every alarming number here leads straight to
 * the page where you can do something about it.
 */
class InventoryStatsOverview extends BaseWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', Product::class) ?? false;
    }

    protected function getStats(): array
    {
        $statistics = app(InventoryStatistics::class);

        $lowStock = $statistics->lowStockProducts();
        $outOfStock = $statistics->outOfStockProducts();
        $overdue = $statistics->overduePurchaseOrders();
        $expected = $statistics->deliveriesExpectedThisWeek();

        return [
            Stat::make('Active products', number_format($statistics->activeProducts()))
                ->description('In the catalogue and still stocked')
                ->icon(ProductStockStatus::Healthy->getIcon())
                ->color('gray'),

            Stat::make('Units on hand', number_format($statistics->totalQuantityOnHand()))
                ->description('Across every active product')
                ->color('gray'),

            Stat::make('Stock value', '$'.number_format($statistics->inventoryValue(), 2))
                ->description('At purchase price')
                ->color('gray'),

            Stat::make('Low stock', number_format($lowStock))
                ->description($lowStock > 0 ? 'Need ordering' : 'Nothing running low')
                ->icon(ProductStockStatus::LowStock->getIcon())
                ->color($lowStock > 0 ? 'warning' : 'success')
                ->url($lowStock > 0 ? LowStock::getUrl() : null),

            Stat::make('Out of stock', number_format($outOfStock))
                ->description($outOfStock > 0 ? 'Nothing on the shelf, nothing on order' : 'Nothing has run out')
                ->icon(ProductStockStatus::OutOfStock->getIcon())
                ->color($outOfStock > 0 ? 'danger' : 'success')
                ->url($outOfStock > 0 ? LowStock::getUrl() : null),

            Stat::make('Open orders', number_format($statistics->openPurchaseOrders()))
                ->description('Draft, sent or part-delivered')
                ->url(PurchaseOrderResource::getUrl()),

            Stat::make('Overdue orders', number_format($overdue))
                ->description($overdue > 0 ? 'Late, and worth a phone call' : 'Every order is on time')
                ->color($overdue > 0 ? 'danger' : 'success')
                ->url($overdue > 0 ? PurchaseOrderResource::getUrl(parameters: ['filters' => ['overdue' => ['isActive' => true]]]) : null),

            Stat::make('Due this week', number_format($expected))
                ->description($expected > 0 ? 'Deliveries expected' : 'Nothing expected this week')
                ->color('info'),
        ];
    }
}
