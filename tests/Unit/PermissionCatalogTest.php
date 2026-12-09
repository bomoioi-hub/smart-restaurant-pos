<?php

namespace Tests\Unit;

use App\Support\PermissionCatalog;
use App\Support\SettingCatalog;
use PHPUnit\Framework\TestCase;

class PermissionCatalogTest extends TestCase
{
    public function test_permission_names_follow_module_action_format(): void
    {
        foreach (array_keys(PermissionCatalog::permissions()) as $name) {
            $this->assertMatchesRegularExpression('/^[a-z]+\.[a-z_]+$/', $name);
        }
    }

    public function test_super_admin_resolves_to_all_permissions(): void
    {
        $this->assertSame(array_keys(PermissionCatalog::permissions()), PermissionCatalog::permissionsFor(PermissionCatalog::SUPER_ADMIN));
    }

    public function test_master_prompt_role_responsibilities_are_respected(): void
    {
        $cashier = PermissionCatalog::permissionsFor(PermissionCatalog::CASHIER);
        $this->assertContains('pos.access', $cashier);
        $this->assertContains('shifts.manage', $cashier);
        $this->assertNotContains('orders.void', $cashier, 'Void wajib otorisasi peran lain');
        $this->assertNotContains('reports.financial', $cashier);

        $this->assertSame(['kitchen.access'], PermissionCatalog::permissionsFor(PermissionCatalog::KITCHEN));

        $owner = PermissionCatalog::permissionsFor(PermissionCatalog::OWNER);
        $this->assertContains('reports.financial', $owner);
        $this->assertContains('ai.view', $owner);

        $inventory = PermissionCatalog::permissionsFor(PermissionCatalog::INVENTORY);
        $this->assertContains('purchases.receive', $inventory);
        $this->assertNotContains('pos.access', $inventory);

        foreach (array_keys(PermissionCatalog::roles()) as $role) {
            if ($role !== PermissionCatalog::SUPER_ADMIN) {
                $this->assertNotContains('users.manage', PermissionCatalog::permissionsFor($role), $role);
            }
        }
    }

    public function test_unknown_role_has_no_permissions(): void
    {
        $this->assertSame([], PermissionCatalog::permissionsFor('tidak_ada'));
    }

    public function test_setting_defaults_satisfy_their_own_allowed_values(): void
    {
        foreach (SettingCatalog::definitions() as $key => $def) {
            foreach ($def['rules'] as $rule) {
                if (str_starts_with($rule, 'in:')) {
                    $this->assertContains((string) $def['default'], explode(',', substr($rule, 3)), $key);
                }
            }
        }
        $this->assertLessThanOrEqual(10, (float) SettingCatalog::definitions()['tax_rate']['default']);
    }
}
