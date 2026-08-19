<?php

namespace Database\Seeders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Seeds a believable purchasing history.
 *
 * Purchase orders are seeded *before* stock movements. Received quantities are
 * written here, but product balances are not touched: the StockMovementSeeder
 * builds each product's movement history afterwards, replaying these receipts
 * as `PurchaseReceived` movements so that history and balance agree.
 */
class PurchaseOrderSeeder extends Seeder
{
    /**
     * @var array<int, array{status: PurchaseOrderStatus, order_days_ago: int, expected_in_days: int, items: int}>
     */
    private const ORDERS = [
        // Two overdue orders that should have arrived already.
        ['status' => PurchaseOrderStatus::Sent, 'order_days_ago' => 34, 'expected_in_days' => -12, 'items' => 4],
        ['status' => PurchaseOrderStatus::Sent, 'order_days_ago' => 21, 'expected_in_days' => -3, 'items' => 3],

        // Deliveries expected within the coming week.
        ['status' => PurchaseOrderStatus::Sent, 'order_days_ago' => 9, 'expected_in_days' => 2, 'items' => 5],
        ['status' => PurchaseOrderStatus::Sent, 'order_days_ago' => 6, 'expected_in_days' => 5, 'items' => 3],
        ['status' => PurchaseOrderStatus::Sent, 'order_days_ago' => 4, 'expected_in_days' => 6, 'items' => 4],

        // Part-delivered orders.
        ['status' => PurchaseOrderStatus::PartiallyReceived, 'order_days_ago' => 18, 'expected_in_days' => 1, 'items' => 4],
        ['status' => PurchaseOrderStatus::PartiallyReceived, 'order_days_ago' => 27, 'expected_in_days' => -1, 'items' => 3],

        // Drafts still being prepared by the office.
        ['status' => PurchaseOrderStatus::Draft, 'order_days_ago' => 2, 'expected_in_days' => 10, 'items' => 3],
        ['status' => PurchaseOrderStatus::Draft, 'order_days_ago' => 1, 'expected_in_days' => 14, 'items' => 2],

        // Completed history.
        ['status' => PurchaseOrderStatus::Received, 'order_days_ago' => 120, 'expected_in_days' => -108, 'items' => 4],
        ['status' => PurchaseOrderStatus::Received, 'order_days_ago' => 95, 'expected_in_days' => -85, 'items' => 5],
        ['status' => PurchaseOrderStatus::Received, 'order_days_ago' => 70, 'expected_in_days' => -60, 'items' => 3],
        ['status' => PurchaseOrderStatus::Received, 'order_days_ago' => 52, 'expected_in_days' => -44, 'items' => 4],
        ['status' => PurchaseOrderStatus::Received, 'order_days_ago' => 38, 'expected_in_days' => -30, 'items' => 2],

        // Orders that were abandoned.
        ['status' => PurchaseOrderStatus::Cancelled, 'order_days_ago' => 63, 'expected_in_days' => -50, 'items' => 3],
        ['status' => PurchaseOrderStatus::Cancelled, 'order_days_ago' => 15, 'expected_in_days' => -5, 'items' => 2],
    ];

    public function run(): void
    {
        $buyers = User::query()
            ->whereIn('role', [UserRole::Administrator, UserRole::InventoryManager])
            ->get();

        $suppliers = Supplier::query()->active()->get();

        $productsBySupplier = Product::query()
            ->whereNotNull('preferred_supplier_id')
            ->get()
            ->groupBy('preferred_supplier_id');

        $sequence = 1;

        foreach (self::ORDERS as $index => $order) {
            $supplier = $this->supplierWithProducts($suppliers, $productsBySupplier, $index);
            $products = $productsBySupplier
                ->get($supplier->id)
                ->shuffle()
                ->take($order['items']);

            $orderDate = Carbon::now()->subDays($order['order_days_ago'])->startOfDay();

            $purchaseOrder = PurchaseOrder::query()->create([
                'supplier_id' => $supplier->id,
                'created_by' => $buyers->random()->id,
                'po_number' => $this->poNumber($orderDate, $sequence++),
                'status' => $order['status'],
                'order_date' => $orderDate,
                'expected_delivery_date' => Carbon::now()->addDays($order['expected_in_days'])->startOfDay(),
                'sent_at' => $order['status'] === PurchaseOrderStatus::Draft
                    ? null
                    : $orderDate->copy()->addHours(4),
                'received_at' => $order['status'] === PurchaseOrderStatus::Received
                    ? Carbon::now()->addDays($order['expected_in_days'])->startOfDay()
                    : null,
                'supplier_reference' => $order['status'] === PurchaseOrderStatus::Draft ? null : 'SO'.fake()->numerify('#####'),
                'internal_notes' => null,
                'supplier_notes' => null,
                'subtotal' => 0,
                'tax' => 0,
                'total' => 0,
            ]);

            $this->createItems($purchaseOrder, $products, $order['status']);
            $this->recalculateTotals($purchaseOrder);
        }
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    private function createItems(PurchaseOrder $purchaseOrder, Collection $products, PurchaseOrderStatus $status): void
    {
        $itemIndex = 0;

        foreach ($products as $product) {
            $quantityOrdered = fake()->numberBetween(2, max(3, $product->default_reorder_quantity));
            $unitCost = (float) $product->purchase_price;

            $quantityReceived = match ($status) {
                PurchaseOrderStatus::Received => $quantityOrdered,
                // The first line has landed, the rest of the delivery is still outstanding.
                PurchaseOrderStatus::PartiallyReceived => $itemIndex === 0
                    ? $quantityOrdered
                    : ($itemIndex === 1 ? (int) floor($quantityOrdered / 2) : 0),
                default => 0,
            };

            PurchaseOrderItem::query()->create([
                'purchase_order_id' => $purchaseOrder->id,
                'product_id' => $product->id,
                'quantity_ordered' => $quantityOrdered,
                'quantity_received' => $quantityReceived,
                'unit_cost' => $unitCost,
                'line_total' => round($quantityOrdered * $unitCost, 2),
            ]);

            $itemIndex++;
        }
    }

    private function recalculateTotals(PurchaseOrder $purchaseOrder): void
    {
        $subtotal = (float) $purchaseOrder->items()->sum('line_total');
        $tax = round($subtotal * (float) config('poolstock.tax_rate'), 2);

        $purchaseOrder->update([
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => round($subtotal + $tax, 2),
        ]);
    }

    /**
     * @param  Collection<int, Supplier>  $suppliers
     * @param  Collection<int, Collection<int, Product>>  $productsBySupplier
     */
    private function supplierWithProducts(Collection $suppliers, Collection $productsBySupplier, int $index): Supplier
    {
        $eligible = $suppliers
            ->filter(fn (Supplier $supplier): bool => ($productsBySupplier->get($supplier->id)?->count() ?? 0) >= 2)
            ->values();

        return $eligible->get($index % $eligible->count());
    }

    private function poNumber(Carbon $orderDate, int $sequence): string
    {
        return sprintf('PO-%d-%04d', $orderDate->year, $sequence);
    }
}
