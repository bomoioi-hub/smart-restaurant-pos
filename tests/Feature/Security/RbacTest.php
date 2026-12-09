<?php

namespace Tests\Feature\Security;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\FeatureTestCase;

class RbacTest extends FeatureTestCase
{
    /** @return array<string, array{string, string, bool}> */
    public static function adminPageMatrix(): array
    {
        $pages = [
            '/admin/users' => 'users.manage',
            '/admin/roles' => 'roles.manage',
            '/admin/settings' => 'settings.manage',
            '/admin/audit-logs' => 'audit.view',
        ];
        $cases = [];
        foreach (array_keys(PermissionCatalog::roles()) as $role) {
            foreach ($pages as $url => $permission) {
                $allowed = in_array($permission, PermissionCatalog::permissionsFor($role), true);
                $cases["{$role} {$url}"] = [$role, $url, $allowed];
            }
        }

        return $cases;
    }

    #[DataProvider('adminPageMatrix')]
    public function test_admin_pages_follow_permission_matrix(string $role, string $url, bool $allowed): void
    {
        $user = $this->userWithRole($role);

        $this->actingAs($user)->get($url)->assertStatus($allowed ? 200 : 403);
    }

    public function test_every_role_can_open_home(): void
    {
        foreach (array_keys(PermissionCatalog::roles()) as $role) {
            $this->actingAs($this->userWithRole($role))->get('/')->assertOk();
        }
    }

    public function test_super_admin_has_every_permission_even_unknown_future_ones(): void
    {
        $admin = $this->superAdmin();
        $this->assertTrue($admin->hasPermission('users.manage'));
        $this->assertTrue($admin->can('permission.yang.belum.ada'));
    }

    public function test_inactive_user_has_no_permissions(): void
    {
        $admin = $this->superAdmin(['is_active' => false]);
        $this->assertFalse($admin->hasPermission('users.manage'));
    }

    public function test_granting_permission_opens_access(): void
    {
        $cashier = $this->userWithRole(PermissionCatalog::CASHIER);
        $this->actingAs($cashier)->get('/admin/audit-logs')->assertForbidden();

        Role::where('name', PermissionCatalog::CASHIER)->first()->permissions()
            ->attach(Permission::where('name', 'audit.view')->value('id'));

        $this->actingAs($cashier->fresh())->get('/admin/audit-logs')->assertOk();
    }

    public function test_sidebar_only_shows_permitted_menu(): void
    {
        $this->actingAs($this->userWithRole(PermissionCatalog::OWNER))->get('/')
            ->assertSee('Audit Log')
            ->assertDontSee('Peran &amp; Hak Akses', false)
            ->assertDontSee(route('admin.users.index'));

        $this->actingAs($this->superAdmin())->get('/')
            ->assertSee(route('admin.users.index'))
            ->assertSee(route('admin.settings.edit'));
    }

    public function test_forbidden_write_requests_are_rejected(): void
    {
        $manager = $this->userWithRole(PermissionCatalog::MANAGER);

        $this->actingAs($manager)->post('/admin/users', ['name' => 'x'])->assertForbidden();
        $this->actingAs($manager)->put('/admin/settings', ['business_name' => 'x'])->assertForbidden();
        $role = Role::where('name', PermissionCatalog::CASHIER)->first();
        $this->actingAs($manager)->put("/admin/roles/{$role->id}", ['permissions' => []])->assertForbidden();
    }
}
