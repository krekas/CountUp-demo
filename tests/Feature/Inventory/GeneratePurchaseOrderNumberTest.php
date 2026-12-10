<?php

use App\Actions\Purchasing\GeneratePurchaseOrderNumber;
use App\Models\PurchaseOrder;

it('generates the next sequence after 9999 without reusing a number', function () {
    PurchaseOrder::factory()->create(['po_number' => 'PO-2026-9999']);
    PurchaseOrder::factory()->create(['po_number' => 'PO-2026-10000']);

    $next = app(GeneratePurchaseOrderNumber::class)(2026);

    // The highest sequence in 2026 is 10000, so the next number must be 10001 - not 10000
    // again. A lexicographic sort of po_number ranks 'PO-2026-9999' above 'PO-2026-10000'
    // and hands out 10000 a second time, which then collides on the unique index.
    expect($next)->toBe('PO-2026-10001')
        ->and(PurchaseOrder::query()->where('po_number', $next)->exists())->toBeFalse();
});

it('increments within the normal four-digit range', function () {
    PurchaseOrder::factory()->create(['po_number' => 'PO-2026-0007']);

    expect(app(GeneratePurchaseOrderNumber::class)(2026))->toBe('PO-2026-0008');
});

it('starts a fresh year at 0001', function () {
    expect(app(GeneratePurchaseOrderNumber::class)(2099))->toBe('PO-2099-0001');
});
