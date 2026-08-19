<?php

namespace App\Models;

use App\Enums\PurchaseOrderStatus;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'supplier_id',
    'created_by',
    'po_number',
    'status',
    'order_date',
    'expected_delivery_date',
    'sent_at',
    'received_at',
    'supplier_reference',
    'internal_notes',
    'supplier_notes',
    'subtotal',
    'tax',
    'total',
])]
class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /**
     * The deliveries that have arrived against this order.
     *
     * @return HasMany<PurchaseOrderReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseOrderReceipt::class);
    }

    public function isOverdue(): bool
    {
        return $this->expected_delivery_date !== null
            && $this->status->isReceivable()
            && $this->expected_delivery_date->isPast();
    }

    /**
     * Whether any stock has actually landed against this order. Once it has, the order can
     * no longer be cancelled: that stock is on the shelf and in the audit trail.
     */
    public function hasReceivedAnything(): bool
    {
        return $this->items()->where('quantity_received', '>', 0)->exists();
    }

    /**
     * The quantity still owed by the supplier across every line.
     */
    public function outstandingQuantity(): int
    {
        return (int) $this->items()
            ->whereColumn('quantity_received', '<', 'quantity_ordered')
            ->sum(DB::raw('quantity_ordered - quantity_received'));
    }

    /**
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn('status', [
            PurchaseOrderStatus::Draft,
            PurchaseOrderStatus::Sent,
            PurchaseOrderStatus::PartiallyReceived,
        ]);
    }

    /**
     * Orders whose outstanding quantities still count as incoming stock.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function incoming(Builder $query): void
    {
        $query->whereIn('status', PurchaseOrderStatus::incomingStockStatuses());
    }

    /**
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->whereIn('status', PurchaseOrderStatus::incomingStockStatuses())
            ->whereNotNull('expected_delivery_date')
            ->whereDate('expected_delivery_date', '<', now());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PurchaseOrderStatus::class,
            'order_date' => 'date',
            'expected_delivery_date' => 'date',
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }
}
