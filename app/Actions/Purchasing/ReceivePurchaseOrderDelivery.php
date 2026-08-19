<?php

namespace App\Actions\Purchasing;

use App\Actions\Inventory\AdjustProductStock;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Exceptions\PurchaseOrderException;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderReceipt;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Books a delivery in: the moment purchasing becomes inventory.
 *
 * One call is one delivery. It takes the quantities that actually turned up, keyed by
 * purchase order item, and it either applies all of them or none of them:
 *
 * - Every quantity is validated first, against the line it belongs to, before anything is
 *   written. A single bad line rejects the whole delivery rather than half-applying it.
 * - Each received line raises a `PurchaseReceived` stock movement through `AdjustProductStock`,
 *   so the delivery lands on the shelf the same way every other stock change does, with the
 *   same audit trail, linked back to the order line it came from.
 * - The order's own status is then recomputed from its lines, not asserted by the caller:
 *   everything delivered means `Received`, anything outstanding means `PartiallyReceived`.
 *
 * Duplicate submissions are the real hazard here, because a double-clicked button would
 * otherwise double the stock. Every delivery carries an `$idempotencyKey`. If a receipt with
 * that key already exists, the delivery has already been applied and the existing receipt is
 * returned untouched. The unique index on the column is what makes that safe under a genuine
 * race: the loser of the race collides, and is recognised rather than applied twice.
 */
class ReceivePurchaseOrderDelivery
{
    public function __construct(private AdjustProductStock $adjustProductStock) {}

    /**
     * @param  array<int, int>  $quantitiesByItemId  Quantity delivered, keyed by purchase order item id.
     */
    public function __invoke(
        PurchaseOrder $purchaseOrder,
        User $user,
        array $quantitiesByItemId,
        ?string $reference = null,
        ?string $notes = null,
        ?string $idempotencyKey = null,
    ): PurchaseOrderReceipt {
        $idempotencyKey ??= (string) str()->uuid();

        if ($applied = $this->alreadyApplied($idempotencyKey)) {
            return $applied;
        }

        return DB::transaction(function () use (
            $purchaseOrder,
            $user,
            $quantitiesByItemId,
            $reference,
            $notes,
            $idempotencyKey,
        ): PurchaseOrderReceipt {
            // Re-read the order under a lock: another delivery may have been booked in
            // against it between the form being opened and being submitted.
            $purchaseOrder = PurchaseOrder::query()
                ->whereKey($purchaseOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($applied = $this->alreadyApplied($idempotencyKey)) {
                return $applied;
            }

            if (! $purchaseOrder->status->isReceivable()) {
                throw PurchaseOrderException::cannotReceive($purchaseOrder);
            }

            $lines = $this->validatedLines($purchaseOrder, $quantitiesByItemId);

            $receipt = $purchaseOrder->receipts()->create([
                'received_by' => $user->getKey(),
                'idempotency_key' => $idempotencyKey,
                'reference' => $reference,
                'notes' => $notes,
                'received_at' => now(),
            ]);

            foreach ($lines as ['item' => $item, 'quantity' => $quantity]) {
                ($this->adjustProductStock)(
                    product: $item->product,
                    user: $user,
                    type: StockMovementType::PurchaseReceived,
                    quantity: $quantity,
                    reference: $reference ?? $purchaseOrder->po_number,
                    notes: $notes,
                    purchaseOrderItem: $item,
                );

                $item->forceFill([
                    'quantity_received' => $item->quantity_received + $quantity,
                ])->save();

                $receipt->items()->create([
                    'purchase_order_item_id' => $item->getKey(),
                    'quantity' => $quantity,
                ]);
            }

            $this->refreshOrderStatus($purchaseOrder);

            return $receipt->load('items');
        });
    }

    private function alreadyApplied(string $idempotencyKey): ?PurchaseOrderReceipt
    {
        return PurchaseOrderReceipt::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    /**
     * Check every quantity before writing any of them.
     *
     * @param  array<int, int>  $quantitiesByItemId
     * @return array<int, array{item: PurchaseOrderItem, quantity: int}>
     */
    private function validatedLines(PurchaseOrder $purchaseOrder, array $quantitiesByItemId): array
    {
        $items = $purchaseOrder->items()->with('product')->get()->keyBy('id');

        $lines = [];

        foreach ($quantitiesByItemId as $itemId => $quantity) {
            $quantity = (int) $quantity;

            /** @var PurchaseOrderItem|null $item */
            $item = $items->get((int) $itemId);

            if ($item === null) {
                throw PurchaseOrderException::itemNotOnOrder($purchaseOrder, (int) $itemId);
            }

            if ($quantity === 0) {
                continue;
            }

            if ($quantity < 0) {
                throw PurchaseOrderException::negativeQuantityReceived($item);
            }

            if ($quantity > $item->quantityRemaining()) {
                throw PurchaseOrderException::receivedMoreThanOrdered($item, $quantity);
            }

            $lines[] = ['item' => $item, 'quantity' => $quantity];
        }

        if ($lines === []) {
            throw PurchaseOrderException::nothingReceived();
        }

        return $lines;
    }

    /**
     * The order's status is a consequence of its lines, never something the caller asserts.
     */
    private function refreshOrderStatus(PurchaseOrder $purchaseOrder): void
    {
        $isComplete = $purchaseOrder->items()
            ->whereColumn('quantity_received', '<', 'quantity_ordered')
            ->doesntExist();

        $purchaseOrder->forceFill([
            'status' => $isComplete ? PurchaseOrderStatus::Received : PurchaseOrderStatus::PartiallyReceived,
            'received_at' => $isComplete ? now() : null,
        ])->save();
    }
}
