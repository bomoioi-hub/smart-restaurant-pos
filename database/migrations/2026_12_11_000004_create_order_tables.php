<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pesanan, item, pembayaran, refund, dan otorisasi. Semua nilai uang BIGINT
 * Rupiah utuh. Pesanan yang sudah dibayar tidak pernah dihapus; statusnya berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authorizations', function (Blueprint $table) {
            $table->id();
            $table->string('action', 20); // discount|void|refund
            $table->string('token_hash', 64)->unique();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 30)->unique();
            $table->foreignId('parent_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('order_type', 20); // dine_in|takeaway|delivery
            $table->string('status', 20)->index(); // held|open|paid|void|refunded|partially_refunded
            $table->foreignId('dining_table_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name', 100)->nullable();
            $table->foreignId('cashier_shift_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('notes', 500)->nullable();

            $table->unsignedBigInteger('item_discount_total')->default(0);
            $table->unsignedBigInteger('subtotal')->default(0); // setelah diskon item
            $table->string('discount_type', 10)->nullable(); // percent|amount
            $table->decimal('discount_value', 15, 2)->nullable();
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->foreignId('discount_authorization_id')->nullable()->constrained('authorizations')->nullOnDelete();
            $table->decimal('service_charge_rate', 5, 2)->default(0);
            $table->unsignedBigInteger('service_charge_amount')->default(0);
            $table->boolean('service_charge_taxable')->default(true);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->bigInteger('rounding_amount')->default(0);
            $table->unsignedBigInteger('grand_total')->default(0);
            $table->unsignedBigInteger('paid_total')->default(0);
            $table->unsignedBigInteger('change_total')->default(0);
            $table->unsignedBigInteger('refunded_total')->default(0);

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('void_authorization_id')->nullable()->constrained('authorizations')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name', 150);
            $table->string('variant_name', 100)->nullable();
            $table->unsignedBigInteger('unit_price'); // harga produk + selisih varian
            $table->unsignedBigInteger('modifiers_price')->default(0); // per unit
            $table->unsignedInteger('quantity');
            $table->string('discount_type', 10)->nullable();
            $table->decimal('discount_value', 15, 2)->nullable();
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('line_total');
            $table->decimal('cost_total', 18, 4)->default(0); // HPP saat stok dikurangi
            // Kebutuhan bahan per unit beserta biaya saat submit: dasar pembalikan stok yang akurat.
            $table->json('stock_snapshot')->nullable();
            $table->boolean('stock_deducted')->default(false);
            $table->unsignedInteger('refunded_quantity')->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('order_item_modifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_modifier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('name', 100);
            $table->unsignedBigInteger('price');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('refund_number', 30)->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('reason');
            $table->boolean('restock');
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();
            $table->foreignId('cashier_shift_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('authorization_id')->nullable()->constrained('authorizations')->nullOnDelete();
            $table->foreignId('refunded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('refund_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('amount');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();
            $table->foreignId('cashier_shift_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10)->default('payment'); // payment|refund
            $table->unsignedBigInteger('amount'); // nilai yang dibebankan (tanpa kembalian)
            $table->unsignedBigInteger('tendered_amount')->nullable(); // uang diterima (tunai)
            $table->unsignedBigInteger('change_amount')->default(0);
            $table->string('reference_no', 100)->nullable();
            $table->foreignId('refund_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['cashier_shift_id', 'type']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('refund_items');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('order_item_modifiers');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('authorizations');
    }
};
