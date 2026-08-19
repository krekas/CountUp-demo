<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $purchaseOrder->po_number }} — {{ $company['name'] }}</title>
    <style>
        :root { color-scheme: light; }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 2.5rem;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Helvetica, Arial, sans-serif;
            font-size: 14px;
            line-height: 1.5;
            color: #18181b;
            background: #fff;
        }

        .sheet { max-width: 820px; margin: 0 auto; }

        header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 2rem;
            padding-bottom: 1.5rem;
            border-bottom: 2px solid #18181b;
        }

        .company-name { font-size: 1.35rem; font-weight: 700; margin: 0 0 .35rem; }
        .muted { color: #52525b; }
        .doc-title { text-align: right; }
        .doc-title h2 { margin: 0; font-size: 1.75rem; letter-spacing: .02em; }
        .po-number { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.05rem; font-weight: 600; }

        .status {
            display: inline-block;
            margin-top: .5rem;
            padding: .15rem .6rem;
            border: 1px solid #a1a1aa;
            border-radius: 999px;
            font-size: .75rem;
            text-transform: uppercase;
            letter-spacing: .06em;
        }

        .panels { display: flex; gap: 2rem; margin: 1.75rem 0; }
        .panel { flex: 1; }
        .panel h3 {
            margin: 0 0 .5rem;
            font-size: .7rem;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: #71717a;
        }

        dl { display: grid; grid-template-columns: auto 1fr; gap: .2rem 1rem; margin: 0; }
        dt { color: #71717a; }
        dd { margin: 0; }

        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        thead th {
            text-align: left;
            padding: .55rem .6rem;
            background: #f4f4f5;
            border-bottom: 1px solid #d4d4d8;
            font-size: .7rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #52525b;
        }
        tbody td { padding: .6rem; border-bottom: 1px solid #e4e4e7; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .sku { display: block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .75rem; color: #71717a; }

        tfoot td { padding: .4rem .6rem; }
        tfoot .label { text-align: right; color: #52525b; }
        tfoot .grand td { border-top: 2px solid #18181b; font-weight: 700; font-size: 1.05rem; padding-top: .6rem; }

        .notes { margin-top: 2rem; }
        .notes h3 { font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; color: #71717a; margin: 0 0 .35rem; }

        footer { margin-top: 2.5rem; padding-top: 1rem; border-top: 1px solid #e4e4e7; font-size: .8rem; color: #71717a; }

        .print-button {
            position: fixed; top: 1rem; right: 1rem;
            padding: .5rem 1rem;
            font: inherit;
            background: #18181b; color: #fff;
            border: 0; border-radius: .375rem; cursor: pointer;
        }

        @media print {
            body { padding: 0; }
            .print-button { display: none; }
        }
    </style>
</head>
<body>
    <button class="print-button" onclick="window.print()">Print</button>

    <div class="sheet">
        <header>
            <div>
                <p class="company-name">{{ $company['name'] }}</p>
                <div class="muted">
                    <div>ABN {{ $company['abn'] }}</div>
                    <div>{{ $company['address'] }}</div>
                    <div>{{ $company['phone'] }} &middot; {{ $company['email'] }}</div>
                </div>
            </div>

            <div class="doc-title">
                <h2>Purchase Order</h2>
                <div class="po-number">{{ $purchaseOrder->po_number }}</div>
                <span class="status">{{ $purchaseOrder->status->getLabel() }}</span>
            </div>
        </header>

        <div class="panels">
            <div class="panel">
                <h3>Supplier</h3>
                <strong>{{ $purchaseOrder->supplier->name }}</strong>
                <div class="muted">
                    @if ($purchaseOrder->supplier->contact_name)
                        <div>Attn: {{ $purchaseOrder->supplier->contact_name }}</div>
                    @endif
                    <div>{{ $purchaseOrder->supplier->full_address }}</div>
                    @if ($purchaseOrder->supplier->email)
                        <div>{{ $purchaseOrder->supplier->email }}</div>
                    @endif
                    @if ($purchaseOrder->supplier->phone)
                        <div>{{ $purchaseOrder->supplier->phone }}</div>
                    @endif
                </div>
            </div>

            <div class="panel">
                <h3>Details</h3>
                <dl>
                    <dt>Order date</dt>
                    <dd>{{ $purchaseOrder->order_date->format('d/m/Y') }}</dd>

                    <dt>Expected</dt>
                    <dd>{{ $purchaseOrder->expected_delivery_date?->format('d/m/Y') ?? 'To be confirmed' }}</dd>

                    @if ($purchaseOrder->supplier->account_reference)
                        <dt>Account</dt>
                        <dd>{{ $purchaseOrder->supplier->account_reference }}</dd>
                    @endif

                    @if ($purchaseOrder->supplier_reference)
                        <dt>Your reference</dt>
                        <dd>{{ $purchaseOrder->supplier_reference }}</dd>
                    @endif

                    <dt>Raised by</dt>
                    <dd>{{ $purchaseOrder->creator->name }}</dd>
                </dl>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th class="num">Quantity</th>
                    <th class="num">Unit cost</th>
                    <th class="num">Line total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($purchaseOrder->items as $item)
                    <tr>
                        <td>
                            {{ $item->product->name }}
                            <span class="sku">{{ $item->product->sku }}@if ($item->product->supplier_product_code) &middot; their code {{ $item->product->supplier_product_code }}@endif</span>
                        </td>
                        <td class="num">{{ $item->quantity_ordered }}</td>
                        <td class="num">${{ number_format((float) $item->unit_cost, 2) }}</td>
                        <td class="num">${{ number_format((float) $item->line_total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="label">Subtotal</td>
                    <td class="num">${{ number_format((float) $purchaseOrder->subtotal, 2) }}</td>
                </tr>
                <tr>
                    <td colspan="3" class="label">GST ({{ number_format((float) config('poolstock.tax_rate') * 100, 0) }}%)</td>
                    <td class="num">${{ number_format((float) $purchaseOrder->tax, 2) }}</td>
                </tr>
                <tr class="grand">
                    <td colspan="3" class="label">Total</td>
                    <td class="num">${{ number_format((float) $purchaseOrder->total, 2) }}</td>
                </tr>
            </tfoot>
        </table>

        @if ($purchaseOrder->supplier_notes)
            <div class="notes">
                <h3>Notes</h3>
                <p>{{ $purchaseOrder->supplier_notes }}</p>
            </div>
        @endif

        <footer>
            Please quote {{ $purchaseOrder->po_number }} on your delivery docket and invoice.
            Deliveries to {{ $company['address'] }}.
        </footer>
    </div>
</body>
</html>
