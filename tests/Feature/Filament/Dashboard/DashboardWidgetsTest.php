<?php

use App\Enums\PurchaseOrderStatus;
use App\Filament\Pages\InventoryValuation;
use App\Filament\Widgets\DeliveriesDueWidget;
use App\Filament\Widgets\InventoryStatsOverview;
use App\Filament\Widgets\InventoryValueByCategoryChart;
use App\Filament\Widgets\LowStockProductsWidget;
use App\Filament\Widgets\RecentStockMovementsWidget;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use Livewire\Livewire;
use Xplodman\CountUp\Tables\Columns\CountUpColumn;

use function Pest\Laravel\actingAs;

it('renders the statistics for a member of staff', function () {
    actingAs(User::factory()->officeStaff()->create());

    Product::factory()->create(['quantity_on_hand' => 4, 'minimum_stock_level' => 10]);

    Livewire::test(InventoryStatsOverview::class)
        ->assertOk()
        ->assertSee('Low stock')
        ->assertSee('Out of stock')
        ->assertSee('Overdue orders');
});

it('shows only the products that still need ordering', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $low = Product::factory()->create(['quantity_on_hand' => 2, 'minimum_stock_level' => 10]);
    $healthy = Product::factory()->create(['quantity_on_hand' => 90, 'minimum_stock_level' => 10]);

    $alreadyOrdered = Product::factory()->create(['quantity_on_hand' => 1, 'minimum_stock_level' => 10]);
    placeOnOrder($alreadyOrdered, quantityOrdered: 60);

    Livewire::test(LowStockProductsWidget::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$low])
        ->assertCanNotSeeTableRecords([$healthy, $alreadyOrdered]);
});

it('shows the suggested reorder quantity on the low stock widget', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 40,
        'default_reorder_quantity' => 5,
    ]);

    Livewire::test(LowStockProductsWidget::class)
        ->assertTableColumnStateSet('suggested_reorder_quantity', 39, $product);
});

it('lists the deliveries that are coming, soonest first', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $later = PurchaseOrder::factory()->sent()->create(['expected_delivery_date' => now()->addDays(10)]);
    $soon = PurchaseOrder::factory()->sent()->create(['expected_delivery_date' => now()->addDays(2)]);
    $overdue = PurchaseOrder::factory()->overdue()->create(['expected_delivery_date' => now()->subDays(3)]);

    $notComing = PurchaseOrder::factory()->received()->create();
    $draft = PurchaseOrder::factory()->create(['status' => PurchaseOrderStatus::Draft]);

    Livewire::test(DeliveriesDueWidget::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$overdue, $soon, $later], inOrder: true)
        ->assertCanNotSeeTableRecords([$notComing, $draft]);
});

it('shows how many units an order still owes', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $order = PurchaseOrder::factory()->partiallyReceived()->create();
    PurchaseOrderItem::factory()->for($order)->create([
        'quantity_ordered' => 30,
        'quantity_received' => 12,
    ]);

    Livewire::test(DeliveriesDueWidget::class)
        ->assertTableColumnStateSet('outstanding', 18, $order);
});

it('lists the newest stock movements first', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $oldest = StockMovement::factory()->create(['occurred_at' => now()->subWeek()]);
    $newest = StockMovement::factory()->create(['occurred_at' => now()->subMinute()]);
    $middle = StockMovement::factory()->create(['occurred_at' => now()->subDay()]);

    Livewire::test(RecentStockMovementsWidget::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$newest, $middle, $oldest], inOrder: true);
});

it('charts the stock value of each category', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $pumps = Category::factory()->create(['name' => 'Pumps']);
    Product::factory()->for($pumps)->create(['quantity_on_hand' => 5, 'purchase_price' => 200.00]);

    Livewire::test(InventoryValueByCategoryChart::class)
        ->assertOk()
        ->assertSee('Stock value by category');
});

it('values the stock on the valuation report, and totals it', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $expensive = Product::factory()->create(['quantity_on_hand' => 10, 'purchase_price' => 150.00]);
    $cheap = Product::factory()->create(['quantity_on_hand' => 2, 'purchase_price' => 5.00]);

    Livewire::test(InventoryValuation::class)
        ->assertOk()
        ->assertTableColumnExists('quantity_on_hand', fn ($column): bool => $column instanceof CountUpColumn
            && $column->getCountUpDecimals() === 0
            && $column->getCountUpDuration() === 750)
        ->assertTableColumnExists('purchase_price', fn ($column): bool => $column instanceof CountUpColumn
            && $column->getCountUpDecimals() === 2
            && $column->getCountUpPrefix() === '$'
            && $column->getCountUpDuration() === 750)
        ->assertTableColumnExists('stock_value', fn ($column): bool => $column instanceof CountUpColumn
            && $column->getCountUpDecimals() === 2
            && $column->getCountUpPrefix() === '$'
            && $column->getCountUpDuration() === 750)
        // Most valuable first: that is the line the owner wants to see.
        ->assertCanSeeTableRecords([$expensive, $cheap], inOrder: true)
        ->assertTableColumnStateSet('stock_value', 1500.00, $expensive)
        ->assertTableColumnStateSet('stock_value', 10.00, $cheap);
});

it('narrows the valuation down to one category', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $pumps = Category::factory()->create();
    $inCategory = Product::factory()->for($pumps)->create(['quantity_on_hand' => 4, 'purchase_price' => 10.00]);
    $elsewhere = Product::factory()->create(['quantity_on_hand' => 4, 'purchase_price' => 10.00]);

    Livewire::test(InventoryValuation::class)
        ->filterTable('category_id', [$pumps->id])
        ->assertCanSeeTableRecords([$inCategory])
        ->assertCanNotSeeTableRecords([$elsewhere]);
});

it('lets office staff read the dashboard, since it is what they come to work for', function () {
    actingAs(User::factory()->officeStaff()->create());

    Livewire::test(LowStockProductsWidget::class)->assertOk();
    Livewire::test(DeliveriesDueWidget::class)->assertOk();
    Livewire::test(RecentStockMovementsWidget::class)->assertOk();
    Livewire::test(InventoryValuation::class)->assertOk();
});
