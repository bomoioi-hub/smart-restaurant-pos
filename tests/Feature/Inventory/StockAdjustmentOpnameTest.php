<?php

namespace Tests\Feature\Inventory;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Models\StockOpname;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Support\PermissionCatalog;
use Tests\Feature\FeatureTestCase;

class StockAdjustmentOpnameTest extends FeatureTestCase
{
    private User $staff;

    private Ingredient $milk;

    private Ingredient $sugar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = $this->userWithRole(PermissionCatalog::INVENTORY);
        $this->milk = Ingredient::factory()->unit('ml')->create(['name' => 'Susu']);
        $this->sugar = Ingredient::factory()->unit('g')->create(['name' => 'Gula']);
        app(StockService::class)->record($this->milk, IngredientMovement::OPENING, '5000', '20', 'awal');
        app(StockService::class)->record($this->sugar, IngredientMovement::OPENING, '2000', '15', 'awal');
    }

    private function unit(string $code): int
    {
        return IngredientUnit::where('code', $code)->value('id');
    }

    public function test_waste_expired_and_adjustments_are_recorded_with_reason(): void
    {
        // Waste 1,5 liter susu.
        $this->actingAs($this->staff)->post('/inventory/adjustments', [
            'type' => 'waste', 'ingredient_id' => $this->milk->id, 'quantity' => '1.5', 'unit_id' => $this->unit('l'), 'reason' => 'Tumpah saat dipindahkan',
        ])->assertRedirect('/inventory/adjustments')->assertSessionHas('success');
        $this->assertSame('3500.0000', (string) $this->milk->fresh()->current_stock);
        $this->assertDatabaseHas('ingredient_movements', ['ingredient_id' => $this->milk->id, 'type' => 'waste', 'reason' => 'Tumpah saat dipindahkan']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'stock.waste']);

        // Stok masuk 1 kg gula @ Rp 25.000/kg → Rp 25/g; rata-rata (2000×15 + 1000×25)/3000 = 18,3333.
        $this->actingAs($this->staff)->post('/inventory/adjustments', [
            'type' => 'adjustment_in', 'ingredient_id' => $this->sugar->id, 'quantity' => '1', 'unit_id' => $this->unit('kg'),
            'unit_price' => 25000, 'reason' => 'Hibah dari cabang',
        ])->assertSessionHas('success');
        $this->assertSame('3000.0000', (string) $this->sugar->fresh()->current_stock);
        $this->assertSame('18.3333', (string) $this->sugar->fresh()->average_cost);

        $this->actingAs($this->staff)->post('/inventory/adjustments', [
            'type' => 'expired', 'ingredient_id' => $this->sugar->id, 'quantity' => '100', 'unit_id' => $this->unit('g'), 'reason' => 'Menggumpal',
        ])->assertSessionHas('success');
        $this->assertSame('2900.0000', (string) $this->sugar->fresh()->current_stock);
        $this->assertSame('18.3333', (string) $this->sugar->fresh()->average_cost, 'Stok keluar tidak mengubah rata-rata');
    }

    public function test_adjustment_guards(): void
    {
        // Melebihi stok ditolak, saldo utuh.
        $this->actingAs($this->staff)->post('/inventory/adjustments', [
            'type' => 'adjustment_out', 'ingredient_id' => $this->milk->id, 'quantity' => '6', 'unit_id' => $this->unit('l'), 'reason' => 'koreksi',
        ])->assertSessionHas('error');
        $this->assertSame('5000.0000', (string) $this->milk->fresh()->current_stock);

        // Alasan wajib; satuan lintas dimensi ditolak.
        $this->actingAs($this->staff)->post('/inventory/adjustments', [
            'type' => 'waste', 'ingredient_id' => $this->milk->id, 'quantity' => '1', 'unit_id' => $this->unit('ml'), 'reason' => '',
        ])->assertSessionHasErrors('reason');
        $this->actingAs($this->staff)->post('/inventory/adjustments', [
            'type' => 'waste', 'ingredient_id' => $this->milk->id, 'quantity' => '1', 'unit_id' => $this->unit('kg'), 'reason' => 'salah satuan',
        ])->assertSessionHasErrors('unit_id');

        // Kasir tidak boleh menyesuaikan stok.
        $cashier = $this->userWithRole(PermissionCatalog::CASHIER);
        $this->actingAs($cashier)->post('/inventory/adjustments', [
            'type' => 'waste', 'ingredient_id' => $this->milk->id, 'quantity' => '1', 'unit_id' => $this->unit('ml'), 'reason' => 'x',
        ])->assertForbidden();
        $this->actingAs($cashier)->get('/inventory/opnames')->assertForbidden();
        $this->assertSame(1, IngredientMovement::where('ingredient_id', $this->milk->id)->count());
    }

    public function test_opname_reconciles_against_stock_at_finalize_time(): void
    {
        $this->actingAs($this->staff)->post('/inventory/opnames', ['count_date' => now()->toDateString(), 'notes' => 'Akhir bulan'])->assertRedirect();
        $opname = StockOpname::with('items')->firstOrFail();
        $this->assertSame(StockOpname::DRAFT, $opname->status);
        $this->assertCount(2, $opname->items);

        // Hanya boleh ada satu draft.
        $this->actingAs($this->staff)->post('/inventory/opnames', ['count_date' => now()->toDateString()])->assertSessionHas('error');

        $milkItem = $opname->items->firstWhere('ingredient_id', $this->milk->id);
        $sugarItem = $opname->items->firstWhere('ingredient_id', $this->sugar->id);

        // Finalisasi ditolak bila ada yang belum dihitung.
        $this->actingAs($this->staff)->put("/inventory/opnames/{$opname->id}", [
            'counts' => [$milkItem->id => ['counted_qty' => '4800']], 'finalize' => '1',
        ])->assertSessionHas('error');
        $this->assertSame(StockOpname::DRAFT, $opname->fresh()->status);
        $this->assertSame('5000.0000', (string) $this->milk->fresh()->current_stock);

        // Ada pemakaian 200 ml setelah lembar dibuat (mis. penjualan).
        app(StockService::class)->record($this->milk, IngredientMovement::SALE, '-200', null, 'penjualan');

        $this->actingAs($this->staff)->put("/inventory/opnames/{$opname->id}", [
            'counts' => [
                $milkItem->id => ['counted_qty' => '4750', 'notes' => 'Satu kotak penyok'],
                $sugarItem->id => ['counted_qty' => '2000'],
            ],
            'finalize' => '1',
        ])->assertSessionHas('success');

        $opname->refresh()->load('items');
        $this->assertSame(StockOpname::FINALIZED, $opname->status);
        $milkItem = $opname->items->firstWhere('ingredient_id', $this->milk->id);
        // Selisih dihitung terhadap stok saat final (4.800), bukan saat dibuat (5.000).
        $this->assertSame('4800.0000', (string) $milkItem->system_qty);
        $this->assertSame('-50.0000', (string) $milkItem->difference);
        $this->assertSame('-1000.0000', (string) $milkItem->value_difference);
        $this->assertSame('4750.0000', (string) $this->milk->fresh()->current_stock);
        $this->assertSame('2000.0000', (string) $this->sugar->fresh()->current_stock);
        $this->assertSame(1, IngredientMovement::where('type', IngredientMovement::OPNAME)->count(), 'Bahan tanpa selisih tidak membuat movement');
        $this->assertDatabaseHas('ingredient_movements', ['type' => 'opname', 'reference_type' => 'stock_opname', 'reference_id' => $opname->id]);

        // Opname final tidak bisa diubah atau dibatalkan.
        $this->actingAs($this->staff)->put("/inventory/opnames/{$opname->id}", ['counts' => [$milkItem->id => ['counted_qty' => '1']]])->assertSessionHas('error');
        $this->actingAs($this->staff)->post("/inventory/opnames/{$opname->id}/cancel")->assertSessionHas('error');
    }

    public function test_opname_cancel_and_pages(): void
    {
        $this->actingAs($this->staff)->post('/inventory/opnames', ['count_date' => now()->toDateString()]);
        $opname = StockOpname::firstOrFail();
        $this->actingAs($this->staff)->get("/inventory/opnames/{$opname->id}")->assertOk()->assertSee('Susu');
        $this->actingAs($this->staff)->get("/inventory/opnames/{$opname->id}/print")->assertOk()->assertSee('LEMBAR STOCK OPNAME')->assertDontSee('5.000');
        $this->actingAs($this->staff)->post("/inventory/opnames/{$opname->id}/cancel")->assertRedirect('/inventory/opnames');
        $this->assertSame(StockOpname::CANCELLED, $opname->fresh()->status);
        $this->assertSame('5000.0000', (string) $this->milk->fresh()->current_stock);

        foreach (['/inventory/opnames', '/inventory/adjustments', '/inventory/movements', '/inventory/movements?type=opening&ingredient_id='.$this->milk->id] as $url) {
            $this->actingAs($this->staff)->get($url)->assertOk();
        }
        $this->actingAs($this->staff)->get('/inventory/movements?type=waste')->assertSee('Tidak ada pergerakan');
        $this->actingAs($this->staff)->get('/inventory/movements?ingredient_id='.$this->milk->id)->assertSee('Susu')->assertDontSee('Gula</a>', false);
    }
}
