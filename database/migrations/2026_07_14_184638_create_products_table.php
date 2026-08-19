<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('preferred_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('name');
            $table->string('sku')->unique();
            $table->string('barcode')->nullable()->unique();
            $table->string('brand')->nullable();
            $table->string('supplier_product_code')->nullable();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->string('unit')->default('item');
            $table->string('storage_location')->nullable();
            $table->decimal('purchase_price', 10, 2);
            $table->decimal('selling_price', 10, 2)->nullable();
            $table->integer('quantity_on_hand')->default(0);
            $table->unsignedInteger('minimum_stock_level')->default(0);
            $table->unsignedInteger('default_reorder_quantity')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamp('discontinued_at')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'discontinued_at']);
            $table->index(['quantity_on_hand', 'minimum_stock_level']);
            $table->index('brand');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
