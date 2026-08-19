<?php

namespace App\Models;

use Database\Factories\PurchaseOrderReceiptItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of one order line turned up on one delivery.
 */
#[Fillable([
    'purchase_order_receipt_id',
    'purchase_order_item_id',
    'quantity',
])]
class PurchaseOrderReceiptItem extends Model
{
    /** @use HasFactory<PurchaseOrderReceiptItemFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<PurchaseOrderReceipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderReceipt::class, 'purchase_order_receipt_id');
    }

    /**
     * @return BelongsTo<PurchaseOrderItem, $this>
     */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }
}
