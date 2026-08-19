<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementDirection;
use App\Enums\StockMovementType;
use App\Exceptions\StockAdjustmentException;
use App\Models\Product;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The only supported way to change a product's balance.
 *
 * Every call updates `products.quantity_on_hand` and writes the matching stock
 * movement inside one transaction, so the balance and its audit trail can never
 * drift apart. The product row is locked and re-read inside the transaction, so a
 * stale in-memory model cannot overwrite a balance that changed underneath it.
 *
 * Negative stock is completely forbidden, for every role. A movement that would push
 * the balance below zero is rejected rather than clamped: if the shelf really is empty,
 * the count is wrong and a `Correction` movement should say so.
 *
 * Quantity handling follows the movement type: incoming types always add, outgoing types
 * always subtract (whatever sign the caller passes), and a `Correction` takes the caller's
 * sign as given, because a correction can go either way.
 *
 * Once the balance is safely committed, the product's stock alert is re-evaluated, so that
 * running low is noticed as it happens rather than at the next nightly sweep.
 */
class AdjustProductStock
{
    public function __construct(private EvaluateProductStockAlert $evaluateProductStockAlert) {}

    public function __invoke(
        Product $product,
        User $user,
        StockMovementType $type,
        int $quantity,
        ?string $reference = null,
        ?string $notes = null,
        ?PurchaseOrderItem $purchaseOrderItem = null,
        ?CarbonInterface $occurredAt = null,
    ): StockMovement {
        $signedQuantity = $this->signedQuantity($type, $quantity);

        if ($signedQuantity === 0) {
            throw StockAdjustmentException::zeroQuantity();
        }

        if ($type->requiresNotes() && blank($notes)) {
            throw StockAdjustmentException::notesRequired($type);
        }

        $movement = DB::transaction(function () use (
            $product,
            $user,
            $type,
            $signedQuantity,
            $reference,
            $notes,
            $purchaseOrderItem,
            $occurredAt,
        ): StockMovement {
            $locked = Product::query()
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $balanceAfter = $locked->quantity_on_hand + $signedQuantity;

            if ($balanceAfter < 0) {
                throw StockAdjustmentException::insufficientStock($locked, $signedQuantity);
            }

            // `quantity_on_hand` is deliberately not mass assignable: this is the only
            // place in the application allowed to write it.
            $locked->forceFill(['quantity_on_hand' => $balanceAfter])->save();

            $movement = $locked->stockMovements()->create([
                'user_id' => $user->getKey(),
                'purchase_order_item_id' => $purchaseOrderItem?->getKey(),
                'type' => $type,
                'quantity' => $signedQuantity,
                'balance_after' => $balanceAfter,
                'reference' => $reference,
                'notes' => $notes,
                'occurred_at' => $occurredAt ?? now(),
            ]);

            // Keep the caller's instance honest about the balance it just changed.
            $product->setAttribute('quantity_on_hand', $balanceAfter)->syncOriginalAttribute('quantity_on_hand');

            return $movement;
        });

        // Only once the new balance is committed is it worth telling anybody about it.
        ($this->evaluateProductStockAlert)($product);

        return $movement;
    }

    private function signedQuantity(StockMovementType $type, int $quantity): int
    {
        return match ($type->direction()) {
            StockMovementDirection::Incoming => abs($quantity),
            StockMovementDirection::Outgoing => -abs($quantity),
            StockMovementDirection::Either => $quantity,
        };
    }
}
