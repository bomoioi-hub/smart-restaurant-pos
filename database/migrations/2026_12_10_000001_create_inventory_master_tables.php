<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master inventori: satuan, kategori bahan, supplier, bahan baku, dan konversi
 * satuan khusus per bahan. Kuantitas dan biaya per satuan dasar memakai
 * DECIMAL(18,4); tidak ada kolom float.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredient_units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 50);
            // mass | volume | count | package (kemasan: faktor ditentukan per bahan)
            $table->string('dimension', 10)->index();
            // Faktor ke satuan dasar dimensinya (g, ml, pcs); null untuk kemasan.
            $table->decimal('factor_to_base', 18, 6)->nullable();
            $table->boolean('is_base')->default(false);
            $table->timestamps();
        });

        Schema::create('ingredient_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('contact_person', 100)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->unsignedSmallInteger('lead_time_days')->default(1);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ingredient_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('base_unit_id')->constrained('ingredient_units')->restrictOnDelete();
            $table->foreignId('default_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            // Saldo turunan: hanya StockService yang boleh mengubah dua kolom ini.
            $table->decimal('current_stock', 18, 4)->default(0);
            $table->decimal('average_cost', 18, 4)->default(0);
            $table->decimal('min_stock', 18, 4)->default(0);
            $table->decimal('max_stock', 18, 4)->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index('name');
        });

        Schema::create('ingredient_unit_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('ingredient_units')->restrictOnDelete();
            $table->decimal('factor_to_base', 18, 6);
            $table->timestamps();

            $table->unique(['ingredient_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ingredient_unit_conversions');
        Schema::dropIfExists('ingredients');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('ingredient_categories');
        Schema::dropIfExists('ingredient_units');
    }
};
