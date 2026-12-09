<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;
use Throwable;

/**
 * php artisan pos:backup [--type=manual|scheduled] [--prune[=30]]
 * Dipakai juga oleh Windows Task Scheduler (scripts\register-backup-task.bat).
 */
class BackupCommand extends Command
{
    protected $signature = 'pos:backup {--type=manual : manual atau scheduled} {--prune= : simpan hanya N backup terbaru}';

    protected $description = 'Buat backup database ke storage/app/backups (tidak pernah dikirim ke GitHub)';

    public function handle(BackupService $backups): int
    {
        $type = in_array($this->option('type'), ['manual', 'scheduled'], true) ? $this->option('type') : 'manual';
        try {
            $h = $backups->create($type);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $check = $backups->verify($h->path(), $h->checksum);
        if ($check['ok']) {
            $h->forceFill(['verified_at' => now()])->save();
        }
        $this->info("Backup dibuat: {$h->filename}");
        $this->line(sprintf('  %d tabel, %d baris, %s KB, %d ms. %s', $h->tables_count, $h->rows_count, number_format($h->size_bytes / 1024, 1), $h->duration_ms, $check['message']));

        if ($this->option('prune') !== null) {
            $keep = (int) ($this->option('prune') ?: config('pos.backup.keep'));
            $deleted = $backups->prune($keep);
            $this->line("  Backup lama dihapus: {$deleted} (disimpan {$keep} terbaru).");
        }

        return $check['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
