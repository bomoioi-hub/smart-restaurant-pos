<?php

namespace Tests\Feature\Menu;

use App\Exceptions\UnitConversionException;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Recipe;
use App\Services\Inventory\StockService;
use App\Services\Menu\RecipeCostingService;
use App\Services\Menu\RecipeService;
use InvalidArgumentException;
use Tests\Feature\FeatureTestCase;

/** Skenario Cafe Latte dari master prompt: espresso 18 g, susu 150 ml, gula 10 g. */
class RecipeCostingTest extends FeatureTestCase
{
    private Ingredient $beans;

    private Ingredient $milk;

    private Ingredient $sugar;

    private Product $latte;

    protected function setUp(): void
    {
        parent::setUp();
        $stock = app(StockService::class);
        $this->beans = Ingredient::factory()->unit('g')->create(['name' => 'Espresso (biji kopi)']);
        $this->milk = Ingredient::factory()->unit('ml')->create(['name' => 'Susu']);
        $this->sugar = Ingredient::factory()->unit('g')->create(['name' => 'Gula']);
        // 1 kg kopi Rp 250.000, 1 L susu Rp 20.000, 1 kg gula Rp 16.000
        $stock->record($this->beans, IngredientMovement::OPENING, '1000', '250', 'awal');
        $stock->record($this->milk, IngredientMovement::OPENING, '1000', '20', 'awal');
        $stock->record($this->sugar, IngredientMovement::OPENING, '1000', '16', 'awal');
        $this->latte = Product::factory()->create(['name' => 'Cafe Latte', 'price' => 28000]);
    }

    private function unitId(string $code): int
    {
        return IngredientUnit::where('code', $code)->value('id');
    }

    private function latteItems(string $milkWaste = '0'): array
    {
        return [
            ['ingredient_id' => $this->beans->id, 'quantity' => '18', 'unit_id' => $this->unitId('g')],
            ['ingredient_id' => $this->milk->id, 'quantity' => '0.15', 'unit_id' => $this->unitId('l'), 'waste_percentage' => $milkWaste],
            ['ingredient_id' => $this->sugar->id, 'quantity' => '10', 'unit_id' => $this->unitId('g')],
        ];
    }

    public function test_cafe_latte_cost_matches_hand_calculation(): void
    {
        $recipe = app(RecipeService::class)->saveVersion($this->latte, $this->latteItems());

        // 18×250 + 150×20 + 10×16 = 4.500 + 3.000 + 160 = 7.660
        $this->assertSame('7660.0000', app(RecipeCostingService::class)->cost($recipe)->toString());
        $this->assertSame('7660.0000', $this->latte->fresh()->cost_price);
        $this->assertSame('150.0000', $recipe->items->firstWhere('ingredient_id', $this->milk->id)->quantity_base, '0,15 L dikonversi ke 150 ml');
    }

    public function test_waste_percentage_increases_requirement_and_cost(): void
    {
        $recipe = app(RecipeService::class)->saveVersion($this->latte, $this->latteItems('5'));

        // Susu 150 × 1,05 = 157,5 ml × 20 = 3.150 → total 7.810
        $req = app(RecipeCostingService::class)->requirements([$recipe], 2);
        $this->assertSame('315.0000', $req[$this->milk->id]->toString());
        $this->assertSame('36.0000', $req[$this->beans->id]->toString());
        $this->assertSame('7810.0000', app(RecipeCostingService::class)->cost($recipe)->toString());
    }

    public function test_saving_again_creates_new_version_and_keeps_old_one(): void
    {
        $service = app(RecipeService::class);
        $v1 = $service->saveVersion($this->latte, $this->latteItems(), 'Resep awal');
        $items = $this->latteItems();
        $items[2]['quantity'] = '5';
        $v2 = $service->saveVersion($this->latte, $items, 'Kurangi gula');

        $this->assertSame(1, $v1->version);
        $this->assertSame(2, $v2->version);
        $this->assertFalse($v1->fresh()->is_active);
        $this->assertTrue($v2->fresh()->is_active);
        $this->assertSame('10.0000', $v1->fresh()->items->firstWhere('ingredient_id', $this->sugar->id)->quantity, 'Versi lama tidak berubah');
        $this->assertSame(1, Recipe::where('recipeable_id', $this->latte->id)->where('is_active', true)->count());
        $this->assertSame('7580.0000', $this->latte->fresh()->cost_price);
        $this->assertDatabaseHas('audit_logs', ['event' => 'recipe.version_created', 'auditable_id' => $this->latte->id]);
    }

