<?php

use App\Enums\StockMovementType;
use App\Filament\Imports\ProductImporter;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Filament\Actions\Imports\Models\FailedImportRow;
use Filament\Actions\Imports\Models\Import;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/**
 * The columns the importer maps, in the order the CSV writes them.
 *
 * @var array<int, string>
 */
const IMPORT_COLUMNS = [
    'sku', 'name', 'barcode', 'category', 'brand', 'preferred_supplier',
    'supplier_product_code', 'unit', 'storage_location', 'purchase_price',
    'selling_price', 'minimum_stock_level', 'default_reorder_quantity', 'initial_stock',
];

/**
 * @param  array<int, array<string, mixed>>  $rows
 */
function importCsv(array $rows): UploadedFile
{
    $lines = [implode(',', IMPORT_COLUMNS)];

    foreach ($rows as $row) {
        $lines[] = collect(IMPORT_COLUMNS)
            ->map(fn (string $column): string => (string) ($row[$column] ?? ''))
            ->implode(',');
    }

    return UploadedFile::fake()->createWithContent('products.csv', implode(PHP_EOL, $lines).PHP_EOL);
}

/**
 * @param  array<int, array<string, mixed>>  $rows
 */
function runImport(array $rows): void
{
    Livewire::test(ListProducts::class)
        ->callAction(TestAction::make('import')->table(), data: [
            'file' => importCsv($rows),
            'columnMap' => collect(IMPORT_COLUMNS)->mapWithKeys(fn (string $c): array => [$c => $c])->all(),
        ]);
}

/**
 * @return array<string, mixed>
 */
function validRow(array $overrides = []): array
{
    return [
        'sku' => 'ONG-PAN-750',
        'name' => 'Onga Pantera Pump 0.75HP',
        'category' => 'Pumps',
        'purchase_price' => '749.00',
        ...$overrides,
    ];
}

beforeEach(function () {
    Storage::fake('local');
    actingAs(User::factory()->inventoryManager()->create());
});

it('imports a valid row', function () {
    runImport([validRow([
        'barcode' => '9312345678907',
        'brand' => 'Onga',
        'unit' => 'item',
        'storage_location' => 'A-12-3',
        'selling_price' => '1099.00',
        'minimum_stock_level' => '4',
        'default_reorder_quantity' => '10',
    ])]);

    $product = Product::query()->sole();

    expect($product->sku)->toBe('ONG-PAN-750')
        ->and($product->name)->toBe('Onga Pantera Pump 0.75HP')
        ->and($product->barcode)->toBe('9312345678907')
        ->and((float) $product->purchase_price)->toBe(749.00)
        ->and((float) $product->selling_price)->toBe(1099.00)
        ->and($product->minimum_stock_level)->toBe(4)
        ->and($product->default_reorder_quantity)->toBe(10)
        ->and($product->storage_location)->toBe('A-12-3')
        ->and($product->category->name)->toBe('Pumps');
});

it('creates a category it has never seen before', function () {
    runImport([validRow(['category' => 'Robotic Cleaners'])]);

    expect(Category::query()->where('name', 'Robotic Cleaners')->exists())->toBeTrue()
        ->and(Product::query()->sole()->category->name)->toBe('Robotic Cleaners');
});

it('reuses a category that already exists rather than duplicating it', function () {
    $pumps = Category::factory()->create(['name' => 'Pumps']);

    runImport([validRow()]);

    expect(Category::query()->where('name', 'Pumps')->count())->toBe(1)
        ->and(Product::query()->sole()->category_id)->toBe($pumps->id);
});

it('attaches a supplier that exists', function () {
    $supplier = Supplier::factory()->create(['name' => 'Poolrite Distribution']);

    runImport([validRow(['preferred_supplier' => 'Poolrite Distribution'])]);

    expect(Product::query()->sole()->preferred_supplier_id)->toBe($supplier->id);
});

it('refuses to invent a supplier that does not exist', function () {
    runImport([validRow(['preferred_supplier' => 'A Company Nobody Has Heard Of'])]);

    expect(Product::query()->count())->toBe(0)
        ->and(Supplier::query()->count())->toBe(0);

    $failed = FailedImportRow::query()->sole();

    expect($failed->validation_error)->toContain('There is no supplier called');
});

