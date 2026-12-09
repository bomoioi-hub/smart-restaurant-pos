<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pembelian: purchase order → penerimaan barang (draft → divalidasi) → pembayaran
 * dan retur supplier. Stok bertambah HANYA saat penerimaan divalidasi.
 * Kuantitas dalam satuan pembelian (DECIMAL), harga dalam Rupiah utuh per satuan pembelian.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('po_number', 30)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('draft')->index(); // draft|ordered|partially_received|received|cancelled
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->string('invoice_number', 60)->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->unsignedBigInteger('returned_amount')->default(0);
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->string('payment_status', 10)->default('unpaid')->index(); // unpaid|partial|paid
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('ordered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('ingredient_units')->restrictOnDelete();
            $table->decimal('quantity', 18, 4);
            $table->decimal('factor_to_base', 18, 6); // snapshot konversi saat dipesan
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('line_total');
            $table->decimal('received_quantity', 18, 4)->default(0);
            $table->decimal('returned_quantity', 18, 4)->default(0);
        });

        Schema::create('purchase_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number', 30)->unique();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('draft'); // draft|validated|cancelled
            $table->date('received_date');
            $table->string('delivery_note', 60)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 4); // satuan pembelian
            $table->decimal('quantity_base', 18, 4);
            $table->decimal('unit_cost_base', 18, 4);
            $table->date('expiry_date')->nullable()->index();
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_number', 30)->unique();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('method', 20); // cash|transfer|other
            $table->date('paid_date');
            $table->string('reference_no', 100)->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('paid_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_number', 30)->unique();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->date('return_date');
            $table->string('reason', 255);
            $table->unsignedBigInteger('amount');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 4);
            $table->decimal('quantity_base', 18, 4);
            $table->unsignedBigInteger('amount');
        });
    }

    public function down(): void
    {
        foreach (['purchase_return_items', 'purchase_returns', 'supplier_payments', 'purchase_receipt_items', 'purchase_receipts', 'purchase_items', 'purchases'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
