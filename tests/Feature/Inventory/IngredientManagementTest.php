<?php

namespace Tests\Feature\Inventory;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Models\Product;
use App\Services\Inventory\StockService;
use App\Services\Menu\RecipeService;
use App\Support\PermissionCatalog;
use Tests\Feature\FeatureTestCase;

class IngredientManagementTest extends FeatureTestCase
{
    private function unitId(string $code): int
    {
        return IngredientUnit::where('code', $code)->value('id');
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'code' => 'kopi-01', 'name' => 'Biji kopi', 'base_unit_id' => $this->unitId('g'),
            'min_stock' => '1000', 'max_stock' => '10000', 'is_active' => '1',
        ], $override);
    }

    public function test_create_with_opening_stock_converts_quantity_and_price_to_base_unit(): void
    {
        $staff = $this->userWithRole(PermissionCatalog::INVENTORY);

        $this->actingAs($staff)->post('/inventory/ingredients', $this->payload([
            'opening_quantity' => '2.5', 'opening_unit_id' => $this->unitId('kg'), 'opening_price' => '250.000',
        ]))->assertRedirect();

        $i = Ingredient::where('code', 'KOPI-01')->firstOrFail();
        $this->assertSame('2500.0000', $i->current_stock);
        $this->assertSame('250.0000', $i->average_cost, 'Rp 250.000/kg = Rp 250/g');
        $m = IngredientMovement::where('ingredient_id', $i->id)->firstOrFail();
        $this->assertSame(IngredientMovement::OPENING, $m->type);
        $this->assertSame($staff->id, $m->user_id);
        $this->assertStringContainsString('2.5 kg', $m->reason);
    }

    public function test_opening_with_incompatible_unit_is_rejected_and_rolled_back(): void
    {
        $this->actingAs($this->userWithRole(PermissionCatalog::INVENTORY))->post('/inventory/ingredients', $this->payload([
            'opening_quantity' => '1', 'opening_unit_id' => $this->unitId('l'), 'opening_price' => '1000',
        ]))->assertSessionHasErrors('opening_unit_id');

        $this->assertSame(0, Ingredient::count(), 'Bahan tidak tersimpan setengah jadi');
    }

    public function test_validation_rules(): void
    {
        $staff = $this->userWithRole(PermissionCatalog::INVENTORY);

        $this->actingAs($staff)->post('/inventory/ingredients', $this->payload([
            'base_unit_id' => $this->unitId('kg'), 'min_stock' => '500', 'max_stock' => '100', 'opening_quantity' => '5',
        ]))->assertSessionHasErrors(['base_unit_id', 'max_stock', 'opening_unit_id', 'opening_price']);
    }

    public function test_base_unit_and_stock_cannot_be_changed_by_editing(): void
    {
        $staff = $this->userWithRole(PermissionCatalog::INVENTORY);
        $this->actingAs($staff)->post('/inventory/ingredients', $this->payload());
        $i = Ingredient::firstOrFail();

        $this->actingAs($staff)->put("/inventory/ingredients/{$i->id}", $this->payload(['base_unit_id' => $this->unitId('ml')]))
            ->assertSessionHasErrors('base_unit_id');

        $this->actingAs($staff)->put("/inventory/ingredients/{$i->id}", array_merge(array_diff_key($this->payload(), ['base_unit_id' => 1]), ['name' => 'Kopi arabika', 'current_stock' => '99999', 'average_cost' => '1']))
            ->assertRedirect();
        $i->refresh();
        $this->assertSame('Kopi arabika', $i->name);
        $this->assertSame('0.0000', $i->current_stock);
    }

    public function test_conversion_management(): void
    {
        $staff = $this->userWithRole(PermissionCatalog::INVENTORY);
        $milk = Ingredient::factory()->unit('ml')->create();

        $this->actingAs($staff)->post("/inventory/ingredients/{$milk->id}/conversions", ['unit_id' => $this->unitId('karton'), 'factor_to_base' => '12000'])->assertRedirect();
        $this->actingAs($staff)->post("/inventory/ingredients/{$milk->id}/conversions", ['unit_id' => $this->unitId('karton'), 'factor_to_base' => '1'])->assertSessionHasErrors('unit_id', null, 'conversion');
        $this->actingAs($staff)->post("/inventory/ingredients/{$milk->id}/conversions", ['unit_id' => $this->unitId('ml'), 'factor_to_base' => '1'])->assertSessionHasErrors('unit_id', null, 'conversion');
        $this->actingAs($staff)->post("/inventory/ingredients/{$milk->id}/conversions", ['unit_id' => $this->unitId('botol'), 'factor_to_base' => '0'])->assertSessionHasErrors('factor_to_base', null, 'conversion');

        $this->assertSame('12000.000000', $milk->conversions()->first()->factor_to_base);
        $this->actingAs($staff)->get("/inventory/ingredients/{$milk->id}")->assertOk()->assertSee('1 karton = 12.000 ml');
    }

    public function test_delete_guards_for_active_recipe_and_remaining_stock(): void
    {
        $manager = $this->userWithRole(PermissionCatalog::MANAGER);
        $sugar = Ingredient::factory()->create(['name' => 'Gula']);
        $p = Product::factory()->create();
        app(RecipeService::class)->saveVersion($p, [['ingredient_id' => $sugar->id, 'quantity' => '10', 'unit_id' => $this->unitId('g')]]);

        $this->actingAs($manager)->delete("/inventory/ingredients/{$sugar->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted($sugar);

        $unused = Ingredient::factory()->create();
        app(StockService::class)->record($unused, IngredientMovement::OPENING, '5', '1', 'awal');
        $this->actingAs($manager)->delete("/inventory/ingredients/{$unused->id}")->assertSessionHas('error');

        $empty = Ingredient::factory()->create();
        $this->actingAs($manager)->delete("/inventory/ingredients/{$empty->id}")->assertRedirect('/inventory/ingredients');
        $this->assertSoftDeleted($empty);
    }

    public function test_low_stock_filter(): void
    {
        $low = Ingredient::factory()->create(['name' => 'Susu menipis', 'min_stock' => '1000']);
        $ok = Ingredient::factory()->create(['name' => 'Gula aman', 'min_stock' => '10']);
        app(StockService::class)->record($ok, IngredientMovement::OPENING, '500', '1', 'awal');

        $this->actingAs($this->userWithRole(PermissionCatalog::OWNER))->get('/inventory/ingredients?status=low')
            ->assertOk()->assertSee('Susu menipis')->assertDontSee('Gula aman');
    }

    public function test_only_package_units_can_be_added(): void
    {
        $staff = $this->userWithRole(PermissionCatalog::INVENTORY);
        $this->actingAs($staff)->post('/inventory/units', ['code' => 'Jerigen', 'name' => 'Jerigen'])->assertSessionHas('success');

        $u = IngredientUnit::where('code', 'jerigen')->firstOrFail();
        $this->assertSame(IngredientUnit::PACKAGE, $u->dimension);
        $this->assertNull($u->factor_to_base);
        $this->actingAs($staff)->post('/inventory/units', ['code' => 'kg', 'name' => 'X'])->assertSessionHasErrors('code');
    }
}
