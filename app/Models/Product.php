<?php

namespace App\Models;

use App\Enums\ProductStockStatus;
use App\Enums\PurchaseOrderStatus;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'category_id',
    'preferred_supplier_id',
    'name',
    'sku',
    'barcode',
    'brand',
    'supplier_product_code',
    'description',
    'image_path',
    'unit',
    'storage_location',
    'purchase_price',
    'selling_price',
    'minimum_stock_level',
    'default_reorder_quantity',
    'is_active',
    'discontinued_at',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function purchaseOrderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /**
     * Order lines that are still waiting to be delivered.
     *
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function incomingPurchaseOrderItems(): HasMany
    {
        return $this->purchaseOrderItems()
            ->whereColumn('quantity_received', '<', 'quantity_ordered')
            ->whereHas('purchaseOrder', fn (Builder $order) => $order->incoming());
    }

    public function isDiscontinued(): bool
    {
        return $this->discontinued_at !== null;
    }

    /**
     * The quantity already on its way from a supplier.
     *
     * Only the outstanding part of an order counts, and only while the order can still
     * deliver: a cancelled or fully received order brings nothing in. Prefer loading this
     * with the `withIncomingStock()` scope, which answers for a whole table in one query.
     */
    public function incomingQuantity(): int
    {
        if (array_key_exists('incoming_quantity', $this->attributes)) {
            return (int) $this->attributes['incoming_quantity'];
        }

        return (int) $this->incomingPurchaseOrderItems()
            ->sum(DB::raw('quantity_ordered - quantity_received'));
    }

    /**
     * When the earliest outstanding order is expected, if any is.
     */
    public function expectedReplenishmentDate(): ?Carbon
    {
        if (array_key_exists('expected_replenishment_date', $this->attributes)) {
            $date = $this->attributes['expected_replenishment_date'];

            return filled($date) ? Carbon::parse($date) : null;
        }

        $date = $this->incomingPurchaseOrderItems()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->min('purchase_orders.expected_delivery_date');

        return filled($date) ? Carbon::parse($date) : null;
    }

    /**
     * Attach the incoming quantity and the earliest expected delivery date as subqueries,
     * so that a table of products can show its replenishment picture without an N+1.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function withIncomingStock(Builder $query): void
    {
        $query->addSelect([
            'incoming_quantity' => self::outstandingOrderLines()
                ->selectRaw('coalesce(sum(purchase_order_items.quantity_ordered - purchase_order_items.quantity_received), 0)'),
            'expected_replenishment_date' => self::outstandingOrderLines()
                ->select('purchase_orders.expected_delivery_date')
                ->whereNotNull('purchase_orders.expected_delivery_date')
                ->orderBy('purchase_orders.expected_delivery_date')
                ->limit(1),
        ]);
    }

    /**
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true)->whereNull('discontinued_at');
    }

    /**
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function discontinued(Builder $query): void
    {
        $query->whereNotNull('discontinued_at');
    }

    /**
     * Products whose balance has fallen to, or below, their minimum level.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function atOrBelowMinimum(Builder $query): void
    {
        $query->whereColumn('quantity_on_hand', '<=', 'minimum_stock_level');
    }

    /**
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function outOfStock(Builder $query): void
    {
        $query->where('quantity_on_hand', '<=', 0);
    }

    /**
     * Products the office should actually be ordering: at or below their minimum, and not
     * already rescued by stock on its way.
     *
     * This is the SQL counterpart of `DetermineProductStockStatus` returning `LowStock` or
     * `OutOfStock`, and of `CalculateSuggestedReorderQuantity` returning more than zero.
     * A product whose incoming orders lift it back above the minimum is `ReorderPending`
     * and deliberately excluded: it has already been dealt with.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function needingReorder(Builder $query): void
    {
        $incoming = self::outstandingOrderLines()
            ->selectRaw('coalesce(sum(purchase_order_items.quantity_ordered - purchase_order_items.quantity_received), 0)');

        $query->active()
            ->atOrBelowMinimum()
            ->whereRaw(
                "products.quantity_on_hand + ({$incoming->toSql()}) <= products.minimum_stock_level",
                $incoming->getBindings(),
            );
    }

    /**
     * The order lines that still owe this product stock: not yet delivered, on an order that
     * can still deliver. Correlated against `products.id`, so it is only ever used as a
     * subquery of a product query.
     *
     * @return Builder<PurchaseOrderItem>
     */
    private static function outstandingOrderLines(): Builder
    {
        return PurchaseOrderItem::query()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->whereColumn('purchase_order_items.product_id', 'products.id')
            ->whereColumn('purchase_order_items.quantity_received', '<', 'purchase_order_items.quantity_ordered')
            ->whereIn('purchase_orders.status', array_map(
                fn (PurchaseOrderStatus $status): string => $status->value,
                PurchaseOrderStatus::incomingStockStatuses(),
            ));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'quantity_on_hand' => 'integer',
            'minimum_stock_level' => 'integer',
            'default_reorder_quantity' => 'integer',
            'is_active' => 'boolean',
            'discontinued_at' => 'datetime',
            'stock_alert_status' => ProductStockStatus::class,
        ];
    }
}
