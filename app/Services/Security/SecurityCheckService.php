<?php

namespace App\Services\Security;

use App\Models\Authorization;
use App\Models\BackupHistory;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Support\Str;

/**
 * Pemeriksaan kesiapan keamanan instalasi. Dipakai halaman Sistem > Keamanan dan
 * perintah `php artisan pos:security-check`. Setiap hasil berstatus pass, warn,
 * atau fail, disertai saran perbaikan dalam bahasa sederhana.
 */
class SecurityCheckService
{
    /** @return array<int, array{key:string, label:string, status:string, message:string}> */
    public function run(): array
    {
        $checks = [];
        $add = function (string $key, string $label, string $status, string $message) use (&$checks) {
            $checks[] = compact('key', 'label', 'status', 'message');
        };

        $env = (string) config('app.env');
        $debug = (bool) config('app.debug');
        $add('app_env', 'Mode aplikasi', $env === 'production' ? 'pass' : 'warn',
            $env === 'production' ? 'APP_ENV=production.' : "APP_ENV={$env}. Untuk operasional toko, ubah menjadi production.");
        $add('app_debug', 'Mode debug', ! $debug ? 'pass' : ($env === 'production' ? 'fail' : 'warn'),
            ! $debug ? 'APP_DEBUG=false.' : 'APP_DEBUG=true menampilkan detail galat (termasuk isi konfigurasi) ke pengguna. Ubah menjadi false.');
        $add('app_key', 'Kunci enkripsi aplikasi', filled(config('app.key')) ? 'pass' : 'fail',
            filled(config('app.key')) ? 'APP_KEY terisi.' : 'APP_KEY kosong. Jalankan: php artisan key:generate');

        $db = config('database.connections.'.config('database.default'));
        if (in_array($db['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            $root = ($db['username'] ?? '') === 'root';
            $empty = ($db['password'] ?? '') === '' || ($db['password'] ?? null) === null;
            $add('db_user', 'Akun database', $root && $empty ? 'fail' : ($root ? 'warn' : 'pass'), match (true) {
                $root && $empty => 'Aplikasi memakai akun root MySQL tanpa password (bawaan XAMPP). Buat user khusus dengan password (lihat INSTALLATION.md).',
                $root => 'Aplikasi memakai akun root. Sebaiknya buat user database khusus aplikasi.',
                default => 'Memakai user database khusus.',
            });
        }

        $mustChange = User::where('is_active', true)->where('must_change_password', true)->pluck('username');
        $add('default_passwords', 'Password awal', $mustChange->isEmpty() ? 'pass' : 'warn',
            $mustChange->isEmpty() ? 'Tidak ada akun aktif yang masih memakai password awal.' : 'Akun berikut belum mengganti password awal: '.$mustChange->join(', ').'.');

        $approvers = User::with('role.permissions')->where('is_active', true)->whereNull('pin_hash')->get()
            ->filter(fn (User $u) => collect(Authorization::PERMISSIONS)->contains(fn ($p) => $u->hasPermission($p)))
            ->reject(fn (User $u) => $u->role?->name === PermissionCatalog::SUPER_ADMIN)->pluck('username');
        $add('approver_pins', 'PIN persetujuan', $approvers->isEmpty() ? 'pass' : 'warn',
            $approvers->isEmpty() ? 'Semua penyetuju diskon/void/refund sudah memiliki PIN.' : 'Belum membuat PIN persetujuan: '.$approvers->join(', ').'. Tanpa PIN, mereka tidak bisa menyetujui di kasir.');

        $last = BackupHistory::where('status', 'success')->whereIn('type', ['manual', 'scheduled'])->latest('id')->first();
        $add('backup_recent', 'Backup terbaru', match (true) {
            $last === null => 'fail',
            $last->created_at->lt(now()->subDays(2)) => 'warn',
            default => 'pass',
        }, $last === null ? 'Belum pernah ada backup. Buat backup sekarang dan jadwalkan backup harian.'
            : 'Terakhir '.$last->created_at->diffForHumans().($last->verified_at ? ', sudah diverifikasi.' : ', belum diverifikasi.')
            .($last->created_at->lt(now()->subDays(2)) ? ' Jadwalkan backup harian (scripts\\register-backup-task.bat).' : ''));

        $backupPath = realpath((string) config('pos.backup.path')) ?: (string) config('pos.backup.path');
        $public = realpath(public_path()) ?: public_path();
        $add('backup_location', 'Lokasi backup', Str::startsWith($backupPath, $public) ? 'fail' : 'pass',
            Str::startsWith($backupPath, $public) ? 'Folder backup berada di dalam public sehingga bisa diunduh siapa saja. Pindahkan BACKUP_PATH.' : 'Folder backup di luar folder public.');

        $add('env_exposed', 'File .env', is_file(public_path('.env')) ? 'fail' : 'pass',
            is_file(public_path('.env')) ? 'Ada file .env di folder public! Hapus segera dan ganti semua kunci.' : 'File .env tidak berada di folder public.');

        $https = Str::startsWith((string) config('app.url'), 'https://');
        $secure = (bool) config('session.secure');
        $add('session_cookie', 'Cookie sesi', $https && ! $secure ? 'warn' : 'pass', match (true) {
            $https && ! $secure => 'Situs memakai HTTPS tetapi SESSION_SECURE_COOKIE belum true.',
            $https => 'Cookie sesi hanya dikirim lewat HTTPS.',
            default => 'Aplikasi diakses lewat HTTP (jaringan lokal). Bila dibuka dari internet, wajib HTTPS dan SESSION_SECURE_COOKIE=true.',
        });

        $pending = $this->pendingMigrations();
        $add('migrations', 'Struktur database', $pending === 0 ? 'pass' : 'fail', match (true) {
            $pending === 0 => 'Semua migration sudah dijalankan.',
            $pending < 0 => 'Tabel migrations tidak ditemukan. Jalankan: php artisan migrate --force',
            default => "{$pending} migration belum dijalankan. Jalankan: php artisan migrate --force",
        });

        $writable = is_writable(storage_path()) && is_writable(base_path('bootstrap/cache'));
        $add('storage', 'Folder storage', $writable ? 'pass' : 'fail',
            $writable ? 'storage dan bootstrap/cache dapat ditulis.' : 'storage atau bootstrap/cache tidak dapat ditulis aplikasi.');

        $aiKey = (string) config('ai.key');
        if ($aiKey !== '') {
            $add('ai_key', 'Kunci layanan AI lokal', strlen($aiKey) >= 24 ? 'pass' : 'warn',
                strlen($aiKey) >= 24 ? 'AI_ENGINE_KEY cukup panjang.' : 'AI_ENGINE_KEY terlalu pendek; gunakan kunci dari scripts\\setup-ai.bat.');
        }

        return $checks;
    }

    /** @return array{pass:int, warn:int, fail:int} */
    public function summary(array $checks): array
    {
        $c = collect($checks)->countBy('status');

        return ['pass' => $c['pass'] ?? 0, 'warn' => $c['warn'] ?? 0, 'fail' => $c['fail'] ?? 0];
    }

    private function pendingMigrations(): int
    {
        $migrator = app('migrator');
        if (! $migrator->repositoryExists()) {
            return -1;
        }
        $files = $migrator->getMigrationFiles([database_path('migrations')]);
        $ran = $migrator->getRepository()->getRan();

        return count(array_diff(array_keys($files), $ran));
    }
}
