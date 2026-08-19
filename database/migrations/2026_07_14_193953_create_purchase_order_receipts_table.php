<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A receipt is one delivery arriving against one purchase order: the van turned up, these
 * things were on it, this person booked them in.
 *
 * It exists for two reasons. It makes the history readable ("what actually arrived on the
 * third?"), and it is where duplicate submission protection lives: `idempotency_key` is
 * unique, so the same delivery cannot be booked in twice by a double-clicked button or a
 * replayed request. The second attempt collides with the index and is recognised as the
 * receipt that has already been applied, rather than doubling the stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key')->unique();
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();

            $table->index(['purchase_order_id', 'received_at']);
        });

        Schema::create('purchase_order_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            // One line of an order can only appear once on a single delivery.
            $table->unique(['purchase_order_receipt_id', 'purchase_order_item_id'], 'receipt_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_receipt_items');
        Schema::dropIfExists('purchase_order_receipts');
    }
};
