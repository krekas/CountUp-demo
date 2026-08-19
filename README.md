# Pool Stock Management

This project demonstrates how to build a complete **inventory and purchasing system for a pool-supply business** with Filament. It covers the full workflow from maintaining products, categories, and suppliers through stock adjustments, barcode scanning, low-stock alerts, automatic reorder suggestions, purchase orders, partial deliveries, printable shelf labels, inventory valuation, imports, exports, and role-based access.

The key idea is that stock is never edited as an isolated number. Every change goes through one transactional action that locks the product, updates its balance, and writes an immutable stock-movement record. The purchasing workflow uses the same action when deliveries arrive, so the quantity on hand and its audit trail cannot drift apart. Low-stock products can then be selected in bulk and grouped into one draft purchase order per preferred supplier.

The repository contains the complete Laravel + Filament project to demonstrate the functionality, including migrations and realistic seeded catalogue, purchasing, delivery, and stock-movement data.

The Filament project is in the `app/Filament` folder.

Feel free to pick the parts that you actually need in your projects.

---

## How to install

- Clone the repository with `git clone`
- Copy the `.env.example` file to `.env` and edit database credentials there (the default is SQLite)
- Run `composer install`
- Run `php artisan key:generate`
- Run `php artisan storage:link`
- Run `php artisan migrate --seed` (it seeds products across multiple stock conditions, suppliers, purchase orders, partial deliveries, stock movements, and three user roles)
- Run `npm install && npm run build`
- That's it: launch the URL `/admin` and log in with credentials `admin@poolstock.test` and `password`

All seeded accounts share the password `password`:

| Role | Email | Access |
| --- | --- | --- |
| Administrator | `admin@poolstock.test` | Full access, including user management |
| Inventory Manager | `manager@poolstock.test` | Manages the catalogue, stock, purchasing, imports, and exports |
| Office Staff | `office@poolstock.test` | Read-only operational access to products, suppliers, stock history, and purchase orders |

---

## Screenshots

<!-- Replace these placeholders with the final uploaded screenshot URLs. -->