it('puts imported stock on the shelf as a movement, never as a bare number', function () {
    $user = User::factory()->administrator()->create();
    actingAs($user);

    runImport([validRow(['initial_stock' => '12'])]);

    $product = Product::query()->sole();
    $movement = StockMovement::query()->sole();

    expect($product->quantity_on_hand)->toBe(12)
        ->and($movement->type)->toBe(StockMovementType::Initial)
        ->and($movement->quantity)->toBe(12)
        // The balance the movement recorded is the balance the product ended up with.
        ->and($movement->balance_after)->toBe($product->quantity_on_hand)
        ->and($movement->product_id)->toBe($product->id)
        ->and($movement->user_id)->toBe($user->id)
        ->and($movement->reference)->toContain('Import #');
});

it('leaves a product with no initial stock at zero, and records nothing', function () {
    runImport([validRow()]);

    expect(Product::query()->sole()->quantity_on_hand)->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('updates the product when the SKU already exists, rather than duplicating it', function () {
    $existing = Product::factory()->create([
        'sku' => 'ONG-PAN-750',
        'name' => 'Old name',
        'purchase_price' => 500.00,
        'quantity_on_hand' => 7,
    ]);

    runImport([validRow(['name' => 'Onga Pantera Pump 0.75HP', 'purchase_price' => '799.00'])]);

    $existing->refresh();

    expect(Product::query()->count())->toBe(1)
        ->and($existing->name)->toBe('Onga Pantera Pump 0.75HP')
        ->and((float) $existing->purchase_price)->toBe(799.00);
});

it('never re-stocks a product it is only updating', function () {
    $existing = Product::factory()->create([
        'sku' => 'ONG-PAN-750',
        'quantity_on_hand' => 7,
    ]);

    // The price list still carries an initial stock column: it must be ignored on an update,
    // or every re-import would double the warehouse.
    runImport([validRow(['initial_stock' => '50'])]);

    expect($existing->fresh()->quantity_on_hand)->toBe(7)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('rejects a barcode that already belongs to a different product', function () {
    Product::factory()->create(['sku' => 'OTHER-SKU', 'barcode' => '9312345678907']);

    runImport([validRow(['barcode' => '9312345678907'])]);

    expect(Product::query()->where('sku', 'ONG-PAN-750')->exists())->toBeFalse();

    $failed = FailedImportRow::query()->sole();

    expect($failed->validation_error)->toContain('barcode');
});

it('lets a product keep its own barcode when it is re-imported', function () {
    Product::factory()->create(['sku' => 'ONG-PAN-750', 'barcode' => '9312345678907']);

    runImport([validRow(['barcode' => '9312345678907', 'name' => 'Renamed'])]);

    expect(FailedImportRow::query()->count())->toBe(0)
        ->and(Product::query()->sole()->name)->toBe('Renamed');
});

it('rejects a price that is not a number', function () {
    runImport([validRow(['purchase_price' => 'seven hundred'])]);

    expect(Product::query()->count())->toBe(0)
        ->and(FailedImportRow::query()->count())->toBe(1);
});

it('rejects a negative minimum stock level', function () {
    runImport([validRow(['minimum_stock_level' => '-5'])]);

    expect(Product::query()->count())->toBe(0)
        ->and(FailedImportRow::query()->count())->toBe(1);
});

it('rejects a row with no name', function () {
    runImport([validRow(['name' => ''])]);

    expect(Product::query()->count())->toBe(0)
        ->and(FailedImportRow::query()->count())->toBe(1);
});

it('imports the good rows and hands back the bad ones', function () {
    runImport([
        validRow(['sku' => 'GOOD-1', 'name' => 'First good product']),
        validRow(['sku' => 'BAD-1', 'name' => '']),
        validRow(['sku' => 'GOOD-2', 'name' => 'Second good product']),
        validRow(['sku' => 'BAD-2', 'purchase_price' => 'not a price']),
    ]);

    // A price list with two typos in it still imports the products that were fine.
    expect(Product::query()->pluck('sku')->sort()->values()->all())->toBe(['GOOD-1', 'GOOD-2'])
        ->and(FailedImportRow::query()->count())->toBe(2);

    $import = Import::query()->sole();

    expect($import->successful_rows)->toBe(2)
        ->and($import->total_rows)->toBe(4);
});

it('keeps office staff out of the import entirely', function () {
    actingAs(User::factory()->officeStaff()->create());

    Livewire::test(ListProducts::class)
        ->assertActionHidden(TestAction::make('import')->table());

    expect(Product::query()->count())->toBe(0);
});

it('offers the import to an inventory manager', function () {
    Livewire::test(ListProducts::class)
        ->assertActionVisible(TestAction::make('import')->table());
});

it('describes every column it can map', function () {
    $columns = collect(ProductImporter::getColumns())->map->getName();

    expect($columns->all())->toBe(IMPORT_COLUMNS);
});
