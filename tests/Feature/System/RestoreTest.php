<?php

namespace Tests\Feature\System;

use App\Models\BackupHistory;
use App\Models\Product;
use App\Models\User;
use App\Services\Backup\BackupService;
use App\Support\PermissionCatalog;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Restore mengganti tabel (DDL). Di MySQL, DDL meng-commit transaksi otomatis,
 * jadi test ini memakai DatabaseMigrations (migrate ulang per test), bukan transaksi.
 */
class RestoreTest extends TestCase
{
    use DatabaseMigrations;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SettingSeeder::class]);
        $this->dir = sys_get_temp_dir().'/srpos-restore-test-'.uniqid();
        config(['pos.backup.path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_round_trip_restores_exact_data_and_keeps_history(): void
    {
        $products = Product::factory()->count(5)->create();
        $products[0]->update(['name' => "Kopi \"Spesial\"\nbaris baru 'kutip' ✓"]);
        $original = Product::orderBy('id')->get()->map->only(['id', 'name', 'price', 'is_active'])->all();
        $userCount = User::count();

        $backup = app(BackupService::class)->create('manual');

        // Kerusakan setelah backup: data diubah, dihapus, dan ditambah.
        Product::query()->update(['name' => 'RUSAK']);
        Product::whereKey($products[4]->id)->delete();
        Product::factory()->create(['name' => 'Data sesudah backup']);
        User::factory()->role(PermissionCatalog::CASHIER)->create();

        $this->artisan('pos:restore', ['file' => $backup->filename, '--force' => true])->assertSuccessful();

        $this->assertSame($original, Product::orderBy('id')->get()->map->only(['id', 'name', 'price', 'is_active'])->all());
        $this->assertSame($userCount, User::count());
        $this->assertSame(0, Product::where('name', 'Data sesudah backup')->count());

        // Riwayat backup tetap lengkap: backup asal (ditandai dipulihkan) dan backup pengaman.
        $this->assertNotNull(BackupHistory::where('filename', $backup->filename)->value('restored_at'));
        $safety = BackupHistory::where('type', 'pre_restore')->firstOrFail();
        $this->assertFileExists($safety->path());
        $this->assertDatabaseHas('audit_logs', ['event' => 'backup.restored']);
        $this->assertFalse(app()->isDownForMaintenance(), 'Aplikasi kembali normal setelah restore');

        // Backup pengaman bisa dipakai untuk membatalkan restore.
        $this->artisan('pos:restore', ['file' => $safety->filename, '--force' => true])->assertSuccessful();
        $this->assertSame(1, Product::where('name', 'Data sesudah backup')->count());
    }

    public function test_restore_requires_confirmation_and_valid_file(): void
    {
        Product::factory()->create(['name' => 'Asli']);
        $backup = app(BackupService::class)->create('manual');
        Product::query()->update(['name' => 'Baru']);

        $this->artisan('pos:restore', ['file' => $backup->filename])
            ->expectsQuestion('Ketik PULIHKAN untuk melanjutkan', 'ya')
            ->assertFailed();
        $this->assertSame('Baru', Product::first()->name, 'Tanpa konfirmasi tidak ada yang berubah');

        // File dari driver lain ditolak.
        $other = $this->dir.'/lain.ndjson.gz';
        $data = str_replace('"driver":"'.$this->driver().'"', '"driver":"lainnya"', gzdecode(file_get_contents($backup->path())));
        file_put_contents($other, gzencode($data));
        file_put_contents($other.'.sha256', hash_file('sha256', $other).'  lain.ndjson.gz');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('backup dibuat dari lainnya');
        app(BackupService::class)->restore($other);
    }

    private function driver(): string
    {
        return in_array(\DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) ? 'mysql' : 'sqlite';
    }
}