    public function test_product_cost_follows_ingredient_average_cost_changes(): void
    {
        app(RecipeService::class)->saveVersion($this->latte, $this->latteItems());
        // Beli 1 kg kopi Rp 350/g → rata-rata (1000×250 + 1000×350)/2000 = 300
        app(StockService::class)->record($this->beans, IngredientMovement::PURCHASE_RECEIPT, '1000', '350', 'beli');

        // 18×300 + 3.000 + 160 = 8.560
        $this->assertSame('8560.0000', $this->latte->fresh()->cost_price);
    }

    public function test_variant_recipe_replaces_base_and_modifier_recipe_adds(): void
    {
        $service = app(RecipeService::class);
        $service->saveVersion($this->latte, $this->latteItems());
        $large = $this->latte->variants()->create(['name' => 'Large', 'price_adjustment' => 5000]);
        $regular = $this->latte->variants()->create(['name' => 'Regular']);
        $largeItems = $this->latteItems();
        $largeItems[1]['quantity'] = '0.25';
        $service->saveVersion($large, $largeItems);
        $shot = $this->latte->modifiers()->create(['type' => ProductModifier::TOPPING, 'name' => 'Extra shot', 'price' => 5000]);
        $service->saveVersion($shot, [['ingredient_id' => $this->beans->id, 'quantity' => '18', 'unit_id' => $this->unitId('g')]]);

        $costing = app(RecipeCostingService::class);
        $latte = $this->latte->fresh();

        $req = $costing->requirements($costing->effectiveRecipes($latte, $large->fresh(), [$shot->fresh()]));
        $this->assertSame('36.0000', $req[$this->beans->id]->toString(), 'Resep varian + extra shot');
        $this->assertSame('250.0000', $req[$this->milk->id]->toString(), 'Resep varian menggantikan resep dasar');

        $regularReq = $costing->requirements($costing->effectiveRecipes($latte, $regular->fresh()));
        $this->assertSame('150.0000', $regularReq[$this->milk->id]->toString(), 'Varian tanpa resep memakai resep dasar');
    }

    public function test_invalid_recipes_are_rejected_without_side_effects(): void
    {
        $service = app(RecipeService::class);
        $service->saveVersion($this->latte, $this->latteItems());

        $cases = [
            'kosong' => [],
            'duplikat' => [$this->latteItems()[0], $this->latteItems()[0]],
            'nol' => [['ingredient_id' => $this->beans->id, 'quantity' => '0', 'unit_id' => $this->unitId('g')]],
            'waste>100' => [['ingredient_id' => $this->beans->id, 'quantity' => '1', 'unit_id' => $this->unitId('g'), 'waste_percentage' => '101']],
        ];
        foreach ($cases as $name => $items) {
            try {
                $service->saveVersion($this->latte, $items);
                $this->fail("Kasus {$name} seharusnya ditolak");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        // Satuan lintas dimensi tanpa konversi → ditolak, versi aktif tetap versi 1.
        try {
            $service->saveVersion($this->latte, [['ingredient_id' => $this->milk->id, 'quantity' => '1', 'unit_id' => $this->unitId('kg')]]);
            $this->fail('Konversi ml ← kg seharusnya ditolak');
        } catch (UnitConversionException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(1, $this->latte->fresh()->activeRecipe->version);
        $this->assertSame(1, Recipe::where('recipeable_id', $this->latte->id)->count());
    }

    public function test_deactivating_variant_recipe_falls_back_to_base(): void
    {
        $service = app(RecipeService::class);
        $service->saveVersion($this->latte, $this->latteItems());
        $large = $this->latte->variants()->create(['name' => 'Large']);
        $service->saveVersion($large, [['ingredient_id' => $this->beans->id, 'quantity' => '36', 'unit_id' => $this->unitId('g')]]);

        $service->deactivate($large);

        $costing = app(RecipeCostingService::class);
        $req = $costing->requirements($costing->effectiveRecipes($this->latte->fresh(), $large->fresh()));
        $this->assertSame('18.0000', $req[$this->beans->id]->toString());
    }
}
