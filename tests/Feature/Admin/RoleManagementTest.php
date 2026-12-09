<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\QueryException;
use Tests\Feature\FeatureTestCase;

class RoleManagementTest extends FeatureTestCase
{
    public function test_admin_can_update_role_permissions_and_change_is_audited(): void
    {
        $admin = $this->superAdmin();
        $kitchen = Role::where('name', PermissionCatalog::KITCHEN)->first();
        $ids = Permission::whereIn('name', ['kitchen.access', 'menu.view'])->pluck('id')->all();

        $this->actingAs($admin)->put("/admin/roles/{$kitchen->id}", ['permissions' => $ids])->assertRedirect('/admin/roles');

        $this->assertEqualsCanonicalizing(['kitchen.access', 'menu.view'], $kitchen->permissions()->pluck('name')->all());
        $log = AuditLog::where('event', 'role.permissions_updated')->firstOrFail();
        $this->assertSame(['kitchen.access'], $log->old_values['permissions']);
        $this->assertSame(['kitchen.access', 'menu.view'], $log->new_values['permissions']);
    }

    public function test_super_admin_role_cannot_be_modified(): void
    {
        $admin = $this->superAdmin();
        $role = Role::where('name', PermissionCatalog::SUPER_ADMIN)->first();
        $before = $role->permissions()->count();

        $this->actingAs($admin)->put("/admin/roles/{$role->id}", ['permissions' => []])->assertSessionHas('error');

        $this->assertSame($before, $role->permissions()->count());
    }

    public function test_invalid_permission_ids_are_rejected(): void
    {
        $admin = $this->superAdmin();
        $role = Role::where('name', PermissionCatalog::CASHIER)->first();

        $this->actingAs($admin)->put("/admin/roles/{$role->id}", ['permissions' => [999999]])->assertSessionHasErrors('permissions.0');
    }

    public function test_role_in_use_cannot_be_deleted_at_database_level(): void
    {
        $user = $this->userWithRole(PermissionCatalog::CASHIER);

        $this->expectException(QueryException::class);
        $user->role->delete();
    }
}
