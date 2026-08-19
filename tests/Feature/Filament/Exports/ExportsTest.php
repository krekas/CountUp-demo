<?php

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Filament\Exports\ProductExporter;
use App\Filament\Exports\PurchaseOrderExporter;
use App\Filament\Exports\StockMovementExporter;
use App\Filament\Pages\LowStock;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Filament\Actions\Exports\Models\Export;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

function exportAction(): TestAction
{
    return TestAction::make('export')->table();
}

/**
 * The rows an export actually wrote, read back out of the files it produced.
 *
 * Filament writes the header row to `headers.csv` and each chunk of data rows to its own
 * numbered CSV, so the two have to be stitched back together to see what the user would
 * open in a spreadsheet.
 *
 * @return array<int, array<string, string>>
 */
function exportedRows(): array
{
    $export = Export::query()->latest('id')->sole();

    $disk = $export->getFileDisk();
    $directory = $export->getFileDirectory();

    $headers = str_getcsv(trim(ltrim(
        $disk->get($directory.DIRECTORY_SEPARATOR.'headers.csv'),
        "\u{FEFF}",
    )));

    $chunks = collect($disk->files($directory))
        ->filter(fn (string $path): bool => str_ends_with($path, '.csv') && ! str_ends_with($path, 'headers.csv'))
        ->sort()
        ->values();

    return $chunks
        ->flatMap(fn (string $path): array => array_filter(explode(PHP_EOL, trim($disk->get($path)))))
        ->map(fn (string $line): array => array_combine($headers, str_getcsv($line)))
        ->all();
}

beforeEach(function () {
    Storage::fake('local');
});

it('exports the product catalogue with the columns the office needs', function () {
    actingAs(User::factory()->inventoryManager()->create());

    Product::factory()->create([
        'sku' => 'ONG-PAN-750',
        'name' => 'Onga Pantera Pump',
        'quantity_on_hand' => 4,
        'purchase_price' => 100.00,
        'minimum_stock_level' => 2,
    ]);

    Livewire::test(ListProducts::class)
        ->callAction(exportAction(), ['columnMap' => columnMapFor(ProductExporter::class)])
        ->assertNotified();

    $rows = exportedRows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['SKU'])->toBe('ONG-PAN-750')
        ->and($rows[0]['Name'])->toBe('Onga Pantera Pump')
        ->and($rows[0]['Quantity on hand'])->toBe('4')
        ->and($rows[0]['Purchase price (AUD)'])->toBe('100.00')
        ->and($rows[0]['Stock value (AUD)'])->toBe('400.00')
        ->and($rows[0]['Stock status'])->toBe('Healthy');
});

it('exports only the products the filters left on the table', function () {
    actingAs(User::factory()->inventoryManager()->create());

    Product::factory()->create(['sku' => 'LOW-1', 'quantity_on_hand' => 1, 'minimum_stock_level' => 10]);
    Product::factory()->create(['sku' => 'HEALTHY-1', 'quantity_on_hand' => 90, 'minimum_stock_level' => 10]);

    Livewire::test(ListProducts::class)
        ->filterTable('stock_condition', 'needs_attention')
        ->callAction(exportAction(), ['columnMap' => columnMapFor(ProductExporter::class)]);

    $skus = array_column(exportedRows(), 'SKU');

    expect($skus)->toBe(['LOW-1']);
});

it('exports the reorder list with its suggested quantities', function () {
    actingAs(User::factory()->inventoryManager()->create());

    Product::factory()->create([
        'sku' => 'LOW-1',
        'quantity_on_hand' => 2,
        'minimum_stock_level' => 40,
        'default_reorder_quantity' => 5,
    ]);
    Product::factory()->create(['sku' => 'HEALTHY-1', 'quantity_on_hand' => 90, 'minimum_stock_level' => 10]);

    Livewire::test(LowStock::class)
        ->callAction(exportAction(), ['columnMap' => columnMapFor(ProductExporter::class)]);

    $rows = exportedRows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['SKU'])->toBe('LOW-1')
        ->and($rows[0]['Suggested reorder quantity'])->toBe('39')
        ->and($rows[0]['Stock status'])->toBe('Low stock');
});

