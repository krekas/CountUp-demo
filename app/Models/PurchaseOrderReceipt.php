<?php

namespace App\Models;

use Database\Factories\PurchaseOrderReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One delivery, booked in against one purchase order.
 */
#[Fillable([
    'purchase_order_id',
    'received_by',
    'idempotency_key',
    'reference',
    'notes',
    'received_at',
])]
class PurchaseOrderReceipt extends Model
{
    /** @use HasFactory<PurchaseOrderReceiptFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return HasMany<PurchaseOrderReceiptItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderReceiptItem::class);
    }

    public function totalQuantity(): int
    {
        return (int) $this->items()->sum('quantity');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
        ];
    }
}
