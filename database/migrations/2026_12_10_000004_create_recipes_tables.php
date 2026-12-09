<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resep berversi. Resep dimiliki produk (resep dasar), varian (pengganti resep
 * dasar), atau topping/modifier (tambahan). Versi lama tidak pernah diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipes', function (Blueprint $table) {
            $table->id();
            $table->string('recipeable_type', 50);
            $table->unsignedBigInteger('recipeable_id');
            $table->unsignedInteger('version');
            $table->boolean('is_active')->default(false);
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['recipeable_type', 'recipeable_id', 'version']);
            $table->index(['recipeable_type', 'recipeable_id', 'is_active']);
        });

        Schema::create('recipe_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            // Jumlah dan satuan seperti yang diinput pengguna.
            $table->decimal('quantity', 18, 4);
            $table->foreignId('unit_id')->constrained('ingredient_units')->restrictOnDelete();
            // Jumlah dalam satuan dasar bahan, sebelum waste.
            $table->decimal('quantity_base', 18, 4);
            $table->decimal('waste_percentage', 5, 2)->default(0);
            $table->timestamps();

            $table->unique(['recipe_id', 'ingredient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_items');
        Schema::dropIfExists('recipes');
    }
};
