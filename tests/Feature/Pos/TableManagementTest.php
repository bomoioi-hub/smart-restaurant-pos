<?php

namespace Tests\Feature\Pos;

use App\Models\DiningTable;
use App\Models\KitchenOrder;
use App\Models\Order;
use App\Models\TableSession;

class TableManagementTest extends PosTestCase
{
    private DiningTable $b1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->b1 = DiningTable::create(['number' => 'B1', 'capacity' => 2]);
    }

    private function dineIn(DiningTable $table, int $qty = 1): array
    {
        return $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'order_type' => 'dine_in', 'dining_table_id' => $table->id, 'items' => [['product_id' => $this->latte->id, 'quantity' => $qty]],
        ]))->assertCreated()->json('order');
    }

    public function test_session_lifecycle_occupied_paid_cleaning_available(): void
    {
        $order = $this->dineIn($this->table);
        $this->assertSame(DiningTable::OCCUPIED, $this->table->fresh()->status);
        $this->assertSame(1, TableSession::whereNull('ended_at')->count());

        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/payments", ['payments' => [['payment_method_id' => $this->cash(), 'tendered' => 28000]]]);
        $this->assertSame(DiningTable::CLEANING, $this->table->fresh()->status);
        $this->assertSame('paid', TableSession::first()->end_reason);

        $this->actingAs($this->cashier)->put("/tables/{$this->table->id}/status", ['status' => 'available'])->assertSessionHas('success');
        $this->assertSame(DiningTable::AVAILABLE, $this->table->fresh()->status);
        $this->actingAs($this->cashier)->get("/tables/{$this->table->id}/history")->assertOk()->assertSee($order['order_number'])->assertSee('Lunas');
    }

    public function test_status_cannot_be_changed_manually_while_occupied(): void
    {
        $this->dineIn($this->table);

        $this->actingAs($this->cashier)->put("/tables/{$this->table->id}/status", ['status' => 'available'])->assertSessionHas('error');
        $this->actingAs($this->cashier)->put("/tables/{$this->table->id}/status", ['status' => 'occupied'])->assertSessionHasErrors('status');
        $this->assertSame(DiningTable::OCCUPIED, $this->table->fresh()->status);
    }

    public function test_move_table(): void
    {
        $order = $this->dineIn($this->table);

        $this->actingAs($this->cashier)->post("/orders/{$order['id']}/move-table", ['dining_table_id' => $this->b1->id])->assertSessionHas('success');

        $this->assertSame($this->b1->id, Order::find($order['id'])->dining_table_id);
        $this->assertSame(DiningTable::AVAILABLE, $this->table->fresh()->status);
        $this->assertSame(DiningTable::OCCUPIED, $this->b1->fresh()->status);
        $this->assertSame('moved', TableSession::where('dining_table_id', $this->table->id)->first()->end_reason);
        $this->assertDatabaseHas('audit_logs', ['event' => 'table.moved']);

        // Tidak boleh pindah ke meja yang sedang terisi.
        $other = $this->dineIn($this->table);
        $this->actingAs($this->cashier)->post("/orders/{$other['id']}/move-table", ['dining_table_id' => $this->b1->id])->assertSessionHas('error');
    }

    public function test_merge_tables_combines_bills_and_pays_once(): void
    {
        $a = $this->dineIn($this->table, 2);
        $b = $this->dineIn($this->b1, 1);

        $this->actingAs($this->cashier)->post("/orders/{$b['id']}/merge", ['target_order_id' => $a['id']])->assertSessionHas('success');

        $target = Order::find($a['id']);
        $source = Order::find($b['id']);
        $this->assertSame(84000, $target->grand_total);
        $this->assertSame(Order::MERGED, $source->status);
        $this->assertSame($target->id, $source->merged_into_order_id);
        $this->assertSame(0, $source->grand_total);
        $this->assertSame(2, KitchenOrder::where('order_id', $target->id)->count(), 'Tiket dapur ikut pindah');
        $this->assertSame(DiningTable::OCCUPIED, $this->b1->fresh()->status, 'Meja sumber tetap terisi');

        $this->actingAs($this->cashier)->postJson("/pos/orders/{$a['id']}/payments", ['payments' => [['payment_method_id' => $this->cash(), 'tendered' => 84000]]])
            ->assertJsonPath('order.status', 'paid');
        $this->assertSame(DiningTable::CLEANING, $this->table->fresh()->status);
        $this->assertSame(DiningTable::CLEANING, $this->b1->fresh()->status, 'Kedua meja menunggu dibersihkan');
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$b['id']}/payments", ['payments' => [['payment_method_id' => $this->cash(), 'tendered' => 1000]]])->assertStatus(422);
    }

    public function test_merge_is_refused_for_discounted_or_paid_or_same_orders(): void
    {
        $a = $this->dineIn($this->table);
        $this->actingAs($this->cashier)->post("/orders/{$a['id']}/merge", ['target_order_id' => $a['id']])->assertSessionHas('error');

        $takeaway = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload())->json('order');
        $this->actingAs($this->cashier)->post("/orders/{$takeaway['id']}/merge", ['target_order_id' => $a['id']])->assertSessionHas('error');
        $this->assertSame(Order::OPEN, Order::find($takeaway['id'])->status);
    }

    public function test_board_shows_tables_and_open_orders(): void
    {
        $order = $this->dineIn($this->table);

        $this->actingAs($this->cashier)->get('/tables/board')->assertOk()
            ->assertSee('A1')->assertSee('B1')->assertSee($order['order_number'])->assertSee('dapur: Menunggu');
    }
}