it('exports the stock movement history within the filtered dates and types', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $product = Product::factory()->create(['sku' => 'SKU-1']);

    StockMovement::factory()->for($product)->create([
        'type' => StockMovementType::Damaged,
        'quantity' => -2,
        'occurred_at' => now()->subDay(),
    ]);
    StockMovement::factory()->for($product)->create([
        'type' => StockMovementType::Sale,
        'quantity' => -1,
        'occurred_at' => now()->subDay(),
    ]);

    Livewire::test(ListStockMovements::class)
        ->filterTable('type', [StockMovementType::Damaged->value])
        ->callAction(exportAction(), ['columnMap' => columnMapFor(StockMovementExporter::class)]);

    $rows = exportedRows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['Movement type'])->toBe('Damaged')
        ->and($rows[0]['SKU'])->toBe('SKU-1')
        ->and($rows[0]['Change'])->toBe('-2');
});

it('exports the purchase orders the status filter left behind', function () {
    actingAs(User::factory()->inventoryManager()->create());

    $supplier = Supplier::factory()->create(['name' => 'Poolrite Distribution']);

    PurchaseOrder::factory()->for($supplier)->create([
        'po_number' => 'PO-2026-0001',
        'status' => PurchaseOrderStatus::Draft,
        'total' => 550.00,
    ]);
    PurchaseOrder::factory()->received()->create(['po_number' => 'PO-2026-0002']);

    Livewire::test(ListPurchaseOrders::class)
        ->filterTable('status', [PurchaseOrderStatus::Draft->value])
        ->callAction(exportAction(), ['columnMap' => columnMapFor(PurchaseOrderExporter::class)]);

    $rows = exportedRows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['PO number'])->toBe('PO-2026-0001')
        ->and($rows[0]['Supplier'])->toBe('Poolrite Distribution')
        ->and($rows[0]['Status'])->toBe('Draft')
        ->and($rows[0]['Total (AUD)'])->toBe('550.00');
});

it('formats money and dates the way the office reads them', function () {
    actingAs(User::factory()->inventoryManager()->create());

    PurchaseOrder::factory()->create([
        'order_date' => '2026-03-09',
        'expected_delivery_date' => '2026-03-19',
        'total' => 1234.50,
    ]);

    Livewire::test(ListPurchaseOrders::class)
        ->callAction(exportAction(), ['columnMap' => columnMapFor(PurchaseOrderExporter::class)]);

    $rows = exportedRows();

    // Australian dates, and money without a thousands separator so a spreadsheet reads it
    // as a number rather than as text.
    expect($rows[0]['Order date'])->toBe('09/03/2026')
        ->and($rows[0]['Expected delivery'])->toBe('19/03/2026')
        ->and($rows[0]['Total (AUD)'])->toBe('1234.50');
});

it('keeps office staff from exporting inventory data out of the building', function () {
    actingAs(User::factory()->officeStaff()->create());

    Product::factory()->create();
    StockMovement::factory()->create();
    PurchaseOrder::factory()->create();

    Livewire::test(ListProducts::class)->assertActionHidden(exportAction());
    Livewire::test(ListStockMovements::class)->assertActionHidden(exportAction());
    Livewire::test(ListPurchaseOrders::class)->assertActionHidden(exportAction());
    Livewire::test(LowStock::class)->assertActionHidden(exportAction());

    expect(Export::query()->count())->toBe(0);
});

it('offers every export to an inventory manager', function () {
    actingAs(User::factory()->inventoryManager()->create());

    Livewire::test(ListProducts::class)->assertActionVisible(exportAction());
    Livewire::test(ListStockMovements::class)->assertActionVisible(exportAction());
    Livewire::test(ListPurchaseOrders::class)->assertActionVisible(exportAction());
});
