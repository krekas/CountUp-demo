<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A sheet of shelf labels, ready for the printer.
 *
 * The labels carry the barcode the warehouse will actually scan, plus the things a person
 * needs when the scanner is flat: the name, the SKU, the storage location, and the minimum
 * level, so anybody walking past a shelf can see whether it is running out.
 */
class ProductLabelController extends Controller
{
    public function __invoke(Request $request): View
    {
        Gate::authorize('viewAny', Product::class);

        $ids = collect(explode(',', (string) $request->query('products')))
            ->map(fn (string $id): int => (int) trim($id))
            ->filter()
            ->take(200);

        $products = Product::query()
            ->whereKey($ids)
            ->orderBy('name')
            ->get();

        return view('products.labels', ['products' => $products]);
    }
}
