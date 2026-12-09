<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6: pengeluaran operasional (gaji, sewa, listrik, dll.).
 *
 * Pembelian bahan baku TIDAK dicatat di sini: biayanya masuk laporan laba rugi
 * melalui HPP saat bahan terjual. Pengeluaran kas kecil yang dicatat kasir di
 * shift otomatis membuat baris di tabel ini (shift_transaction_id) agar tidak
 * tercatat ganda atau terlewat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_number', 30)->unique();
            $table->date('expense_date')->index();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('payment_method', 20); // cash|transfer|other
            $table->string('description', 255);
            $table->string('reference_no', 60)->nullable();
            $table->foreignId('shift_transaction_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('recorded'); // recorded|cancelled
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'expense_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }
};
