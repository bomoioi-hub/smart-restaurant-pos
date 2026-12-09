<?php

namespace Tests\Feature\Inventory;

use App\Exceptions\InsufficientStockException;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Services\Inventory\StockService;
use Brick\Math\BigDecimal;
use InvalidArgumentException;
use LogicException;
use Tests\Feature\FeatureTestCase;

class StockServiceTest extends FeatureTestCase
{
    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
    }

    public function test_moving_average_cost_follows_documented_formula(): void
    {
        $beans = Ingredient::factory()->create(['name' => 'Biji kopi']);

        $this->stock->record($beans, IngredientMovement::OPENING, '1000', '250', 'Stok awal');
        $this->stock->record($beans, IngredientMovement::PURCHASE_RECEIPT, '1000', '300', 'Pembelian');
        $this->assertSame('275.0000', $beans->fresh()->average_cost);

        $sale = $this->stock->record($beans, IngredientMovement::SALE, '-500', null, 'Penjualan');
        $this->assertSame('275.0000', $sale->unit_cost, 'Stok keluar dibebankan dengan rata-rata saat itu');
        $this->assertSame('-137500.0000', $sale->total_cost);
        $this->assertSame('275.0000', $beans->fresh()->average_cost, 'Stok keluar tidak mengubah rata-rata');

        // (1500 × 275 + 500 × 325) / 2000 = 287,5
        $this->stock->record($beans, IngredientMovement::PURCHASE_RECEIPT, '500', '325', 'Pembelian');
        $fresh = $beans->fresh();
        $this->assertSame('2000.0000', $fresh->current_stock);
        $this->assertSame('287.5000', $fresh->average_cost);
    }

    public function test_purchase_after_stock_reaches_zero_takes_new_price(): void
    {
        $milk = Ingredient::factory()->unit('ml')->create();
        $this->stock->record($milk, IngredientMovement::OPENING, '1000', '20', 'Stok awal');
        $this->stock->record($milk, IngredientMovement::SALE, '-1000', null, 'Habis terjual');
        $this->stock->record($milk, IngredientMovement::PURCHASE_RECEIPT, '1000', '22', 'Pembelian');

        $this->assertSame('22.0000', $milk->fresh()->average_cost);
    }

    public function test_outbound_exceeding_stock_is_blocked_and_nothing_changes(): void
    {
        $sugar = Ingredient::factory()->create(['name' => 'Gula']);
        $this->stock->record($sugar, IngredientMovement::OPENING, '100', '16', 'Stok awal');

        try {
            $this->stock->record($sugar, IngredientMovement::SALE, '-100.0001', null, 'Penjualan');
            $this->fail('Seharusnya diblokir');
        } catch (InsufficientStockException $e) {
            $this->assertSame('Gula', $e->shortages[0]['name']);
            $this->assertSame('100', $e->shortages[0]['available']);
        }

        $this->assertSame('100.0000', $sugar->fresh()->current_stock);
        $this->assertSame(1, IngredientMovement::where('ingredient_id', $sugar->id)->count());
    }

    public function test_ledger_sum_always_equals_balance(): void
    {
        $item = Ingredient::factory()->create();
        $ops = [
            [IngredientMovement::OPENING, '50.5', '10'],
            [IngredientMovement::PURCHASE_RECEIPT, '20.25', '12.5'],
            [IngredientMovement::SALE, '-7.333', null],
            [IngredientMovement::WASTE, '-0.4170', null],
            [IngredientMovement::ADJUSTMENT_IN, '3', '11'],
            [IngredientMovement::OPNAME, '-1.5', null],
        ];
        foreach ($ops as [$type, $qty, $cost]) {
            $this->stock->record($item, $type, $qty, $cost, 'uji');
        }

        $sum = IngredientMovement::where('ingredient_id', $item->id)->get()->pluck('quantity')
            ->reduce(fn (BigDecimal $c, $q) => $c->plus($q), BigDecimal::zero());
        $this->assertTrue($sum->isEqualTo($item->fresh()->current_stock));
        $this->assertSame($item->fresh()->current_stock, IngredientMovement::where('ingredient_id', $item->id)->latest('id')->first()->balance_after);
    }

    public function test_movement_records_reference_user_reason_and_time(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $item = Ingredient::factory()->create();

        $m = $this->stock->record($item, IngredientMovement::OPENING, '10', '5', 'Saldo awal pembukaan outlet', $item);

        $this->assertSame($admin->id, $m->user_id);
        $this->assertSame('Saldo awal pembukaan outlet', $m->reason);
        $this->assertSame($item->getMorphClass(), $m->reference_type);
        $this->assertNotNull($m->occurred_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'stock.opening', 'auditable_id' => $item->id]);
    }

    public function test_sign_and_reason_rules_are_enforced(): void
    {
        $item = Ingredient::factory()->create();

        foreach ([
            [IngredientMovement::PURCHASE_RECEIPT, '-1'],
            [IngredientMovement::SALE, '1'],
            [IngredientMovement::OPENING, '0'],
            ['tidak_ada', '1'],
        ] as [$type, $qty]) {
            try {
                $this->stock->record($item, $type, $qty, '1', 'uji');
                $this->fail("{$type} {$qty} seharusnya ditolak");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->stock->record($item, IngredientMovement::OPENING, '1', '1', '   ');
    }

    public function test_stock_columns_cannot_be_mass_assigned(): void
    {
        $item = Ingredient::create([
            'base_unit_id' => IngredientUnit::where('code', 'g')->value('id'),
            'code' => 'X-1', 'name' => 'Uji', 'current_stock' => '999', 'average_cost' => '1',
        ]);

        $this->assertSame('0.0000', $item->fresh()->current_stock);
        $this->assertSame('0.0000', $item->fresh()->average_cost);
    }

    public function test_ledger_rows_are_immutable(): void
    {
        $item = Ingredient::factory()->create();
        $m = $this->stock->record($item, IngredientMovement::OPENING, '1', '1', 'uji');

        $this->expectException(LogicException::class);
        $m->update(['quantity' => '100']);
    }

    public function test_assert_available_reports_every_shortage(): void
    {
        $a = Ingredient::factory()->create(['name' => 'A']);
        $b = Ingredient::factory()->unit('ml')->create(['name' => 'B']);
        $c = Ingredient::factory()->create(['name' => 'C']);
        $this->stock->record($a, IngredientMovement::OPENING, '10', '1', 'uji');
        $this->stock->record($c, IngredientMovement::OPENING, '100', '1', 'uji');

        try {
            $this->stock->assertAvailable([
                $a->id => BigDecimal::of('18'),
                $b->id => BigDecimal::of('150'),
                $c->id => BigDecimal::of('10'),
            ]);
            $this->fail('Seharusnya ada kekurangan');
        } catch (InsufficientStockException $e) {
            $this->assertSame(['A', 'B'], array_column($e->shortages, 'name'));
            $this->assertSame('ml', $e->shortages[1]['unit']);
        }
    }
}
