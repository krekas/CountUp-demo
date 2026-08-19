<?php

use App\Enums\PurchaseOrderStatus;
use App\Filament\Actions\ReceiveDeliveryAction;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderReceipt;
use App\Models\StockMovement;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

it('books a full delivery in from the purchase order page', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['quantity_on_hand' => 1]);
    $order = PurchaseOrder::factory()->sent()->create();
    $item = PurchaseOrderItem::factory()->for($order)->for($product)->create([
        'quantity_ordered' => 8,
        'quantity_received' => 0,
    ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->callAction(ReceiveDeliveryAction::class, [
            'quantities' => [$item->id => 8],
            'reference' => 'DOC-9001',
        ])
        ->assertNotified();

    expect($product->fresh()->quantity_on_hand)->toBe(9)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Received)
        ->and(StockMovement::query()->sole()->reference)->toBe('DOC-9001');
});

it('defaults each line to the quantity still outstanding', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $order = PurchaseOrder::factory()->partiallyReceived()->create();
    $item = PurchaseOrderItem::factory()->for($order)->create([
        'quantity_ordered' => 10,
        'quantity_received' => 4,
    ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->mountAction(ReceiveDeliveryAction::getDefaultName())
        ->assertSchemaStateSet([
            "quantities.{$item->id}" => 6,
        ]);
});

it('books a partial delivery in from the table', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['quantity_on_hand' => 0]);
    $order = PurchaseOrder::factory()->sent()->create();
    $item = PurchaseOrderItem::factory()->for($order)->for($product)->create([
        'quantity_ordered' => 10,
        'quantity_received' => 0,
    ]);

    Livewire::test(ListPurchaseOrders::class)
        ->callAction(TestAction::make(ReceiveDeliveryAction::class)->table($order), [
            'quantities' => [$item->id => 3],
        ])
        ->assertNotified();

    expect($product->fresh()->quantity_on_hand)->toBe(3)
        ->and($item->fresh()->quantity_received)->toBe(3)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived);
});

it('refuses a quantity larger than the outstanding one', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['quantity_on_hand' => 0]);
    $order = PurchaseOrder::factory()->sent()->create();
    $item = PurchaseOrderItem::factory()->for($order)->for($product)->create([
        'quantity_ordered' => 5,
        'quantity_received' => 0,
    ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->callAction(ReceiveDeliveryAction::class, [
            'quantities' => [$item->id => 9],
        ])
        ->assertHasFormErrors(["quantities.{$item->id}" => 'max']);

    expect($product->fresh()->quantity_on_hand)->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('refuses a negative quantity', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['quantity_on_hand' => 4]);
    $order = PurchaseOrder::factory()->sent()->create();
    $item = PurchaseOrderItem::factory()->for($order)->for($product)->create([
        'quantity_ordered' => 5,
        'quantity_received' => 0,
    ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->callAction(ReceiveDeliveryAction::class, [
            'quantities' => [$item->id => -2],
        ])
        ->assertHasFormErrors(["quantities.{$item->id}" => 'min']);

    expect($product->fresh()->quantity_on_hand)->toBe(4);
});

it('says so when a delivery contains nothing at all', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['quantity_on_hand' => 0]);
    $order = PurchaseOrder::factory()->sent()->create();
    $item = PurchaseOrderItem::factory()->for($order)->for($product)->create([
        'quantity_ordered' => 5,
        'quantity_received' => 0,
    ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->callAction(ReceiveDeliveryAction::class, [
            'quantities' => [$item->id => 0],
        ])
        ->assertNotified('Delivery not booked in');

    expect(PurchaseOrderReceipt::query()->count())->toBe(0)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Sent);
});

it('does not offer to receive a draft or a cancelled order', function (PurchaseOrderStatus $status) {
    actingAs(User::factory()->inventoryManager()->create());

    $order = PurchaseOrder::factory()->create(['status' => $status]);
    PurchaseOrderItem::factory()->for($order)->create();

    Livewire::test(ListPurchaseOrders::class)
        ->assertActionHidden(TestAction::make(ReceiveDeliveryAction::class)->table($order));
})->with([
    'draft' => [PurchaseOrderStatus::Draft],
    'cancelled' => [PurchaseOrderStatus::Cancelled],
    'received' => [PurchaseOrderStatus::Received],
]);

it('hides receiving from office staff', function () {
    actingAs(User::factory()->officeStaff()->create());

    $order = PurchaseOrder::factory()->sent()->create();
    PurchaseOrderItem::factory()->for($order)->create();

    Livewire::test(ListPurchaseOrders::class)
        ->assertActionHidden(TestAction::make(ReceiveDeliveryAction::class)->table($order));
});

it('refuses to receive for office staff, even if the request is forged', function () {
    actingAs(User::factory()->officeStaff()->create());

    $product = Product::factory()->create(['quantity_on_hand' => 0]);
    $order = PurchaseOrder::factory()->sent()->create();
    PurchaseOrderItem::factory()->for($order)->for($product)->create([
        'quantity_ordered' => 5,
        'quantity_received' => 0,
    ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->call('mountAction', ReceiveDeliveryAction::getDefaultName())
        ->assertActionNotMounted();

    expect($product->fresh()->quantity_on_hand)->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('does not double the stock when the same delivery form is submitted twice', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['quantity_on_hand' => 0]);
    $order = PurchaseOrder::factory()->sent()->create();
    $item = PurchaseOrderItem::factory()->for($order)->for($product)->create([
        'quantity_ordered' => 10,
        'quantity_received' => 0,
    ]);

    // The same idempotency key is what a double-clicked button sends: one minted key,
    // submitted twice.
    $submission = [
        'idempotency_key' => 'impatient-double-click',
        'quantities' => [$item->id => 6],
    ];

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->callAction(ReceiveDeliveryAction::class, $submission)
        ->callAction(ReceiveDeliveryAction::class, $submission)
        ->assertNotified();

    expect($product->fresh()->quantity_on_hand)->toBe(6)
        ->and($item->fresh()->quantity_received)->toBe(6)
        ->and(StockMovement::query()->count())->toBe(1)
        ->and(PurchaseOrderReceipt::query()->count())->toBe(1);
});

it('shows the deliveries on the order once they have been booked in', function () {
    $user = User::factory()->inventoryManager()->create();
    actingAs($user);

    $order = PurchaseOrder::factory()->sent()->create();
    $item = PurchaseOrderItem::factory()->for($order)->create([
        'quantity_ordered' => 10,
        'quantity_received' => 0,
    ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->callAction(ReceiveDeliveryAction::class, [
            'quantities' => [$item->id => 4],
            'reference' => 'DOC-5150',
        ]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])
        ->assertOk()
        ->assertSee('DOC-5150')
        ->assertSee($user->name);
});
