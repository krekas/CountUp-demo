<?php

use App\Actions\Inventory\AdjustProductStock;
use App\Actions\Inventory\EvaluateProductStockAlert;
use App\Actions\Purchasing\NotifyOverduePurchaseOrders;
use App\Enums\ProductStockStatus;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\ProductStockAlert;
use App\Notifications\PurchaseOrderOverdue;
use Illuminate\Support\Facades\Notification;

function evaluateAlert(Product $product): bool
{
    return app(EvaluateProductStockAlert::class)(withIncomingStock($product));
}

beforeEach(function () {
    Notification::fake();
});

it('raises one alert when a product first falls to low stock', function () {
    $manager = User::factory()->inventoryManager()->create();

    $product = Product::factory()->create([
        'quantity_on_hand' => 4,
        'minimum_stock_level' => 10,
    ]);

    expect(evaluateAlert($product))->toBeTrue();

    Notification::assertSentTo($manager, ProductStockAlert::class, function (ProductStockAlert $notification): bool {
        return $notification->status === ProductStockStatus::LowStock;
    });

    expect($product->fresh()->stock_alert_status)->toBe(ProductStockStatus::LowStock);
});

it('does not raise the same alert twice for an unchanged condition', function () {
    User::factory()->inventoryManager()->create();

    $product = Product::factory()->create([
        'quantity_on_hand' => 4,
        'minimum_stock_level' => 10,
    ]);

    expect(evaluateAlert($product))->toBeTrue()
        ->and(evaluateAlert($product))->toBeFalse()
        ->and(evaluateAlert($product))->toBeFalse();

    Notification::assertSentTimes(ProductStockAlert::class, 1);
});

it('escalates from low stock to out of stock, because that is worse news', function () {
    $manager = User::factory()->inventoryManager()->create();

    $product = Product::factory()->create([
        'quantity_on_hand' => 4,
        'minimum_stock_level' => 10,
    ]);

    evaluateAlert($product);

    $product->forceFill(['quantity_on_hand' => 0])->save();

    expect(evaluateAlert($product))->toBeTrue();

    Notification::assertSentTimes(ProductStockAlert::class, 2);
    Notification::assertSentTo($manager, ProductStockAlert::class, function (ProductStockAlert $notification): bool {
        return $notification->status === ProductStockStatus::OutOfStock;
    });

    expect($product->fresh()->stock_alert_status)->toBe(ProductStockStatus::OutOfStock);
});

it('clears the alert when a product recovers, and can alert again on the next fall', function () {
    User::factory()->inventoryManager()->create();

    $product = Product::factory()->create([
        'quantity_on_hand' => 4,
        'minimum_stock_level' => 10,
    ]);

    evaluateAlert($product);
    expect($product->fresh()->stock_alert_status)->toBe(ProductStockStatus::LowStock);

    // Restocked, back above the minimum.
    $product->forceFill(['quantity_on_hand' => 40])->save();

    expect(evaluateAlert($product))->toBeFalse()
        ->and($product->fresh()->stock_alert_status)->toBeNull();

    // Sold down again: a genuinely new fall, which deserves a genuinely new alert.
    $product->forceFill(['quantity_on_hand' => 2])->save();

    expect(evaluateAlert($product))->toBeTrue();

    Notification::assertSentTimes(ProductStockAlert::class, 2);
});

it('stays quiet when replenishment is already on order', function () {
    User::factory()->inventoryManager()->create();

    $product = Product::factory()->create([
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 10,
    ]);

    placeOnOrder($product, quantityOrdered: 50);

    expect(evaluateAlert($product))->toBeFalse();

    Notification::assertNothingSent();
});

