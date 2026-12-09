<?php

namespace Tests\Feature\Pos;

use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Menu\RecipeService;
use App\Services\Pos\ShiftService;
use App\Services\SettingService;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\FeatureTestCase;

abstract class PosTestCase extends FeatureTestCase
{
    protected User $cashier;

    protected User $manager;

    protected Product $latte;

    protected ProductModifier $shot;

    protected Ingredient $beans;

    protected Ingredient $milk;

    protected DiningTable $table;

    protected function setUp(): void
    {
        parent::setUp();
        // Tanpa pajak/service agar angka uji mudah dibaca; uji pajak ada di OrderCalculatorTest.
        app(SettingService::class)->update(['tax_enabled' => false, 'service_charge_enabled' => false, 'cash_rounding' => 0]);

        $this->cashier = $this->userWithRole(PermissionCatalog::CASHIER, ['username' => 'kasir']);
        $this->manager = $this->userWithRole(PermissionCatalog::MANAGER, ['username' => 'manajer']);
        $this->manager->forceFill(['pin_hash' => Hash::make('482916')])->save();
        app(ShiftService::class)->open($this->cashier, 200000);

        $stock = app(StockService::class);
        $this->beans = Ingredient::factory()->unit('g')->create(['name' => 'Kopi']);
        $this->milk = Ingredient::factory()->unit('ml')->create(['name' => 'Susu']);
        $stock->record($this->beans, IngredientMovement::OPENING, '1000', '250', 'awal');
        $stock->record($this->milk, IngredientMovement::OPENING, '1000', '20', 'awal');

        $g = IngredientUnit::where('code', 'g')->value('id');
        $ml = IngredientUnit::where('code', 'ml')->value('id');
        $this->latte = Product::factory()->create(['name' => 'Cafe Latte', 'price' => 28000]);
        app(RecipeService::class)->saveVersion($this->latte, [
            ['ingredient_id' => $this->beans->id, 'quantity' => '18', 'unit_id' => $g],
            ['ingredient_id' => $this->milk->id, 'quantity' => '150', 'unit_id' => $ml],
        ]);
        $this->shot = $this->latte->modifiers()->create(['type' => 'topping', 'name' => 'Extra shot', 'price' => 6000]);
        app(RecipeService::class)->saveVersion($this->shot, [['ingredient_id' => $this->beans->id, 'quantity' => '18', 'unit_id' => $g]]);
        $this->table = DiningTable::create(['number' => 'A1', 'capacity' => 4]);
    }

    protected function cash(): int
    {
        return PaymentMethod::where('code', 'cash')->value('id');
    }

    protected function qris(): int
    {
        return PaymentMethod::where('code', 'qris')->value('id');
    }

    protected function orderPayload(array $override = []): array
    {
        return array_merge([
            'action' => 'submit',
            'order_type' => 'takeaway',
            'items' => [['product_id' => $this->latte->id, 'quantity' => 2]],
        ], $override);
    }

    protected function approval(string $action, string $pin = '482916'): array
    {
        return $this->actingAs($this->cashier)->postJson('/pos/authorizations', [
            'action' => $action, 'username' => 'manajer', 'pin' => $pin,
        ])->assertOk()->json();
    }

    protected function stockOf(Ingredient $i): string
    {
        return $i->fresh()->current_stock;
    }
}
