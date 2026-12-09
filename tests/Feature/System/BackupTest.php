<?php

namespace Tests\Feature\System;

use App\Models\BackupHistory;
use App\Models\Product;
use App\Services\Backup\BackupService;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\File;
use Tests\Feature\FeatureTestCase;

class BackupTest extends FeatureTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/srpos-backup-test-'.uniqid();
        config(['pos.backup.path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_admin_creates_verified_backup_with_checksum(): void
    {
        Product::factory()->count(3)->create();
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/admin/backups')->assertSessionHas('success');

        $b = BackupHistory::firstOrFail();
        $this->assertSame('success', $b->status);
        $this->assertSame('manual', $b->type);
        $this->assertNotNull($b->verified_at);
        $this->assertFileExists($b->path());
        $this->assertSame($b->checksum, hash_file('sha256', $b->path()));
        $this->assertStringStartsWith($b->checksum, file_get_contents($b->path().'.sha256'));
        $this->assertGreaterThan(20, $b->tables_count);

        // Isi file: header, struktur, data produk, dan penutup; tabel sesi hanya strukturnya.
        $lines = array_map(fn ($l) => json_decode($l, true), array_filter(explode("\n", gzdecode(file_get_contents($b->path())))));
        $this->assertSame('srpos-backup', $lines[0]['format']);
        $this->assertSame('footer', end($lines)['t']);
        $productRows = collect($lines)->where('t', 'rows')->where('name', 'products')->sum(fn ($r) => count($r['rows']));
        $this->assertSame(3, $productRows);
        $this->assertTrue(collect($lines)->where('t', 'table')->contains('name', 'sessions'));
        $this->assertFalse(collect($lines)->where('t', 'rows')->contains('name', 'sessions'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'backup.created']);
    }

    public function test_tampered_or_truncated_backups_are_detected(): void
    {
        $svc = app(BackupService::class);
        $b = $svc->create('manual');
        $this->assertTrue($svc->verify($b->path(), $b->checksum)['ok']);

        // Isi diubah: checksum tidak cocok.
        $copy = $this->dir.'/tampered.ndjson.gz';
        $data = gzdecode(file_get_contents($b->path()));
        file_put_contents($copy, gzencode(str_replace('"t":"footer"', '"t":"footer","x":1', $data)));
        $this->assertSame('Checksum tidak cocok: file rusak atau telah diubah.', $svc->verify($copy, $b->checksum)['message']);

        // Penutup hilang, walau checksum dihitung ulang: tetap ditolak.
        $lines = explode("\n", trim($data));
        array_pop($lines);
        file_put_contents($copy, gzencode(implode("\n", $lines)."\n"));
        $result = $svc->verify($copy, hash_file('sha256', $copy));
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('tidak lengkap', $result['message']);

        // Tanpa checksum pembanding.
        $this->assertFalse($svc->verify($copy)['ok']);

        $this->actingAs($this->superAdmin())->post("/admin/backups/{$b->id}/verify")->assertSessionHas('success');
    }

    public function test_download_is_audited_and_restricted(): void
    {
        $b = app(BackupService::class)->create('manual');
        $admin = $this->superAdmin();
        $res = $this->actingAs($admin)->get("/admin/backups/{$b->id}/download")->assertOk();
        $this->assertStringContainsString($b->filename, $res->headers->get('content-disposition'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'backup.downloaded', 'user_id' => $admin->id]);

        foreach ([PermissionCatalog::OWNER, PermissionCatalog::MANAGER, PermissionCatalog::CASHIER] as $role) {
            $user = $this->userWithRole($role);
            $this->actingAs($user)->get('/admin/backups')->assertForbidden();
            $this->actingAs($user)->get("/admin/backups/{$b->id}/download")->assertForbidden();
            $this->actingAs($user)->post('/admin/backups')->assertForbidden();
        }
    }

    public function test_prune_keeps_latest_and_never_touches_pre_restore(): void
    {
        $svc = app(BackupService::class);
        $safety = $svc->create('pre_restore');
        $made = collect(range(1, 4))->map(fn () => $svc->create('scheduled'));
        $this->assertSame(2, $svc->prune(2));
        $this->assertEqualsCanonicalizing([$made[2]->id, $made[3]->id, $safety->id], BackupHistory::pluck('id')->all());
        $this->assertFileDoesNotExist($made[0]->path());
        $this->assertFileExists($safety->path());
    }

    public function test_backup_command_and_page(): void
    {
        $this->artisan('pos:backup', ['--type' => 'scheduled', '--prune' => 5])->assertSuccessful();
        $this->assertSame('scheduled', BackupHistory::first()->type);
        $this->artisan('pos:backup:verify')->assertSuccessful();
        $this->artisan('pos:backup:verify', ['file' => 'tidak-ada.ndjson.gz'])->assertFailed();

        $this->actingAs($this->superAdmin())->get('/admin/backups')->assertOk()
            ->assertSee('Terverifikasi')->assertSee('Pemeriksaan keamanan')->assertSee('php artisan pos:restore');
    }
}
