<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_seed_creates_roles_permissions_settings_and_forced_change_admin(): void
    {
        config(['pos.initial_admin.password' => 'AwalSaja123']);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(count(PermissionCatalog::permissions()), Permission::count());
        $this->assertSame(count(PermissionCatalog::roles()), Role::count());
        foreach (array_keys(PermissionCatalog::roles()) as $name) {
            $role = Role::where('name', $name)->first();
            $this->assertEqualsCanonicalizing(PermissionCatalog::permissionsFor($name), $role->permissions()->pluck('name')->all(), $name);
        }

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertTrue($admin->must_change_password);
        $this->assertTrue(Hash::check('AwalSaja123', $admin->password));
    }

    public function test_seeder_generates_random_password_when_not_configured(): void
    {
        config(['pos.initial_admin.password' => null]);

        $this->seed(DatabaseSeeder::class);

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->assertFalse(Hash::check('password', $admin->password));
        $this->assertFalse(Hash::check('admin', $admin->password));
    }

    public function test_seeding_twice_is_idempotent_and_preserves_custom_matrix(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cashier = Role::where('name', PermissionCatalog::CASHIER)->first();
        $cashier->permissions()->detach(Permission::where('name', 'orders.discount')->value('id'));

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::count());
        $this->assertFalse($cashier->permissions()->where('name', 'orders.discount')->exists());
    }

    public function test_every_role_permission_exists_in_catalog(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $known = array_keys(PermissionCatalog::permissions());

        foreach (array_keys(PermissionCatalog::roles()) as $role) {
            $this->assertEmpty(array_diff(PermissionCatalog::permissionsFor($role), $known), $role);
        }
    }
}
