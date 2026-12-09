<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7: AI lokal (prakiraan penjualan dan kebutuhan stok).
 *
 * Hanya angka agregat harian dan hasil prakiraan yang disimpan; data pelanggan
 * tidak pernah dikirim ke layanan AI.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->index(['start_date', 'end_date']);
        });

        // Satu baris per pelatihan per target (pendapatan atau satu menu).
        Schema::create('ai_models', function (Blueprint $table) {
            $table->id();
            $table->uuid('run_id')->index();
            $table->string('target', 40); // revenue | product:{id}
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20); // ok | limited | insufficient
            $table->string('algorithm', 40)->nullable();
            $table->string('algorithm_kind', 20)->nullable(); // baseline | ml
            $table->string('engine_version', 20)->nullable();
            $table->unsignedSmallInteger('horizon');
            $table->date('data_start')->nullable();
            $table->date('data_end')->nullable();
            $table->unsignedInteger('n_days')->default(0);
            $table->unsignedSmallInteger('folds')->default(0);
            $table->decimal('wape', 10, 6)->nullable();
            $table->decimal('mae', 18, 4)->nullable();
            $table->decimal('skill_vs_seasonal_naive', 10, 6)->nullable();
            $table->json('interval')->nullable();
            $table->string('message', 255)->nullable();
            $table->json('notes')->nullable();
            $table->boolean('is_active')->default(false)->index();
            $table->foreignId('trained_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('trained_at');
            $table->timestamps();
            $table->index(['target', 'is_active']);
        });

        // Galat backtest setiap kandidat (baseline dan ML) untuk perbandingan jujur.
        Schema::create('ai_model_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_model_id')->constrained()->cascadeOnDelete();
            $table->string('candidate', 40);
            $table->string('kind', 20);
            $table->decimal('mae', 18, 4)->nullable();
            $table->decimal('rmse', 18, 4)->nullable();
            $table->decimal('wape', 10, 6)->nullable();
            $table->decimal('bias', 18, 4)->nullable();
            $table->unique(['ai_model_id', 'candidate']);
        });

        Schema::create('ai_forecasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_model_id')->constrained()->cascadeOnDelete();
            $table->date('forecast_date');
            $table->decimal('yhat', 18, 4);
            $table->decimal('lower', 18, 4)->nullable();
            $table->decimal('upper', 18, 4)->nullable();
            $table->unique(['ai_model_id', 'forecast_date']);
        });

        Schema::create('ai_prediction_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action', 30); // health | train
            $table->string('status', 20); // success | failed
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedSmallInteger('series_count')->default(0);
            $table->string('error', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_prediction_logs');
        Schema::dropIfExists('ai_forecasts');
        Schema::dropIfExists('ai_model_metrics');
        Schema::dropIfExists('ai_models');
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('holidays');
    }
};
