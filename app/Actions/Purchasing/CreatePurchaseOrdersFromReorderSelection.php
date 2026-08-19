<?php

namespace App\Actions\Purchasing;

use App\Actions\Inventory\CalculateSuggestedReorderQuantity;
use App\Enums\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turn a selection of low products into draft purchase orders, one per supplier.
 *
 * The office picks products, not orders: they see a list of things running out and want
 * them ordered. Grouping those products by their preferred supplier is what turns that
 * into purchasing.
 *
 * Two kinds of product are deliberately left out, and reported back rather than dropped:
 *
 * - Products with no preferred supplier. There is nobody to order them from, and guessing
 *   a supplier would be worse than saying so.
 * - Products that no longer need anything, because stock or an existing order already
 *   covers them. Ordering them again is how a warehouse ends up with eight pallets of
 *   chlorine.
 *
 * Everything happens in one transaction: a run either raises every order it meant to, or
 * none at all. Orders are created as drafts, so nothing is committed to a supplier until
 * a human has looked at it and sent it.
 */
class CreatePurchaseOrdersFromReorderSelection
{
    public function __construct(
        private CalculateSuggestedReorderQuantity $calculateSuggestedReorderQuantity,
        private GeneratePurchaseOrderNumber $generatePurchaseOrderNumber,
        private CalculatePurchaseOrderTotals $calculateTotals,
    ) {}

    /**
     * @param  Collection<int, Product>  $products
     */
    public function __invoke(Collection $products, User $user): ReorderResult
    {
        $withoutSupplier = $products->whereNull('preferred_supplier_id')->values();

        $lines = $products
            ->whereNotNull('preferred_supplier_id')
            ->map(fn (Product $product): array => [
                'product' => $product,
                'quantity' => ($this->calculateSuggestedReorderQuantity)($product),
            ]);

        $nothingToOrder = $lines
            ->filter(fn (array $line): bool => $line['quantity'] < 1)
            ->map(fn (array $line): Product => $line['product'])
            ->values();

        $orderable = $lines->filter(fn (array $line): bool => $line['quantity'] >= 1);

        if ($orderable->isEmpty()) {
            return new ReorderResult(collect(), $withoutSupplier, $nothingToOrder);
        }

        $purchaseOrders = DB::transaction(fn (): Collection => $orderable
            ->groupBy(fn (array $line): int => $line['product']->preferred_supplier_id)
            ->map(fn (Collection $supplierLines, int $supplierId): PurchaseOrder => $this->createOrder(
                Supplier::query()->findOrFail($supplierId),
                $supplierLines,
                $user,
            ))
            ->values());

        return new ReorderResult($purchaseOrders, $withoutSupplier, $nothingToOrder);
    }

    /**
     * @param  Collection<int, array{product: Product, quantity: int}>  $lines
     */
    private function createOrder(Supplier $supplier, Collection $lines, User $user): PurchaseOrder
    {
        $orderDate = now();

        $purchaseOrder = PurchaseOrder::query()->create([
            'supplier_id' => $supplier->getKey(),
            'created_by' => $user->getKey(),
            'po_number' => ($this->generatePurchaseOrderNumber)(),
            'status' => PurchaseOrderStatus::Draft,
            'order_date' => $orderDate,
            'expected_delivery_date' => $supplier->default_lead_time_days !== null
                ? $orderDate->copy()->addDays($supplier->default_lead_time_days)
                : null,
            'internal_notes' => 'Raised from the low stock list.',
        ]);

        foreach ($lines as $line) {
            /** @var Product $product */
            $product = $line['product'];
            $unitCost = (float) $product->purchase_price;

            $purchaseOrder->items()->create([
                'product_id' => $product->getKey(),
                'quantity_ordered' => $line['quantity'],
                'quantity_received' => 0,
                'unit_cost' => $unitCost,
                'line_total' => $this->calculateTotals->lineTotal($line['quantity'], $unitCost),
            ]);
        }

        ($this->calculateTotals)($purchaseOrder);

        return $purchaseOrder->load('items');
    }
}
