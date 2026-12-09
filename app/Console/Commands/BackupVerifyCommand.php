<?php

namespace App\Console\Commands;

use App\Models\BackupHistory;
use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

/** php artisan pos:backup:verify [file] — tanpa argumen: backup terakhir yang berhasil. */
class BackupVerifyCommand extends Command
{
    protected $signature = 'pos:backup:verify {file? : nama file atau path backup}';

    protected $description = 'Periksa keutuhan file backup (checksum dan isi)';

    public function handle(BackupService $backups): int
    {
        $path = $this->resolvePath($this->argument('file'));
        if ($path === null) {
            $this->error('Belum ada backup yang berhasil.');

            return self::FAILURE;
        }
        $history = BackupHistory::where('filename', basename($path))->first();
        $result = $backups->verify($path, $history?->checksum);
        if ($result['ok'] && $history) {
            $history->forceFill(['verified_at' => now()])->save();
        }
        $result['ok'] ? $this->info($result['message']) : $this->error($result['message']);

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }

    private function resolvePath(?string $file): ?string
    {
        if ($file === null) {
            return BackupHistory::where('status', 'success')->latest('id')->first()?->path();
        }

        return is_file($file) ? $file : config('pos.backup.path').DIRECTORY_SEPARATOR.basename($file);
    }
}
