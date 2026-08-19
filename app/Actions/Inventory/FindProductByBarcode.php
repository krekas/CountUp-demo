<?php

namespace App\Actions\Inventory;

use App\Models\Product;

/**
 * Turns whatever a scanner (or a thumb) put in the box into a product.
 *
 * A handheld scanner is just a keyboard: it types the barcode and presses enter. So the
 * same box has to cope with somebody typing a SKU instead, which is what people do when
 * the label has worn off. The barcode is tried first, because that is what the scanner
 * sends and it is unique; the SKU is the fallback, and it is unique too.
 *
 * Nothing is guessed. An unrecognised code returns null rather than the nearest match: in
 * a warehouse, the wrong product confidently identified is worse than no product at all.
 */
class FindProductByBarcode
{
    public function __invoke(string $code): ?Product
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        return Product::query()
            ->where('barcode', $code)
            ->orWhere('sku', $code)
            // A barcode match beats a SKU match, in the impossible case that one product's
            // SKU is another product's barcode.
            ->orderByRaw('case when barcode = ? then 0 else 1 end', [$code])
            ->first();
    }
}
