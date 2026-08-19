<?php

use App\Http\Controllers\ProductLabelController;
use App\Http\Controllers\PurchaseOrderPrintController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('purchase-orders/{purchaseOrder}/print', PurchaseOrderPrintController::class)
    ->middleware('auth')
    ->name('purchase-orders.print');

Route::get('products/labels', ProductLabelController::class)
    ->middleware('auth')
    ->name('products.labels');
