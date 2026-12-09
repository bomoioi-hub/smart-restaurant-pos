<?php

namespace App\Services\Backup;

use App\Models\BackupHistory;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Backup dan restore database tanpa alat eksternal (mysqldump tidak diperlukan).
 *
 * Format file (.ndjson.gz): setiap baris adalah satu objek JSON.
 *   {"t":"header", "format":"srpos-backup", "version":1, "driver":..., "app_version":..., "created_at":...}
 *   {"t":"table",  "name":..., "create":[...SQL pembuat tabel/indeks...], "columns":[...]}
 *   {"t":"rows",   "name":..., "rows":[[...], ...]}      (berulang per potongan)
 *   {"t":"footer", "tables":N, "rows":M}
 *
 * Data disimpan sebagai nilai JSON dan dimasukkan kembali dengan query berparameter,
 * sehingga isi data tidak pernah dieksekusi sebagai SQL. Struktur tabel berupa SQL
 * khusus driver, jadi restore hanya ke driver yang sama (MySQL/MariaDB atau SQLite).
 */
class BackupService
{
    public const FORMAT = 'srpos-backup';

    public const VERSION = 1;

    public function __construct(private readonly AuditLogger $audit) {}

    public function directory(): string
    {
        $dir = (string) config('pos.backup.path');
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException("Folder backup tidak dapat dibuat: {$dir}");
        }

