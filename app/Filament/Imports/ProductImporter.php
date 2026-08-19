<?php

namespace App\Filament\Imports;

use App\Actions\Inventory\AdjustProductStock;
use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Bulk-loading the catalogue from a supplier's price list or a spreadsheet.
 *
 * The rules, all of them deliberate:
 *
 * - **A bad row does not sink the file.** Valid rows are imported and the failures come back
 *   as a CSV of exactly the rows that failed, each with its reason. A price list with three
 *   typos in it should import the other four hundred products, not be rejected outright.
 * - **The SKU is the product's identity.** A row whose SKU already exists updates that
 *   product, which is how a supplier's new price list gets applied. A row whose barcode
 *   belongs to a *different* product is rejected: a barcode can only ever point at one thing.
 * - **An unknown category is created.** A category is only a way of grouping the catalogue,
 *   and inventing one costs nothing.
 * - **An unknown supplier is not.** A supplier is a company with an account, an address and a
 *   lead time. Inventing one from a name in a spreadsheet would produce a supplier nobody
 *   could actually order from, so the row is rejected and says why.
 * - **Initial stock is a movement, not a number.** Imported stock arrives on the shelf through
 *   `AdjustProductStock`, like every other unit, so it carries an audit record saying where it
 *   came from. It is only applied to products the import creates: re-importing a price list
 *   must never silently re-stock the warehouse.
 */
class ProductImporter extends Importer
{
    protected static ?string $model = Product::class;

    /**
     * Whether this row is creating the product, which is the only case in which its initial
     * stock should be put on the shelf.
     */
    protected bool $isNewProduct = false;

    /**
     * @return array<int, ImportColumn>
     */
    public static function getColumns(): array
    {
        return [
            ImportColumn::make('sku')
                ->label('SKU')
                ->requiredMapping()
                ->rules(['required', 'string', 'max:255'])
                ->example('ONG-PAN-750')
                ->helperText('Identifies the product. A SKU that already exists is updated rather than duplicated.'),

            ImportColumn::make('name')
                ->requiredMapping()
                ->rules(['required', 'string', 'max:255'])
                ->example('Onga Pantera Pump 0.75HP'),

            ImportColumn::make('barcode')
                ->ignoreBlankState()
                ->rules(['nullable', 'string', 'max:255'])
                ->example('9312345678907'),

            ImportColumn::make('category')
                ->requiredMapping()
                ->rules(['required', 'string', 'max:255'])
                ->example('Pumps')
                ->helperText('Matched by name. A category that does not exist yet is created.')
                ->fillRecordUsing(function (Product $record, string $state): void {
                    $name = trim($state);

                    $record->category_id = Category::query()->firstOrCreate(
                        ['name' => $name],
                        ['slug' => Str::slug($name), 'is_active' => true],
                    )->getKey();
                }),

            ImportColumn::make('brand')
                ->ignoreBlankState()
                ->rules(['nullable', 'string', 'max:255'])
                ->example('Onga'),

            ImportColumn::make('preferred_supplier')
                ->label('Preferred supplier')
                ->rules(['nullable', 'string', 'max:255'])
                ->example('Poolrite Distribution')
                ->helperText('Matched by name. A supplier that does not exist is rejected, never invented.')
                ->fillRecordUsing(function (Product $record, ?string $state): void {
                    $name = trim((string) $state);

                    if ($name === '') {
                        $record->preferred_supplier_id = null;

                        return;
                    }

                    $supplier = Supplier::query()->firstWhere('name', $name);

                    if ($supplier === null) {
                        throw ValidationException::withMessages([
                            'preferred_supplier' => "There is no supplier called \"{$name}\". Add the supplier first, so that it has an account and a lead time.",
                        ]);
                    }

                    $record->preferred_supplier_id = $supplier->getKey();
                }),

            ImportColumn::make('supplier_product_code')
                ->label('Supplier product code')
                ->ignoreBlankState()
                ->rules(['nullable', 'string', 'max:255'])
                ->example('PAN075'),

            ImportColumn::make('unit')
                ->ignoreBlankState()
                ->rules(['nullable', 'string', 'max:255'])
                ->example('item'),

            ImportColumn::make('storage_location')
                ->label('Storage location')
                ->ignoreBlankState()
                ->rules(['nullable', 'string', 'max:255'])
                ->example('A-12-3'),

            // Deliberately not ->numeric(): that cast strips whatever it does not understand,
            // so "seven hundred" would quietly become 0.00. Validating the raw cell instead
            // means a price that is not a price is rejected and reported, not silently zeroed.
            ImportColumn::make('purchase_price')
                ->label('Purchase price')
                ->requiredMapping()
                ->rules(['required', 'numeric', 'min:0'])
                ->example('749.00'),

            ImportColumn::make('selling_price')
                ->label('Selling price')
                ->ignoreBlankState()
                ->rules(['nullable', 'numeric', 'min:0'])
                ->example('1099.00'),

            ImportColumn::make('minimum_stock_level')
                ->label('Minimum stock level')
                ->ignoreBlankState()
                ->rules(['nullable', 'integer', 'min:0'])
                ->example('4'),

            ImportColumn::make('default_reorder_quantity')
                ->label('Default reorder quantity')
                ->ignoreBlankState()
                ->rules(['nullable', 'integer', 'min:1'])
                ->example('10'),

            // Not a column on the product: it becomes an opening stock movement instead, so
            // it is deliberately kept off the record itself.
            ImportColumn::make('initial_stock')
                ->label('Initial stock')
                ->rules(['nullable', 'integer', 'min:0'])
                ->example('12')
                ->helperText('Only applied to products this import creates, and recorded as a stock movement.')
                ->fillRecordUsing(fn (): null => null),
        ];
    }

    public function resolveRecord(): ?Product
    {
        $sku = trim((string) ($this->data['sku'] ?? ''));

        $product = Product::query()->firstWhere('sku', $sku);

        $this->isNewProduct = $product === null;

        return $product ?? new Product(['sku' => $sku]);
    }

    /**
     * The rules that need the database rather than the shape of the value.
     *
     * @return array<string, array<mixed>>
     */
    public function getValidationRules(): array
    {
        return [
            ...parent::getValidationRules(),

            // A product may keep its own barcode on re-import, but never take one that
            // already points at a different product.
            'barcode' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('products', 'barcode')->ignore($this->record?->exists ? $this->record->getKey() : null),
            ],
        ];
    }

    protected function afterSave(): void
    {
        $initialStock = (int) ($this->data['initial_stock'] ?? 0);

        if (! $this->isNewProduct || $initialStock < 1) {
            return;
        }

        // Stock never simply appears. Even on an import it arrives as a movement that says
        // where it came from.
        app(AdjustProductStock::class)(
            product: $this->record,
            user: $this->import->user,
            type: StockMovementType::Initial,
            quantity: $initialStock,
            reference: "Import #{$this->import->getKey()}",
            notes: 'Opening balance from the product import.',
        );
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Your product import has completed and '.Number::format($import->successful_rows).' '.str('row')->plural($import->successful_rows).' imported.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' '.Number::format($failedRowsCount).' '.str('row')->plural($failedRowsCount).' failed, and can be downloaded above.';
        }

        return $body;
    }
}
