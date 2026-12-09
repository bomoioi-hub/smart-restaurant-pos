<?php

namespace App\Console\Commands;

use App\Models\BackupHistory;
use App\Services\Backup\BackupService;
use Illuminate\Console\Command;
use Throwable;

/**
 * php artisan pos:restore {file}
 *
 * Mengganti SELURUH isi database dengan isi backup. Sengaja hanya tersedia di
 * terminal (tidak di web). Sebelum mengganti, backup pengaman dibuat otomatis dan
 * aplikasi masuk mode pemeliharaan agar tidak ada transaksi selama proses.
 */
class RestoreCommand extends Command
{
    protected $signature = 'pos:restore {file : nama file atau path backup} {--force : lewati konfirmasi (untuk otomatisasi/test)}';

    protected $description = 'Pulihkan database dari file backup (membuat backup pengaman lebih dulu)';

    public function handle(BackupService $backups): int
    {
        $file = $this->argument('file');
        $path = is_file($file) ? $file : config('pos.backup.path').DIRECTORY_SEPARATOR.basename($file);
        $check = $backups->verify($path, BackupHistory::where('filename', basename($path))->value('checksum'));
        if (! $check['ok']) {
            $this->error($check['message']);

            return self::FAILURE;
        }
        $this->warn('PERHATIAN: seluruh data saat ini akan diganti dengan isi backup berikut.');
        $this->line("  File   : {$path}");
        $this->line("  Dibuat : {$check['header']['created_at']} (versi aplikasi {$check['header']['app_version']})");
        $this->line("  Isi    : {$check['tables']} tabel, {$check['rows']} baris");
        if (! $this->option('force')) {
            $answer = $this->ask('Ketik PULIHKAN untuk melanjutkan');
            if ($answer !== 'PULIHKAN') {
                $this->info('Dibatalkan. Tidak ada data yang berubah.');

                return self::FAILURE;
            }
        }

        $wasDown = app()->isDownForMaintenance();
        if (! $wasDown) {
            $this->callSilently('down', ['--retry' => 60]);
        }
        try {
            $result = $backups->restore($path);
        } catch (Throwable $e) {
            $this->error('Restore gagal: '.$e->getMessage());
            $this->line('Backup pengaman (pre_restore) ada di folder backup bila perlu dikembalikan.');

            return self::FAILURE;
        } finally {
            $this->callSilently('cache:clear');
            if (! $wasDown) {
                $this->callSilently('up');
            }
        }
        $this->info("Restore selesai: {$result['tables']} tabel, {$result['rows']} baris.");
        $this->line("Backup pengaman sebelum restore: {$result['safety']->filename}");
        $this->line('Semua pengguna perlu login ulang.');

        return self::SUCCESS;
    }
}
