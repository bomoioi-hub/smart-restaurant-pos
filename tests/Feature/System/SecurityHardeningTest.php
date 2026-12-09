<?php

namespace Tests\Feature\System;

use App\Http\Middleware\SecurityHeaders;
use App\Models\BackupHistory;
use App\Services\Security\SecurityCheckService;
use App\Support\PermissionCatalog;
use Tests\Feature\FeatureTestCase;

class SecurityHardeningTest extends FeatureTestCase
{
    public function test_security_headers_on_guest_and_authenticated_pages(): void
    {
        $guest = $this->get('/login')->assertOk();
        $guest->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('Content-Security-Policy', SecurityHeaders::CSP);
        $this->assertStringContainsString("frame-ancestors 'self'", $guest->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("object-src 'none'", $guest->headers->get('Content-Security-Policy'));

        $page = $this->actingAs($this->superAdmin())->get('/')->assertOk();
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $this->assertFalse($page->headers->has('Strict-Transport-Security'), 'HSTS hanya untuk HTTPS');
    }

    public function test_security_check_reports_problems_plainly(): void
    {
        config(['app.env' => 'production', 'app.debug' => true]);
        $this->userWithRole(PermissionCatalog::CASHIER, ['username' => 'baru', 'must_change_password' => true]);
        $this->userWithRole(PermissionCatalog::MANAGER, ['username' => 'manajer1']);

        $checks = collect(app(SecurityCheckService::class)->run())->keyBy('key');
        $this->assertSame('fail', $checks['app_debug']['status']);
        $this->assertSame('pass', $checks['app_env']['status']);
        $this->assertSame('warn', $checks['default_passwords']['status']);
        $this->assertStringContainsString('baru', $checks['default_passwords']['message']);
        $this->assertSame('warn', $checks['approver_pins']['status']);
        $this->assertStringContainsString('manajer1', $checks['approver_pins']['message']);
        $this->assertSame('fail', $checks['backup_recent']['status']);
        $this->assertSame('pass', $checks['migrations']['status']);
        $this->assertSame('pass', $checks['backup_location']['status']);

        $this->artisan('pos:security-check')->assertFailed();

        config(['app.debug' => false]);
        BackupHistory::create(['filename' => 'x.ndjson.gz', 'driver' => 'sqlite', 'type' => 'scheduled', 'status' => 'success', 'verified_at' => now()]);
        $checks = collect(app(SecurityCheckService::class)->run())->keyBy('key');
        $this->assertSame('pass', $checks['app_debug']['status']);
        $this->assertSame('pass', $checks['backup_recent']['status']);

        config(['pos.backup.path' => public_path('backups')]);
        $this->assertSame('fail', collect(app(SecurityCheckService::class)->run())->firstWhere('key', 'backup_location')['status']);
    }

    public function test_root_without_password_is_flagged(): void
    {
        $conn = config('database.default');
        config(["database.connections.{$conn}.driver" => 'mysql', "database.connections.{$conn}.username" => 'root', "database.connections.{$conn}.password" => '']);
        $check = collect(app(SecurityCheckService::class)->run())->firstWhere('key', 'db_user');
        $this->assertSame('fail', $check['status']);
        $this->assertStringContainsString('XAMPP', $check['message']);
    }
}
