<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * State that stops the same alert being raised twice.
 *
 * `products.stock_alert_status` remembers the condition a product was last alerted
 * about, so a product that sits low on stock for a fortnight is announced once, not
 * every time the alerts are checked. It is cleared when the product recovers, which
 * arms the alert again for the next genuine transition.
 *
 * `purchase_orders.overdue_notified_at` does the same job for a late delivery.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('stock_alert_status')->nullable()->after('discontinued_at');
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->timestamp('overdue_notified_at')->nullable()->after('received_at');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('stock_alert_status');
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn('overdue_notified_at');
        });
    }
};
