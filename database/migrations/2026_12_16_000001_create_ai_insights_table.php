<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8: insight bisnis. Setiap baris menyimpan ringkasan fakta (angka agregat),
 * insight lokal berbasis aturan yang selalu tersedia, dan interpretasi cloud bila
 * diaktifkan. Data pelanggan tidak pernah masuk ke ringkasan fakta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_insights', function (Blueprint $table) {
            $table->id();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('facts_hash', 64)->index();
            $table->json('facts');
            $table->text('local_text');
            $table->string('route', 20); // local | cloud | fallback
            $table->string('provider', 30)->nullable();
            $table->string('model', 60)->nullable();
            $table->text('cloud_text')->nullable();
            $table->json('unverified_numbers')->nullable();
            $table->string('fallback_reason', 255)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_insights');
    }
};