        return $dir;
    }

    public function create(string $type = 'manual', ?int $userId = null): BackupHistory
    {
        $started = microtime(true);
        $conn = DB::connection();
        $driver = $this->driver($conn);
        $filename = sprintf('srpos-backup-%s-%s-%s.ndjson.gz', now()->format('Ymd-His'), $type, Str::lower(Str::random(6)));
        $path = $this->directory().DIRECTORY_SEPARATOR.$filename;
        $tables = 0;
        $rows = 0;

        $ownSnapshot = $driver === 'mysql' && $conn->transactionLevel() === 0;
        try {
            if ($ownSnapshot) {
                // Snapshot konsisten: data yang dibaca berasal dari satu titik waktu walau kasir sedang bertransaksi.
                $conn->getPdo()->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $conn->getPdo()->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            }
            $gz = gzopen($path, 'wb6');
            if ($gz === false) {
                throw new RuntimeException('File backup tidak dapat ditulis.');
            }
            $this->writeLine($gz, [
                't' => 'header', 'format' => self::FORMAT, 'version' => self::VERSION, 'driver' => $driver,
                'app_version' => config('app.version'), 'created_at' => now()->toIso8601String(),
            ]);
            $structureOnly = config('pos.backup.structure_only', []);
            foreach ($this->schema($conn, $driver) as $table) {
                $this->writeLine($gz, ['t' => 'table'] + $table);
                $tables++;
                if (in_array($table['name'], $structureOnly, true)) {
                    continue;
                }
                $rows += $this->dumpRows($conn, $gz, $table['name'], $table['columns']);
            }
            $this->writeLine($gz, ['t' => 'footer', 'tables' => $tables, 'rows' => $rows]);
            gzclose($gz);
        } catch (Throwable $e) {
            if (isset($gz) && is_resource($gz)) {
                gzclose($gz);
            }
            @unlink($path);
            $history = BackupHistory::create([
                'filename' => $filename, 'driver' => $driver, 'type' => $type, 'status' => 'failed',
                'error' => Str::limit($e->getMessage(), 490), 'app_version' => config('app.version'),
                'duration_ms' => $this->ms($started), 'created_by' => $userId,
            ]);
            $this->audit->log('backup.failed', $history, [], ['type' => $type], $e->getMessage(), $userId);
            throw new RuntimeException('Backup gagal: '.$e->getMessage(), 0, $e);
        } finally {
            if ($ownSnapshot) {
                $conn->getPdo()->exec('COMMIT');
            }
        }

        // Beberapa hosting bersama (misalnya InfinityFree) menonaktifkan chmod; di PHP 8
        // memanggil fungsi yang dinonaktifkan adalah galat fatal, bukan peringatan.
        if (function_exists('chmod')) {
            @chmod($path, 0600);
        }
        $checksum = hash_file('sha256', $path);
        file_put_contents($path.'.sha256', $checksum.'  '.$filename.PHP_EOL);

        $history = BackupHistory::create([
            'filename' => $filename, 'driver' => $driver, 'type' => $type, 'status' => 'success',
            'size_bytes' => filesize($path), 'checksum' => $checksum, 'tables_count' => $tables, 'rows_count' => $rows,
            'app_version' => config('app.version'), 'duration_ms' => $this->ms($started), 'created_by' => $userId,
        ]);
        $this->audit->log('backup.created', $history, [], ['file' => $filename, 'type' => $type, 'tables' => $tables, 'rows' => $rows], null, $userId);

        return $history;
    }

    /**
     * Periksa keutuhan file: checksum, header, dan kecocokan jumlah tabel/baris di footer.
     *
     * @return array{ok:bool, message:string, header:?array, tables:int, rows:int}
     */
    public function verify(string $path, ?string $expectedChecksum = null): array
    {
        $fail = fn (string $m) => ['ok' => false, 'message' => $m, 'header' => null, 'tables' => 0, 'rows' => 0];
        if (! is_file($path)) {
            return $fail('File backup tidak ditemukan.');
        }
        $expectedChecksum ??= $this->sidecarChecksum($path);
        if ($expectedChecksum === null) {
            return $fail('Checksum pembanding tidak tersedia (file .sha256 hilang).');
        }
        if (! hash_equals($expectedChecksum, hash_file('sha256', $path))) {
            return $fail('Checksum tidak cocok: file rusak atau telah diubah.');
        }

        $header = null;
        $footer = null;
        $tables = 0;
        $rows = 0;
        try {
            foreach ($this->records($path) as $record) {
                match ($record['t'] ?? null) {
                    'header' => $header = $record,
                    'table' => $tables++,
                    'rows' => $rows += count($record['rows']),
                    'footer' => $footer = $record,
                    default => throw new RuntimeException('Catatan tidak dikenal.'),
                };
            }
        } catch (Throwable $e) {
            return $fail('Isi file tidak dapat dibaca: '.$e->getMessage());
        }
        if (($header['format'] ?? null) !== self::FORMAT) {
            return $fail('Bukan file backup SMART RESTAURANT POS.');
        }
        if ($footer === null || $footer['tables'] !== $tables || $footer['rows'] !== $rows) {
            return $fail('File tidak lengkap (penutup hilang atau jumlah data tidak cocok).');
        }

        return ['ok' => true, 'message' => "Backup utuh: {$tables} tabel, {$rows} baris.", 'header' => $header, 'tables' => $tables, 'rows' => $rows];
    }

    /**
     * Pulihkan database dari file backup. Semua tabel saat ini diganti dengan isi backup.
     * Sebelum mengganti, backup pengaman (pre_restore) dibuat otomatis.
     *
     * @return array{tables:int, rows:int, safety:BackupHistory}
     */
    public function restore(string $path, ?int $userId = null): array
    {
        $check = $this->verify($path, BackupHistory::where('filename', basename($path))->value('checksum'));
        if (! $check['ok']) {
            throw new RuntimeException('Restore dibatalkan: '.$check['message']);
        }
        $conn = DB::connection();
        $driver = $this->driver($conn);
        if ($check['header']['driver'] !== $driver) {
            throw new RuntimeException("Restore dibatalkan: backup dibuat dari {$check['header']['driver']}, sedangkan database saat ini {$driver}.");
        }

        $safety = $this->create('pre_restore', $userId);
        // Riwayat backup ikut tertimpa saat restore; simpan dulu agar bisa dikembalikan.
        $history = BackupHistory::query()->get()->map(fn ($h) => $h->getAttributes())->all();

        $this->setForeignKeys($conn, $driver, false);
        try {
            foreach ($this->currentTables($conn, $driver) as $name) {
                $conn->getSchemaBuilder()->drop($name);
            }
            $indexes = [];
            foreach ($this->records($path) as $record) {
                if ($record['t'] === 'table') {
                    foreach ($record['create'] as $i => $sql) {
                        // Pada SQLite, indeks dibuat setelah data masuk (lebih cepat).
                        ($driver === 'sqlite' && $i > 0) ? $indexes[] = $sql : $conn->statement($sql);
                    }
                } elseif ($record['t'] === 'rows') {
                    $this->insertRows($conn, $record['name'], $record['columns'] ?? $this->columnsOf($path, $record['name']), $record['rows']);
                }
            }
            foreach ($indexes as $sql) {
                $conn->statement($sql);
            }
        } finally {
            $this->setForeignKeys($conn, $driver, true);
        }

        $this->restoreHistory($history, basename($path));
        $this->audit->log('backup.restored', BackupHistory::where('filename', basename($path))->first(), [],
            ['file' => basename($path), 'safety_backup' => $safety->filename, 'tables' => $check['tables'], 'rows' => $check['rows']], null, $userId);

        return ['tables' => $check['tables'], 'rows' => $check['rows'], 'safety' => BackupHistory::where('filename', $safety->filename)->firstOrFail()];
    }

    /** Hapus backup lama di luar N terbaru (hanya file milik aplikasi ini). @return int jumlah dihapus */
    public function prune(int $keep, ?int $userId = null): int
    {
        $keep = max(1, $keep);
        $old = BackupHistory::where('status', 'success')->whereIn('type', ['manual', 'scheduled'])
            ->latest('id')->get()->slice($keep);
        foreach ($old as $h) {
            @unlink($h->path());
            @unlink($h->path().'.sha256');
            $h->delete();
        }
        if ($old->isNotEmpty()) {
            $this->audit->log('backup.pruned', null, [], ['deleted' => $old->pluck('filename')->all(), 'keep' => $keep], null, $userId);
        }

        return $old->count();
    }

    // ---------------------------------------------------------------- internal

    private function driver(Connection $conn): string
    {
        $d = $conn->getDriverName();

        return match ($d) {
            'mysql', 'mariadb' => 'mysql',
            'sqlite' => 'sqlite',
            default => throw new RuntimeException("Driver database {$d} belum didukung untuk backup."),
        };
    }

    /** @return array<int, array{name:string, create:array<int,string>, columns:array<int,string>}> */
    private function schema(Connection $conn, string $driver): array
    {
        $tables = [];
        foreach ($this->currentTables($conn, $driver) as $name) {
            if ($driver === 'mysql') {
                $row = (array) $conn->selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $name).'`');
                $create = [array_values($row)[1]];
            } else {
                $create = [$conn->selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$name])->sql];
                foreach ($conn->select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND sql IS NOT NULL", [$name]) as $idx) {
                    $create[] = $idx->sql;
                }
            }
            $tables[] = ['name' => $name, 'create' => $create, 'columns' => $conn->getSchemaBuilder()->getColumnListing($name)];
        }

        return $tables;
    }

    /** @return array<int, string> */
    private function currentTables(Connection $conn, string $driver): array
    {
        $names = $driver === 'mysql'
            ? array_map(fn ($r) => array_values((array) $r)[0], $conn->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))
            : array_map(fn ($r) => $r->name, $conn->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"));
        sort($names);

        return $names;
    }

    private function dumpRows(Connection $conn, $gz, string $table, array $columns): int
    {
        $chunk = (int) config('pos.backup.chunk', 500);
        $buffer = [];
        $count = 0;
        $flush = function () use (&$buffer, $gz, $table, $columns) {
            if ($buffer !== []) {
                $this->writeLine($gz, ['t' => 'rows', 'name' => $table, 'columns' => $columns, 'rows' => $buffer]);
                $buffer = [];
            }
        };
        foreach ($conn->table($table)->cursor() as $row) {
            $row = (array) $row;
            $buffer[] = array_map(fn ($c) => $row[$c] ?? null, $columns);
            $count++;
            if (count($buffer) >= $chunk) {
                $flush();
            }
        }
        $flush();

        return $count;
    }

    private function insertRows(Connection $conn, string $table, array $columns, array $rows): void
    {
        // Batasi jumlah parameter per query (SQLite lama: 999).
        $perQuery = max(1, intdiv(900, max(1, count($columns))));
        foreach (array_chunk($rows, $perQuery) as $part) {
            $conn->table($table)->insert(array_map(fn ($r) => array_combine($columns, $r), $part));
        }
    }

    private function columnsOf(string $path, string $table): array
    {
        foreach ($this->records($path) as $r) {
            if ($r['t'] === 'table' && $r['name'] === $table) {
                return $r['columns'];
            }
        }
        throw new RuntimeException("Struktur tabel {$table} tidak ditemukan di backup.");
    }

    private function setForeignKeys(Connection $conn, string $driver, bool $on): void
    {
        $driver === 'mysql'
            ? $conn->statement('SET FOREIGN_KEY_CHECKS='.($on ? '1' : '0'))
            : $conn->statement('PRAGMA foreign_keys = '.($on ? 'ON' : 'OFF'));
    }

    private function restoreHistory(array $previous, string $restoredFile): void
    {
        $users = User::withTrashed()->pluck('id')->flip();
        foreach ($previous as $attrs) {
            $existing = BackupHistory::where('filename', $attrs['filename'])->first();
            unset($attrs['id']);
            // Pengguna pembuat backup mungkin tidak ada di database hasil restore.
            if ($attrs['created_by'] !== null && ! $users->has($attrs['created_by'])) {
                $attrs['created_by'] = null;
            }
            $existing ? $existing->forceFill($attrs)->save() : BackupHistory::forceCreate($attrs);
        }
        BackupHistory::where('filename', $restoredFile)->update(['restored_at' => now()]);
    }

    /** @return \Generator<int, array> */
    private function records(string $path): \Generator
    {
        $gz = gzopen($path, 'rb');
        if ($gz === false) {
            throw new RuntimeException('File backup tidak dapat dibuka.');
        }
        try {
            while (($line = gzgets($gz)) !== false) {
                $line = trim($line);
                if ($line !== '') {
                    yield json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                }
            }
        } finally {
            gzclose($gz);
        }
    }

    private function writeLine($gz, array $record): void
    {
        gzwrite($gz, json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)."\n");
    }

    private function sidecarChecksum(string $path): ?string
    {
        $file = $path.'.sha256';

        return is_file($file) ? strtok((string) file_get_contents($file), " \n") : null;
    }

    private function ms(float $started): int
    {
        return (int) ((microtime(true) - $started) * 1000);
    }
}
