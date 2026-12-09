<?php

namespace Tests\Feature\Pos;

use App\Models\DiningTable;
use App\Models\IngredientMovement;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Pos\ShiftService;
use App\Support\PermissionCatalog;

class OrderFlowTest extends PosTestCase
{
    public function test_submit_deducts_stock_by_recipe_and_records_cost(): void
    {
        $res = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload())->assertCreated();

        $order = Order::findOrFail($res->json('order.id'));
        $this->assertSame(Order::OPEN, $order->status);
        $this->assertSame(56000, $order->grand_total);
        $this->assertSame('964.0000', $this->stockOf($this->beans), '1000 − 2×18');
        $this->assertSame('700.0000', $this->stockOf($this->milk), '1000 − 2×150');
        // HPP = 2 × (18×250 + 150×20) = 15.000
        $this->assertSame('15000.0000', $order->items->first()->cost_total);
        $this->assertSame(2, IngredientMovement::where('type', 'sale')->where('reference_type', 'order_item')->count());
        $this->assertMatchesRegularExpression('/^ORD-\d{6}-0001$/', $order->order_number);
    }

    public function test_modifier_recipe_adds_ingredients_and_price(): void
    {
        $res = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'quantity' => 1, 'modifier_ids' => [$this->shot->id], 'notes' => 'less ice']],
        ]))->assertCreated();

        $this->assertSame(34000, $res->json('order.totals.grand_total'));
        $this->assertSame('964.0000', $this->stockOf($this->beans), 'Latte 18 g + extra shot 18 g');
        $this->assertSame(['Extra shot'], $res->json('order.items.0.modifiers'));
    }

    public function test_insufficient_stock_blocks_order_and_changes_nothing(): void
    {
        $res = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'quantity' => 7]], // susu butuh 1.050 ml, tersedia 1.000
        ]))->assertStatus(422);

        $this->assertSame('Susu', $res->json('shortages.0.name'));
        $this->assertSame(0, Order::count(), 'Pesanan tidak tersimpan setengah jadi');
        $this->assertSame('1000.0000', $this->stockOf($this->milk));
    }

    public function test_hold_does_not_touch_stock_and_resume_then_submit_does(): void
    {
        $held = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload(['action' => 'hold']))->assertCreated();
        $id = $held->json('order.id');
        $this->assertSame('held', $held->json('order.status'));
        $this->assertSame('1000.0000', $this->stockOf($this->beans));

        $this->actingAs($this->cashier)->getJson('/pos/orders/open')->assertOk()->assertJsonPath('orders.0.id', $id);

        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'order_id' => $id, 'items' => [['product_id' => $this->latte->id, 'quantity' => 3]],
        ]))->assertCreated()->assertJsonPath('order.status', 'open')->assertJsonPath('order.id', $id);

        $this->assertSame('946.0000', $this->stockOf($this->beans));
        $this->assertSame(1, Order::count());
    }

    public function test_cash_payment_with_change_and_receipt(): void
    {
        $res = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 100000]],
        ]))->assertCreated();

        $res->assertJsonPath('order.status', 'paid')
            ->assertJsonPath('order.totals.paid_total', 56000)
            ->assertJsonPath('order.totals.change_total', 44000);
        $p = Payment::firstOrFail();
        $this->assertSame(56000, $p->amount, 'Nilai pembayaran tanpa kembalian');
        $this->assertSame(100000, $p->tendered_amount);
        $this->assertSame(44000, $p->change_amount);

        $this->actingAs($this->cashier)->get("/orders/{$res->json('order.id')}/receipt?w=58")
            ->assertOk()->assertSee('Cafe Latte')->assertSee('44.000')->assertSee('58mm', false);
    }

    public function test_split_payment_across_qris_and_cash(): void
    {
        $order = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload())->json('order');

        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/payments", ['payments' => [
            ['payment_method_id' => $this->qris(), 'amount' => 30000],
        ]])->assertJsonPath('order.message', null)->assertStatus(422);

        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/payments", ['payments' => [
            ['payment_method_id' => $this->qris(), 'amount' => 30000, 'reference_no' => 'QR-123'],
            ['payment_method_id' => $this->cash(), 'tendered' => 50000],
        ]])->assertOk()->assertJsonPath('order.status', 'paid')->assertJsonPath('order.totals.change_total', 24000);

        $this->assertSame([30000, 26000], Payment::orderBy('id')->pluck('amount')->all());
    }

    public function test_partial_payment_keeps_order_open_and_overpay_non_cash_is_rejected(): void
    {
        $order = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload())->json('order');

        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/payments", ['payments' => [
            ['payment_method_id' => $this->qris(), 'amount' => 60000, 'reference_no' => 'X'],
        ]])->assertStatus(422);

        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/payments", ['payments' => [
            ['payment_method_id' => $this->qris(), 'amount' => 20000, 'reference_no' => 'X'],
        ]])->assertOk()->assertJsonPath('order.status', 'open')->assertJsonPath('order.totals.balance_due', 36000);
    }

    public function test_dine_in_requires_table_and_marks_it_occupied_until_paid(): void
    {
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload(['order_type' => 'dine_in']))->assertStatus(422);

        $order = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'order_type' => 'dine_in', 'dining_table_id' => $this->table->id,
        ]))->json('order');
        $this->assertSame(DiningTable::OCCUPIED, $this->table->fresh()->status);

        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/items", [
            'items' => [['product_id' => $this->latte->id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('order.totals.grand_total', 84000);
        $this->assertSame('946.0000', $this->stockOf($this->beans), 'Item tambahan langsung mengurangi stok');

        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/payments", ['payments' => [
            ['payment_method_id' => $this->cash(), 'tendered' => 84000],
        ]])->assertOk();
        $this->assertSame(DiningTable::CLEANING, $this->table->fresh()->status, 'Setelah lunas meja menunggu dibersihkan');
    }

    public function test_split_bill_moves_items_and_recalculates_both_orders(): void
    {
        $order = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'quantity' => 3]],
        ]))->json('order');
        $itemId = $order['items'][0]['id'];

        $child = $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/split", [
            'items' => [['order_item_id' => $itemId, 'quantity' => 1]],
        ])->assertCreated()->json('order');

        $this->assertSame(28000, $child['totals']['grand_total']);
        $parent = Order::find($order['id']);
        $this->assertSame(56000, $parent->grand_total);
        $this->assertSame($parent->id, Order::find($child['id'])->parent_order_id);
        $this->assertSame('946.0000', $this->stockOf($this->beans), 'Split tidak mengubah stok');
        $costs = Order::with('items')->get()->flatMap->items->pluck('cost_total')->all();
        $this->assertEqualsCanonicalizing(['15000.0000', '7500.0000'], $costs);

        // Tidak boleh memindahkan semua item.
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/split", [
            'items' => [['order_item_id' => $itemId, 'quantity' => 2]],
        ])->assertStatus(422);
    }

    public function test_pos_requires_open_shift(): void
    {
        $other = $this->userWithRole(PermissionCatalog::CASHIER);

        $this->actingAs($other)->get('/pos')->assertRedirect('/shifts/create');
        $this->actingAs($other)->postJson('/pos/orders', $this->orderPayload())
            ->assertStatus(422)->assertJsonPath('message', 'Buka shift kasir terlebih dahulu.');
    }

    public function test_variant_is_required_when_product_has_variants_and_unavailable_products_are_rejected(): void
    {
        $regular = $this->latte->variants()->create(['name' => 'Regular']);
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload())->assertStatus(422);
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'product_variant_id' => $regular->id, 'quantity' => 1]],
        ]))->assertCreated();

        $this->latte->update(['is_available' => false]);
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'product_variant_id' => $regular->id, 'quantity' => 1]],
        ]))->assertStatus(422)->assertJsonPath('message', 'Cafe Latte sedang tidak tersedia.');
    }

    public function test_order_numbers_are_sequential_and_paid_orders_cannot_be_deleted(): void
    {
        $a = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload(['action' => 'hold']))->json('order.order_number');
        $b = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 56000]],
        ]))->json('order');
        $this->assertStringEndsWith('-0001', $a);
        $this->assertStringEndsWith('-0002', $b['order_number']);

        $this->expectException(\LogicException::class);
        Order::find($b['id'])->delete();
    }

    public function test_shift_summary_counts_cash_sales_without_change(): void
    {
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 100000]],
        ]));
        $shift = app(ShiftService::class)->current($this->cashier);
        $summary = app(ShiftService::class)->summary($shift);

        $this->assertSame(56000, $summary['cash_sales']);
        $this->assertSame(256000, $summary['expected_cash'], 'Modal 200.000 + penjualan tunai 56.000');
    }
}
