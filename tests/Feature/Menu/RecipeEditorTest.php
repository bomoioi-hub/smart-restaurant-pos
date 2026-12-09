<?php

namespace Tests\Feature\Menu;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Models\Product;
use App\Models\Recipe;
use App\Services\Inventory\StockService;
use App\Support\PermissionCatalog;
use Tests\Feature\FeatureTestCase;

class RecipeEditorTest extends FeatureTestCase
{
    private function unitId(string $code): int
    {
        return IngredientUnit::where('code', $code)->value('id');
    }

    public function test_manager_saves_recipe_versions_through_the_editor(): void
    {
        $manager = $this->userWithRole(PermissionCatalog::MANAGER);
        $p = Product::factory()->create(['name' => 'Cafe Latte']);
        $milk = Ingredient::factory()->unit('ml')->create(['name' => 'Susu']);
        app(StockService::class)->record($milk, IngredientMovement::OPENING, '1000', '20', 'awal');

        $this->actingAs($manager)->get("/menu/recipes/product/{$p->id}")->assertOk()->assertSee('Simpan sebagai versi 1');

        $this->actingAs($manager)->put("/menu/recipes/product/{$p->id}", [
            'items' => [['ingredient_id' => $milk->id, 'quantity' => '0.15', 'unit_id' => $this->unitId('l'), 'waste_percentage' => '']],
            'notes' => 'Awal',
        ])->assertRedirect("/menu/recipes/product/{$p->id}")->assertSessionHas('success');

        $this->assertSame('3000.0000', $p->fresh()->cost_price);
        $this->actingAs($manager)->get("/menu/recipes/product/{$p->id}")->assertSee('Rp 3.000')->assertSee('Versi 1');
    }

    public function test_editor_reports_conversion_and_validation_errors(): void
    {
        $manager = $this->userWithRole(PermissionCatalog::MANAGER);
        $p = Product::factory()->create();
        $milk = Ingredient::factory()->unit('ml')->create(['name' => 'Susu']);

        $this->actingAs($manager)->put("/menu/recipes/product/{$p->id}", [
            'items' => [['ingredient_id' => $milk->id, 'quantity' => '1', 'unit_id' => $this->unitId('kg')]],
        ])->assertSessionHasErrors('items');

        $this->actingAs($manager)->put("/menu/recipes/product/{$p->id}", [
            'items' => [
                ['ingredient_id' => $milk->id, 'quantity' => '-1', 'unit_id' => $this->unitId('ml')],
                ['ingredient_id' => $milk->id, 'quantity' => '1', 'unit_id' => $this->unitId('ml'), 'waste_percentage' => '150'],
            ],
        ])->assertSessionHasErrors(['items.0.quantity', 'items.1.ingredient_id', 'items.1.waste_percentage']);

        $this->assertSame(0, Recipe::count());
    }

    public function test_recipe_permission_is_separate_from_menu_view(): void
    {
        $p = Product::factory()->create();

        $this->actingAs($this->userWithRole(PermissionCatalog::CASHIER))->get("/menu/recipes/product/{$p->id}")->assertForbidden();
        $this->actingAs($this->userWithRole(PermissionCatalog::INVENTORY))->get("/menu/recipes/product/{$p->id}")->assertForbidden();
        $this->actingAs($this->userWithRole(PermissionCatalog::MANAGER))->get('/menu/recipes/unknown/1')->assertNotFound();
    }

    public function test_old_version_page_shows_archived_items(): void
    {
        $manager = $this->userWithRole(PermissionCatalog::MANAGER);
        $p = Product::factory()->create();
        $sugar = Ingredient::factory()->create(['name' => 'Gula']);
        foreach (['10', '5'] as $qty) {
            $this->actingAs($manager)->put("/menu/recipes/product/{$p->id}", [
                'items' => [['ingredient_id' => $sugar->id, 'quantity' => $qty, 'unit_id' => $this->unitId('g')]],
            ]);
        }
        $v1 = Recipe::where('version', 1)->firstOrFail();

        $this->actingAs($manager)->get("/menu/recipes/product/{$p->id}/versions/{$v1->id}")
            ->assertOk()->assertSee('Versi lama (arsip)')->assertSee('10 g');

        $other = Product::factory()->create();
        $this->actingAs($manager)->get("/menu/recipes/product/{$other->id}/versions/{$v1->id}")->assertNotFound();
    }
}