<!-- Dashboard -->
![](https://laraveldaily.com/uploads/2026/07/filamentexamples-pool-stock-1.png)

<!-- Low-stock reorder workflow -->
![](https://laraveldaily.com/uploads/2026/07/filamentexamples-pool-stock-2.png)

<!-- Barcode stock scanner -->
![](https://laraveldaily.com/uploads/2026/07/filamentexamples-pool-stock-3.png)

<!-- Purchase order delivery -->
![](https://laraveldaily.com/uploads/2026/07/filamentexamples-pool-stock-4.png)

---

## How It Works

The application is organized around one inventory loop: products are stocked and counted, low balances become purchasing work, purchase orders become incoming stock, and received deliveries become audited stock movements. Filament provides the resources, tables, actions, pages, and dashboard, while dedicated action classes own the business rules.

### 1. Stock Changes — One Transactional Action and an Audit Trail

`AdjustProductStock` is the only supported way to change `products.quantity_on_hand`. It normalizes the direction of the movement, locks the product row, rejects negative stock, updates the balance, and creates the matching `StockMovement` inside the same transaction.

**app/Actions/Inventory/AdjustProductStock.php**

```php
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

    $locked->forceFill(['quantity_on_hand' => $balanceAfter])->save();

    return $locked->stockMovements()->create([
        'user_id' => $user->getKey(),
        'purchase_order_item_id' => $purchaseOrderItem?->getKey(),
        'type' => $type,
        'quantity' => $signedQuantity,
        'balance_after' => $balanceAfter,
        'reference' => $reference,
        'notes' => $notes,
        'occurred_at' => $occurredAt ?? now(),
    ]);
});
```

The key points:

- **The product row is locked before its balance is calculated**, so two simultaneous stock adjustments cannot overwrite each other
- **The balance and movement history are written in one transaction**, preventing a product quantity from changing without a matching audit record
- **Movement types decide their own direction** — receipts and returns add stock, sales and damage remove it, and corrections may move either way
- **Negative stock is rejected rather than silently clamped to zero**, because an unexplained shortfall should be corrected explicitly
- **Purchase-order receipts use this same action**, linking each incoming movement back to the order line that caused it

### 2. Stock Status and Transition-Based Alerts

One action determines whether a product is healthy, low, out of stock, already covered by an incoming order, or discontinued. Incoming quantities matter: a low product with enough stock already on the way becomes `ReorderPending` instead of appearing as something that must be ordered again.

**app/Actions/Inventory/DetermineProductStockStatus.php**

```php
public function __invoke(Product $product, int $incomingQuantity = 0): ProductStockStatus
{
    if ($product->isDiscontinued()) {
        return ProductStockStatus::Discontinued;
    }

    $isBelowMinimum = $product->quantity_on_hand <= $product->minimum_stock_level;

    if (! $isBelowMinimum) {
        return ProductStockStatus::Healthy;
    }

    if ($incomingQuantity > 0 && $product->quantity_on_hand + $incomingQuantity > $product->minimum_stock_level) {
        return ProductStockStatus::ReorderPending;
    }

    return $product->quantity_on_hand <= 0
        ? ProductStockStatus::OutOfStock
        : ProductStockStatus::LowStock;
}
```

The key points:

- **Stock status is calculated in one place**, so product tables, low-stock lists, widgets, and notifications use the same rules
- **Outstanding quantities from sent and partially received orders count as incoming stock**, while drafts, cancelled orders, and received orders do not
- **Alerts fire on a transition, not on every check** — falling to low stock alerts once, becoming out of stock alerts again, and recovering silently re-arms the alert
- **Inventory managers and administrators receive database notifications**, while office staff retain read-only operational visibility
- **`php artisan poolstock:check-stock-alerts` re-evaluates the whole active catalogue and overdue orders**, and the application schedules it to run daily at 06:00

### 3. Low Stock to Draft Purchase Orders

The Low Stock page is an operational to-do list rather than another product-resource tab. It shows the current balance, minimum level, incoming quantity, expected delivery date, suggested reorder quantity, preferred supplier, and current stock status.

Selected products can be turned into draft purchase orders in one bulk action:

**app/Actions/Purchasing/CreatePurchaseOrdersFromReorderSelection.php**

```php
$lines = $products
    ->whereNotNull('preferred_supplier_id')
    ->map(fn (Product $product): array => [
        'product' => $product,
        'quantity' => ($this->calculateSuggestedReorderQuantity)($product),
    ]);

$orderable = $lines->filter(
    fn (array $line): bool => $line['quantity'] >= 1,
);

$purchaseOrders = DB::transaction(fn (): Collection => $orderable
    ->groupBy(fn (array $line): int => $line['product']->preferred_supplier_id)
    ->map(fn (Collection $supplierLines, int $supplierId): PurchaseOrder => $this->createOrder(
        Supplier::query()->findOrFail($supplierId),
        $supplierLines,
        $user,
    ))
    ->values());
```

The key points:

- **The user selects products, not suppliers or orders** — the action groups the selection by preferred supplier automatically
- **One draft purchase order is created per supplier**, ready for a human to review before anything is sent
- **Suggested quantities account for stock already on order**, preventing duplicate replenishment
- **Products without a preferred supplier are skipped and reported**, instead of guessing where they should be ordered
- **The whole reorder run is transactional**, so it creates every intended draft or none of them

### 4. Purchase-Order Lifecycle and Partial Deliveries

Purchase orders move through `Draft`, `Sent`, `PartiallyReceived`, `Received`, and `Cancelled` states. Sending an order is the moment its outstanding quantities begin counting as incoming stock. Draft and sent orders may be cancelled only while no delivery has been recorded.

Receiving a delivery validates every line before changing anything, supports partial quantities, and uses an idempotency key so a double submission cannot add the same stock twice.

**app/Actions/Purchasing/ReceivePurchaseOrderDelivery.php**

```php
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
    $purchaseOrder = PurchaseOrder::query()
        ->whereKey($purchaseOrder->getKey())
        ->lockForUpdate()
        ->firstOrFail();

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
            purchaseOrderItem: $item,
        );
    }

    return $receipt;
});
```

The key points:

- **A delivery may contain any valid subset of the outstanding line quantities**, so split shipments are first-class rather than an edge case
- **Every received quantity becomes a normal audited stock movement**, keeping purchasing and inventory history connected
- **The order status is derived from its line balances** — anything outstanding means `PartiallyReceived`; nothing outstanding means `Received`
- **Idempotency protects against double-clicks and concurrent duplicate requests**, so the same physical delivery cannot be booked twice
- **Totals are calculated in one action using the configurable tax rate**, and every purchase order has a clean printable supplier-facing view

### 5. Barcode Scanning and Shelf Labels

The Scan page is designed for a handheld scanner or a phone on the warehouse floor. A scanner behaves like a keyboard that types the code and presses Enter, so the page uses one autofocus input to find a product by barcode or SKU.

**app/Filament/Pages/StockScan.php**

```php
TextInput::make('code')
    ->label('Barcode or SKU')
    ->placeholder('Scan, or type and press enter')
    ->autofocus()
    ->autocomplete(false)
    ->extraInputAttributes(['enterkeyhint' => 'search']);
```

The key points:

- **The page keeps the scan field ready for the next product**, avoiding navigation between shelf adjustments
- **Large quick actions cover the common “found stock” and “take stock” cases**, while the full movement form handles corrections, damage, returns, and other movement types
- **An unknown code clears the previous result**, preventing somebody from accidentally adjusting the product from the last successful scan
- **Products can be selected in bulk to print EAN-13 shelf labels**, including the product name, SKU, storage location, barcode, and minimum level
- **The label and purchase-order print routes use the same policies as the Filament resources**, so direct URLs do not bypass authorization

### 6. Reporting, Imports, Exports, and Role-Based Access

The dashboard and Stock Valuation page turn the same inventory rules into operational reporting. Dashboard widgets show active products, total units, inventory value at cost, low and out-of-stock counts, open and overdue purchase orders, deliveries due this week, recent movements, and value by category.

**app/Actions/Reporting/InventoryStatistics.php**

```php
public function inventoryValue(): float
{
    return (float) Product::query()
        ->active()
        ->sum(DB::raw('quantity_on_hand * purchase_price'));
}

public function overduePurchaseOrders(): int
{
    return PurchaseOrder::query()->overdue()->count();
}
```

The key points:

- **Inventory value is quantity on hand multiplied by purchase price**, giving an at-cost valuation rather than projected retail revenue
- **The reporting action reuses the same scopes as the operational pages**, so the dashboard cannot disagree with the low-stock or purchase-order tables
- **Product imports update existing rows by SKU instead of duplicating them**, while invalid rows are returned for correction
- **Product, stock-movement, and purchase-order exports respect the active table filters**, making the same screens useful for catalogue exports, reorder lists, and audit reports
- **Policies keep office staff read-only and reserve catalogue, stock, purchasing, import, and export changes for trusted inventory roles**

That's it — one audited stock-changing action connects the catalogue, scanner, low-stock workflow, purchasing, deliveries, notifications, and reporting into a complete Filament inventory system.
