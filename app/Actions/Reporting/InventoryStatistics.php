<?php

namespace App\Actions\Reporting;

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The numbers behind the dashboard, kept out of the widgets that draw them.
 *
 * Every count here agrees with the rules the rest of the application already enforces:
 * "low stock" and "out of stock" both mean a product that `needingReorder()` would pick
 * up, split by whether the shelf is empty, so the dashboard can never disagree with the
 * low stock page about how much trouble the business is in.
 *
 * Inventory value is `quantity_on_hand × purchase_price`, at cost rather than at retail,
 * because that is what the stock is worth to the company. Stock is never allowed to go
 * negative, so no clamping is needed: a negative contribution is not representable.
 */
class InventoryStatistics
{
    public function activeProducts(): int
    {
        return Product::query()->active()->count();
    }

    public function totalQuantityOnHand(): int
    {
        return (int) Product::query()->active()->sum('quantity_on_hand');
    }

    public function inventoryValue(): float
    {
        return (float) Product::query()
            ->active()
            ->sum(DB::raw('quantity_on_hand * purchase_price'));
    }

    /**
     * Products at or below their minimum, not yet covered by an order, with something
     * still on the shelf.
     */
    public function lowStockProducts(): int
    {
        return Product::query()
            ->needingReorder()
            ->where('quantity_on_hand', '>', 0)
            ->count();
    }

    /**
     * Products with an empty shelf and nothing on order to fill it.
     */
    public function outOfStockProducts(): int
    {
        return Product::query()
            ->needingReorder()
            ->where('quantity_on_hand', '<=', 0)
            ->count();
    }

    public function openPurchaseOrders(): int
    {
        return PurchaseOrder::query()->open()->count();
    }

    public function overduePurchaseOrders(): int
    {
        return PurchaseOrder::query()->overdue()->count();
    }

    /**
     * Deliveries the office should expect between now and the end of the week.
     *
     * The week boundaries come from the application timezone, so "this week" means the
     * week the office is actually in, not the week in UTC.
     */
    public function deliveriesExpectedThisWeek(): int
    {
        // The bounds run to the end of the day, not to midnight: a date column still stores
        // a time, and an order expected on Sunday must not fall off the end of the week.
        return PurchaseOrder::query()
            ->incoming()
            ->whereBetween('expected_delivery_date', [
                now()->startOfWeek()->startOfDay(),
                now()->endOfWeek()->endOfDay(),
            ])
            ->count();
    }

    /**
     * What the stock in each category is worth, biggest first.
     *
     * @return Collection<int, object{name: string, value: float}>
     */
    public function valueByCategory(): Collection
    {
        return Category::query()
            ->select('categories.name')
            ->selectRaw('coalesce(sum(products.quantity_on_hand * products.purchase_price), 0) as value')
            ->leftJoin('products', function ($join) {
                $join->on('products.category_id', '=', 'categories.id')
                    ->where('products.is_active', true)
                    ->whereNull('products.discontinued_at');
            })
            ->groupBy('categories.id', 'categories.name')
            ->havingRaw('coalesce(sum(products.quantity_on_hand * products.purchase_price), 0) > 0')
            ->orderByDesc('value')
            ->get()
            ->map(fn ($row): object => (object) [
                'name' => $row->name,
                'value' => (float) $row->value,
            ]);
    }
}
