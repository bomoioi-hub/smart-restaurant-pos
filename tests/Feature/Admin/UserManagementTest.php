<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\FeatureTestCase;

class UserManagementTest extends FeatureTestCase
{
    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Siti Kasir',
            'username' => 'Siti.Kasir',
            'email' => 'SITI@example.com',
            'role_id' => Role::where('name', PermissionCatalog::CASHIER)->value('id'),
            'password' => 'RahasiaKuat1',
            'password_confirmation' => 'RahasiaKuat1',
            'is_active' => '1',
            'must_change_password' => '1',
        ], $override);
    }

    public function test_admin_can_list_and_search_users(): void
    {
        $admin = $this->superAdmin();
        // Username/email ditetapkan agar data acak faker tidak kebetulan mengandung kata kunci.
        $this->userWithRole(attributes: ['name' => 'Budi Santoso', 'username' => 'budi.s', 'email' => 'budi@example.test']);
        $this->userWithRole(attributes: ['name' => 'Ani Wijaya', 'username' => 'ani.w', 'email' => 'ani@example.test']);

        $this->actingAs($admin)->get('/admin/users?q=Budi')->assertOk()->assertSee('Budi Santoso')->assertDontSee('Ani Wijaya');
    }

    public function test_admin_can_create_user_with_normalized_identity_and_hashed_password(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post('/admin/users', $this->payload())->assertRedirect('/admin/users');

        $user = User::where('username', 'siti.kasir')->firstOrFail();
        $this->assertSame('siti@example.com', $user->email);
        $this->assertTrue(Hash::check('RahasiaKuat1', $user->password));
        $this->assertNotSame('RahasiaKuat1', $user->getRawOriginal('password'));
        $this->assertTrue($user->must_change_password);

        $log = AuditLog::where('event', 'created')->where('auditable_type', $user->getMorphClass())->where('auditable_id', $user->id)->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertArrayNotHasKey('password', $log->new_values);
        $this->assertSame('siti.kasir', $log->new_values['username']);
    }

    public function test_validation_rejects_duplicate_username_and_weak_password(): void
    {
        $admin = $this->superAdmin();
        $this->userWithRole(attributes: ['username' => 'siti.kasir']);

        $this->actingAs($admin)->post('/admin/users', $this->payload(['password' => 'abc', 'password_confirmation' => 'abc']))
            ->assertSessionHasErrors(['username', 'password']);
    }

    public function test_validation_rejects_invalid_username_characters_and_unknown_role(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post('/admin/users', $this->payload(['username' => 'siti kasir!', 'role_id' => 9999]))
            ->assertSessionHasErrors(['username', 'role_id']);
    }

    public function test_update_without_password_keeps_old_password_and_logs_diff(): void
    {
        $admin = $this->superAdmin();
        $user = $this->userWithRole(attributes: ['name' => 'Lama']);
        $oldHash = $user->password;

        $this->actingAs($admin)->put("/admin/users/{$user->id}", $this->payload([
            'name' => 'Baru', 'username' => $user->username, 'email' => $user->email,
            'password' => '', 'password_confirmation' => '',
        ]))->assertRedirect('/admin/users');

        $user->refresh();
        $this->assertSame('Baru', $user->name);
        $this->assertSame($oldHash, $user->password);

        $log = AuditLog::where('event', 'updated')->where('auditable_type', $user->getMorphClass())->where('auditable_id', $user->id)->latest('id')->firstOrFail();
        $this->assertSame('Lama', $log->old_values['name']);
        $this->assertSame('Baru', $log->new_values['name']);
    }

    public function test_admin_cannot_deactivate_or_change_own_role(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->put("/admin/users/{$admin->id}", $this->payload([
            'username' => $admin->username, 'email' => $admin->email, 'password' => '', 'password_confirmation' => '',
            'is_active' => '0',
        ]))->assertSessionHasErrors(['role_id', 'is_active']);

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_admin_cannot_delete_self(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->delete("/admin/users/{$admin->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted($admin);
    }

    public function test_delete_is_soft_and_deactivates(): void
    {
        $admin = $this->superAdmin();
        $user = $this->userWithRole();

        $this->actingAs($admin)->delete("/admin/users/{$user->id}")->assertRedirect('/admin/users');

        $this->assertSoftDeleted($user);
        $this->assertFalse(User::withTrashed()->find($user->id)->is_active);
        $this->assertDatabaseHas('audit_logs', ['event' => 'deleted', 'auditable_id' => $user->id]);
    }

    public function test_last_active_super_admin_cannot_be_removed(): void
    {
        $admin = $this->superAdmin();
        // Peran lain yang diberi users.manage tidak boleh menyentuh Super Admin sama sekali.
        $manager = $this->userWithRole(PermissionCatalog::MANAGER);
        Role::where('name', PermissionCatalog::MANAGER)->first()->permissions()
            ->attach(Permission::where('name', 'users.manage')->value('id'));

        $this->actingAs($manager)->delete("/admin/users/{$admin->id}")->assertForbidden();
        $this->assertNotSoftDeleted($admin);
    }

    public function test_one_super_admin_can_remove_another_when_one_remains(): void
    {
        $admin = $this->superAdmin();
        $other = $this->superAdmin();

        $this->actingAs($admin)->delete("/admin/users/{$other->id}")->assertRedirect('/admin/users');
        $this->assertSoftDeleted($other);
    }

    public function test_non_super_admin_with_users_permission_cannot_assign_super_admin_role(): void
    {
        $manager = $this->userWithRole(PermissionCatalog::MANAGER);
        Role::where('name', PermissionCatalog::MANAGER)->first()->permissions()
            ->attach(Permission::where('name', 'users.manage')->value('id'));

        $this->actingAs($manager)->post('/admin/users', $this->payload([
            'role_id' => Role::where('name', PermissionCatalog::SUPER_ADMIN)->value('id'),
        ]))->assertSessionHasErrors('role_id');

        $this->actingAs($manager)->get('/admin/users/create')->assertOk()->assertDontSee('>Super Admin<', false);
    }

    public function test_output_is_escaped_against_xss(): void
    {
        $admin = $this->superAdmin();
        $this->userWithRole(attributes: ['name' => '<script>alert(1)</script>']);

        $this->actingAs($admin)->get('/admin/users')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
}
