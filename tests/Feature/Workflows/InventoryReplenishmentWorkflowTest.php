<?php

use App\Enums\ProductStockStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Filament\Actions\ReceiveDeliveryAction;
use App\Filament\Actions\SendPurchaseOrderAction;
use App\Filament\Pages\LowStock;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/**
 * The whole point of the application, in one test: a product runs low, somebody notices,
 * it gets ordered, it arrives in two vanloads, and the shelf ends up healthy with a
 * complete story of how it got that way.
 */
it('carries a product from running low all the way back to healthy', function () {
    $manager = User::factory()->inventoryManager()->create();
    actingAs($manager);

    $supplier = Supplier::factory()->create([
        'name' => 'Poolrite Distribution',
        'default_lead_time_days' => 7,
    ]);

    $chlorine = Product::factory()
        ->for(Category::factory()->create(['name' => 'Chemicals']))
        ->for($supplier, 'preferredSupplier')
        ->create([
            'name' => 'Chlorine Tablets 20kg',
            'sku' => 'CHL-TAB-20',
            'quantity_on_hand' => 3,
            'minimum_stock_level' => 25,
            'default_reorder_quantity' => 10,
            'purchase_price' => 89.50,
        ]);

    // 1. The product starts below its minimum, so it is low stock and wants ordering.
    expect(statusOf($chlorine))->toBe(ProductStockStatus::LowStock)
        ->and(suggestionFor($chlorine))->toBe(23);

    // 2. It appears on the low stock page, which is where the office would find it.
    Livewire::test(LowStock::class)
        ->assertCanSeeTableRecords([$chlorine])
        ->assertTableColumnStateSet('suggested_reorder_quantity', 23, $chlorine)
        // 3. Selecting it raises a draft purchase order for its supplier.
        ->selectTableRecords([$chlorine->id])
        ->callAction(TestAction::make('createPurchaseOrders')->table()->bulk())
        ->assertNotified();

    $order = PurchaseOrder::query()->sole();

    expect($order->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($order->supplier_id)->toBe($supplier->id)
        ->and($order->created_by)->toBe($manager->id)
        ->and($order->items->sole()->quantity_ordered)->toBe(23)
        ->and((float) $order->items->sole()->unit_cost)->toBe(89.50)
        ->and((float) $order->subtotal)->toBe(2058.50)
        ->and($order->expected_delivery_date->toDateString())->toBe(now()->addDays(7)->toDateString());

    // A draft promises nothing, so the product is still exposed.
    expect(statusOf($chlorine))->toBe(ProductStockStatus::LowStock);

    // 4. The order is sent to the supplier.
    Livewire::test(ListPurchaseOrders::class)
        ->callAction(TestAction::make(SendPurchaseOrderAction::class)->table($order))
        ->assertNotified();

    $order->refresh();

    expect($order->status)->toBe(PurchaseOrderStatus::Sent)
        ->and($order->sent_at)->not->toBeNull();

    // Now that it is on its way, the product is covered: it is waiting, not in trouble.
    expect(statusOf($chlorine))->toBe(ProductStockStatus::ReorderPending)
        ->and(suggestionFor($chlorine))->toBe(0)
        ->and(withIncomingStock($chlorine)->incomingQuantity())->toBe(23);

    // It is no longer on the list of things that still need ordering.
    Livewire::test(LowStock::class)
        ->filterTable('stock_status', ProductStockStatus::LowStock->value)
        ->assertCanNotSeeTableRecords([$chlorine]);

    $item = $order->items->sole();

    // 5. Only part of the delivery turns up.
    Livewire::test(ListPurchaseOrders::class)
        ->callAction(TestAction::make(ReceiveDeliveryAction::class)->table($order), [
            'quantities' => [$item->id => 9],
            'reference' => 'DOC-1187',
        ])
        ->assertNotified();

    $order->refresh();

    // 6 and 7. The stock went up by exactly what arrived, and the order knows it is not done.
    expect($chlorine->fresh()->quantity_on_hand)->toBe(12)
        ->and($order->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and($order->received_at)->toBeNull()
        ->and($item->fresh()->quantity_received)->toBe(9)
        // Only the undelivered remainder is still coming.
        ->and(withIncomingStock($chlorine)->incomingQuantity())->toBe(14);

    // Still short of 25, but the rest is on the van, so it stays reorder pending.
    expect(statusOf($chlorine))->toBe(ProductStockStatus::ReorderPending);

    // 8. The rest of it arrives.
    Livewire::test(ListPurchaseOrders::class)
        ->callAction(TestAction::make(ReceiveDeliveryAction::class)->table($order->fresh()), [
            'quantities' => [$item->id => 14],
            'reference' => 'DOC-1204',
        ])
        ->assertNotified();

    $order->refresh();

    // 9. The order is complete.
    expect($order->status)->toBe(PurchaseOrderStatus::Received)
        ->and($order->received_at)->not->toBeNull()
        ->and($item->fresh()->quantity_received)->toBe(23)
        ->and($item->fresh()->quantityRemaining())->toBe(0);

    // 10. The shelf is healthy again, and nothing is outstanding.
    $chlorine->refresh();

    expect($chlorine->quantity_on_hand)->toBe(26)
        ->and(withIncomingStock($chlorine)->incomingQuantity())->toBe(0)
        ->and(statusOf($chlorine))->toBe(ProductStockStatus::Healthy)
        ->and(suggestionFor($chlorine))->toBe(0)
        // The alert that was raised when it ran low has been stood down.
        ->and($chlorine->stock_alert_status)->toBeNull();

    // A healthy product has no business on the low stock page.
    Livewire::test(LowStock::class)->assertCanNotSeeTableRecords([$chlorine]);

    // 11. And the whole story is on the record: two deliveries, two movements, and a
    // running balance that adds up.
    $movements = StockMovement::query()
        ->where('product_id', $chlorine->id)
        ->orderBy('id')
        ->get();

    expect($movements)->toHaveCount(2)
        ->and($movements->pluck('type')->all())->toBe([
            StockMovementType::PurchaseReceived,
            StockMovementType::PurchaseReceived,
        ])
        ->and($movements->pluck('quantity')->all())->toBe([9, 14])
        ->and($movements->pluck('balance_after')->all())->toBe([12, 26])
        ->and($movements->pluck('reference')->all())->toBe(['DOC-1187', 'DOC-1204'])
        // Every movement points back at the order line that brought it in.
        ->and($movements->pluck('purchase_order_item_id')->unique()->all())->toBe([$item->id])
        ->and($movements->pluck('user_id')->unique()->all())->toBe([$manager->id]);

    expect($order->receipts()->count())->toBe(2);
});
