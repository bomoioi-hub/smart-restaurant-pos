<?php

namespace Tests\Feature\Security;

use App\Support\PermissionCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\FeatureTestCase;

class Phase2RbacTest extends FeatureTestCase
{
    /** @return array<string, array{string, string, bool}> */
    public static function matrix(): array
    {
        $pages = [
            '/menu/products' => 'menu.view',
            '/menu/products/create' => 'menu.manage',
            '/menu/categories' => 'menu.view',
            '/inventory/ingredients' => 'ingredients.view',
            '/inventory/ingredients/create' => 'ingredients.manage',
            '/inventory/units' => 'ingredients.view',
            '/inventory/categories' => 'ingredients.view',
            '/purchasing/suppliers' => 'suppliers.manage',
        ];
        $cases = [];
        foreach (array_keys(PermissionCatalog::roles()) as $role) {
            foreach ($pages as $url => $permission) {
                $cases["{$role} {$url}"] = [$role, $url, in_array($permission, PermissionCatalog::permissionsFor($role), true)];
            }
        }

        return $cases;
    }

    #[DataProvider('matrix')]
    public function test_phase2_pages_follow_permission_matrix(string $role, string $url, bool $allowed): void
    {
        $this->actingAs($this->userWithRole($role))->get($url)->assertStatus($allowed ? 200 : 403);
    }

    public function test_kitchen_staff_cannot_write_master_data(): void
    {
        $kitchen = $this->userWithRole(PermissionCatalog::KITCHEN);

        $this->actingAs($kitchen)->post('/menu/products', [])->assertForbidden();
        $this->actingAs($kitchen)->post('/inventory/ingredients', [])->assertForbidden();
        $this->actingAs($kitchen)->post('/purchasing/suppliers', [])->assertForbidden();
    }

    public function test_cashier_sees_menu_but_not_inventory_in_sidebar(): void
    {
        $this->actingAs($this->userWithRole(PermissionCatalog::CASHIER))->get('/')
            ->assertSee(route('menu.products.index'))
            ->assertDontSee(route('inventory.ingredients.index'))
            ->assertDontSee(route('purchasing.suppliers.index'));
    }
}
