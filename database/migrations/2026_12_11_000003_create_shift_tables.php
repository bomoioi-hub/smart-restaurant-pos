<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 10)->default('open')->index(); // open|closed
            $table->timestamp('opened_at');
            $table->unsignedBigInteger('opening_cash');
            $table->string('opening_note')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('expected_cash')->nullable();
            $table->bigInteger('actual_cash')->nullable();
            $table->bigInteger('cash_difference')->nullable();
            $table->string('closing_note')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('shift_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cashier_shift_id')->constrained()->restrictOnDelete();
            $table->string('type', 20); // cash_in|cash_out|expense
            $table->unsignedBigInteger('amount');
            $table->string('description');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['cashier_shift_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_transactions');
        Schema::dropIfExists('cashier_shifts');
    }
};
