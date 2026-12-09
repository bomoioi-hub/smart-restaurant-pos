<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9: riwayat backup. File backup disimpan di storage/app/backups (di luar
 * folder public dan tidak pernah di-commit); tabel ini hanya mencatat metadata.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_histories', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 191)->unique();
            $table->string('driver', 20);
            $table->string('type', 20); // manual | scheduled | pre_restore
            $table->string('status', 20); // success | failed
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('checksum', 64)->nullable(); // sha256 file terkompresi
            $table->unsignedInteger('tables_count')->nullable();
            $table->unsignedBigInteger('rows_count')->nullable();
            $table->string('app_version', 20)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('restored_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_histories');
    }
};
