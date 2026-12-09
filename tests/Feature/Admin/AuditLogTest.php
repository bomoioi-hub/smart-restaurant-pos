<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Support\PermissionCatalog;
use LogicException;
use Tests\Feature\FeatureTestCase;

class AuditLogTest extends FeatureTestCase
{
    public function test_audit_log_cannot_be_updated(): void
    {
        $log = AuditLog::create(['event' => 'uji']);

        $this->expectException(LogicException::class);
        $log->update(['event' => 'diubah']);
    }

    public function test_audit_log_cannot_be_deleted(): void
    {
        $log = AuditLog::create(['event' => 'uji']);

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_owner_can_view_and_filter_audit_log(): void
    {
        $owner = $this->userWithRole(PermissionCatalog::OWNER);
        AuditLog::create(['event' => 'login', 'description' => 'Login berhasil', 'user_id' => $owner->id]);
        AuditLog::create(['event' => 'settings.updated', 'description' => 'Ubah pajak']);

        $this->actingAs($owner)->get('/admin/audit-logs?event=settings.updated')
            ->assertOk()->assertSee('Ubah pajak')->assertDontSee('Login berhasil');
    }

    public function test_detail_page_shows_before_and_after_values(): void
    {
        $owner = $this->userWithRole(PermissionCatalog::OWNER);
        $log = AuditLog::create(['event' => 'updated', 'old_values' => ['name' => 'Lama'], 'new_values' => ['name' => 'Baru'], 'ip_address' => '10.0.0.5']);

        $this->actingAs($owner)->get("/admin/audit-logs/{$log->id}")
            ->assertOk()->assertSee('Lama')->assertSee('Baru')->assertSee('10.0.0.5');
    }

    public function test_there_is_no_route_to_modify_audit_logs(): void
    {
        $admin = $this->superAdmin();
        $log = AuditLog::create(['event' => 'uji']);

        $this->actingAs($admin)->delete("/admin/audit-logs/{$log->id}")->assertStatus(405);
        $this->actingAs($admin)->put("/admin/audit-logs/{$log->id}", [])->assertStatus(405);
        $this->assertDatabaseHas('audit_logs', ['id' => $log->id, 'event' => 'uji']);
    }

    public function test_invalid_date_range_is_rejected(): void
    {
        $owner = $this->userWithRole(PermissionCatalog::OWNER);

        $this->actingAs($owner)->get('/admin/audit-logs?from=2026-12-10&to=2026-12-01')->assertSessionHasErrors('to');
    }
}
