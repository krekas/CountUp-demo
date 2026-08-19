<?php

use App\Actions\Inventory\CalculateSuggestedReorderQuantity;
use App\Actions\Inventory\DetermineProductStockStatus;
use App\Enums\ProductStockStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Filament\Actions\Exports\Exporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Put a quantity of a product on a purchase order, so that tests can set up "already on
 * its way" without restating the purchase order plumbing every time.
 *
 * The order's status is what decides whether it counts as incoming stock at all, and
 * `$quantityReceived` is what makes a partial delivery: only the undelivered remainder is
 * still coming.
 */
function placeOnOrder(
    Product $product,
    int $quantityOrdered,
    PurchaseOrderStatus $status = PurchaseOrderStatus::Sent,
    int $quantityReceived = 0,
    ?string $expectedDeliveryDate = null,
): PurchaseOrderItem {
    $purchaseOrder = PurchaseOrder::factory()->create(array_filter([
        'status' => $status,
        'expected_delivery_date' => $expectedDeliveryDate,
    ]));

    return PurchaseOrderItem::factory()
        ->for($purchaseOrder)
        ->for($product)
        ->create([
            'quantity_ordered' => $quantityOrdered,
            'quantity_received' => $quantityReceived,
        ]);
}

/**
 * Reload a product the way the application does when it needs the replenishment picture,
 * with its incoming stock attached.
 */
function withIncomingStock(Product $product): Product
{
    return Product::query()
        ->withIncomingStock()
        ->findOrFail($product->getKey());
}

function statusOf(Product $product): ProductStockStatus
{
    $product = withIncomingStock($product);

    return app(DetermineProductStockStatus::class)($product, $product->incomingQuantity());
}

function suggestionFor(Product $product): int
{
    $product = withIncomingStock($product);

    return app(CalculateSuggestedReorderQuantity::class)($product, $product->incomingQuantity());
}

/**
 * Filament's export modal asks which columns to include. Tests want all of them, which is
 * what this builds: every column the exporter defines, enabled.
 *
 * @param  class-string<Exporter>  $exporter
 * @return array<string, array{isEnabled: bool, label: string}>
 */
function columnMapFor(string $exporter): array
{
    return collect($exporter::getColumns())
        ->mapWithKeys(fn ($column): array => [
            $column->getName() => ['isEnabled' => true, 'label' => $column->getLabel()],
        ])
        ->all();
}