it('tells the inventory managers, not the office staff', function () {
    $administrator = User::factory()->administrator()->create();
    $manager = User::factory()->inventoryManager()->create();
    $officeStaff = User::factory()->officeStaff()->create();

    $product = Product::factory()->create([
        'quantity_on_hand' => 0,
        'minimum_stock_level' => 10,
    ]);

    evaluateAlert($product);

    Notification::assertSentTo([$administrator, $manager], ProductStockAlert::class);
    Notification::assertNotSentTo($officeStaff, ProductStockAlert::class);
});

it('alerts as soon as a stock movement takes a product below its minimum', function () {
    $manager = User::factory()->inventoryManager()->create();

    $product = Product::factory()->create([
        'quantity_on_hand' => 12,
        'minimum_stock_level' => 10,
    ]);

    app(AdjustProductStock::class)(
        product: $product,
        user: $manager,
        type: StockMovementType::Sale,
        quantity: 5,
    );

    expect($product->fresh()->quantity_on_hand)->toBe(7)
        ->and($product->fresh()->stock_alert_status)->toBe(ProductStockStatus::LowStock);

    Notification::assertSentTo($manager, ProductStockAlert::class);
});

it('does not alert when a movement leaves a product healthy', function () {
    $manager = User::factory()->inventoryManager()->create();

    $product = Product::factory()->create([
        'quantity_on_hand' => 50,
        'minimum_stock_level' => 10,
    ]);

    app(AdjustProductStock::class)(
        product: $product,
        user: $manager,
        type: StockMovementType::Sale,
        quantity: 5,
    );

    Notification::assertNothingSent();
});

it('reports an overdue purchase order once', function () {
    $manager = User::factory()->inventoryManager()->create();

    $overdue = PurchaseOrder::factory()->overdue()->create();

    expect(app(NotifyOverduePurchaseOrders::class)())->toBe(1);

    Notification::assertSentTo($manager, PurchaseOrderOverdue::class, function (PurchaseOrderOverdue $notification) use ($overdue): bool {
        return $notification->purchaseOrder->is($overdue);
    });

    expect($overdue->fresh()->overdue_notified_at)->not->toBeNull();

    // Running the check again the next morning must not nag about the same order.
    expect(app(NotifyOverduePurchaseOrders::class)())->toBe(0);

    Notification::assertSentTimes(PurchaseOrderOverdue::class, 1);
});

it('does not report an order that is not late', function () {
    User::factory()->inventoryManager()->create();

    PurchaseOrder::factory()->sent()->create(['expected_delivery_date' => now()->addWeek()]);

    expect(app(NotifyOverduePurchaseOrders::class)())->toBe(0);

    Notification::assertNothingSent();
});

it('does not report a late order that has already been received or cancelled', function () {
    User::factory()->inventoryManager()->create();

    PurchaseOrder::factory()->received()->create(['expected_delivery_date' => now()->subMonth()]);
    PurchaseOrder::factory()->cancelled()->create(['expected_delivery_date' => now()->subMonth()]);

    expect(app(NotifyOverduePurchaseOrders::class)())->toBe(0);

    Notification::assertNothingSent();
});

it('sweeps every product and every late order in one command', function () {
    $manager = User::factory()->inventoryManager()->create();

    Product::factory()->count(2)->create(['quantity_on_hand' => 0, 'minimum_stock_level' => 5]);
    Product::factory()->create(['quantity_on_hand' => 100, 'minimum_stock_level' => 5]);
    PurchaseOrder::factory()->overdue()->create();

    $this->artisan('poolstock:check-stock-alerts')
        ->expectsOutputToContain('Raised 2 stock alert(s) and reported 1 overdue purchase order(s).')
        ->assertSuccessful();

    Notification::assertSentTimes(ProductStockAlert::class, 2);
    Notification::assertSentTimes(PurchaseOrderOverdue::class, 1);

    // A second sweep the next morning finds nothing new to say.
    $this->artisan('poolstock:check-stock-alerts')->assertSuccessful();

    Notification::assertSentTimes(ProductStockAlert::class, 2);
    Notification::assertSentTimes(PurchaseOrderOverdue::class, 1);
});
