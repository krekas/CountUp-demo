<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shelf labels</title>
    <style>
        :root { color-scheme: light; }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 1.5rem;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Helvetica, Arial, sans-serif;
            color: #18181b;
            background: #f4f4f5;
        }

        .sheet {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 1rem;
            max-width: 1100px;
            margin: 0 auto;
        }

        .label {
            background: #fff;
            border: 1px solid #d4d4d8;
            border-radius: .5rem;
            padding: .9rem;
            display: flex;
            flex-direction: column;
            gap: .5rem;
            break-inside: avoid;
        }

        .name { font-weight: 700; font-size: 1rem; line-height: 1.3; }
        .sku { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .95rem; letter-spacing: .04em; }

        .meta { display: flex; justify-content: space-between; font-size: .75rem; color: #52525b; }
        .meta strong { color: #18181b; }

        .barcode { text-align: center; margin-top: auto; }
        .barcode svg { max-width: 100%; height: auto; }
        .digits { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .8rem; letter-spacing: .18em; }
        .no-barcode { font-size: .75rem; color: #71717a; text-align: center; padding: 1rem 0; }

        .print-button {
            position: fixed; top: 1rem; right: 1rem;
            padding: .5rem 1rem; font: inherit;
            background: #18181b; color: #fff;
            border: 0; border-radius: .375rem; cursor: pointer;
        }

        @media print {
            body { padding: 0; background: #fff; }
            .print-button { display: none; }
            .label { border-color: #a1a1aa; }
        }
    </style>
</head>
<body>
    <button class="print-button" onclick="window.print()">Print</button>

    <div class="sheet">
        @forelse ($products as $product)
            <div class="label">
                <div class="name">{{ $product->name }}</div>
                <div class="sku">{{ $product->sku }}</div>

                <div class="meta">
                    <span>Location <strong>{{ $product->storage_location ?? '—' }}</strong></span>
                    <span>Minimum <strong>{{ $product->minimum_stock_level }}</strong></span>
                </div>

                <div class="barcode">
                    @if ($product->barcode)
                        <x-ean13-barcode :barcode="$product->barcode" :height="50" />
                        <div class="digits">{{ $product->barcode }}</div>
                    @else
                        <div class="no-barcode">No barcode — look it up by SKU</div>
                    @endif
                </div>
            </div>
        @empty
            <p>No products selected.</p>
        @endforelse
    </div>
</body>
</html>
