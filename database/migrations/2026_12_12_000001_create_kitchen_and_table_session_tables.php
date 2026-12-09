<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kitchen Display System dan riwayat pemakaian meja.
 * Satu pesanan dapat memiliki beberapa tiket dapur (kiriman awal + tambahan item).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kitchen_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('ticket_number', 40)->unique();
            $table->unsignedSmallInteger('sequence');
            $table->string('status', 20)->default('pending'); // pending|cooking|ready|served|cancelled
            $table->timestamp('received_at');
            $table->timestamp('cooking_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'received_at']);
            $table->index('updated_at');
        });

        Schema::create('kitchen_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kitchen_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 255);
            $table->unsignedInteger('quantity');
            $table->string('modifiers', 500)->nullable();
            $table->string('notes', 255)->nullable();
        });

        Schema::create('table_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dining_table_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 20)->nullable(); // paid|moved|merged|void
            $table->timestamps();

            $table->index(['dining_table_id', 'ended_at']);
            $table->index(['order_id', 'ended_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('merged_into_order_id')->nullable()->after('parent_order_id')->constrained('orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merged_into_order_id');
        });
        Schema::dropIfExists('table_sessions');
        Schema::dropIfExists('kitchen_order_items');
        Schema::dropIfExists('kitchen_orders');
    }
};
