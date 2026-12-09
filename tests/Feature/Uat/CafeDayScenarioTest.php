<?php

namespace Tests\Feature\Uat;

use App\Models\Expense;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Models\KitchenOrder;
use App\Models\Order;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\Pos\ShiftService;
use App\Services\Reports\ReportService;
use App\Support\PermissionCatalog;
use Brick\Math\BigDecimal;
use Tests\Feature\Pos\PosTestCase;

/**
 * Skenario UAT otomatis: satu hari operasional kafe dari pembelian bahan sampai
 * tutup shift dan laporan laba rugi. Setiap angka akhir dihitung tangan di komentar
 * sehingga bila ada modul yang menghitung berbeda, tes ini menunjuk modul tersebut.
 *
 * Tanpa pajak dan service charge (diatur di PosTestCase).
 */
class CafeDayScenarioTest extends PosTestCase
{
    public function test_one_full_cafe_day_reconciles_stock_cash_and_profit(): void
    {
        $day = ReportService::range(now()->toDateString(), now()->toDateString());

        // 1. Pagi: bagian gudang membeli kopi 1 kg @ Rp300.000 dan susu 5 l @ Rp20.000.
        $gudang = $this->userWithRole(PermissionCatalog::INVENTORY, ['username' => 'gudang']);
        $supplier = Supplier::create(['name' => 'CV Kopi Gayo', 'lead_time_days' => 1, 'is_active' => true]);
        $kg = IngredientUnit::where('code', 'kg')->value('id');
        $l = IngredientUnit::where('code', 'l')->value('id');
        $this->actingAs($gudang)->post('/purchasing/purchases', [
            'supplier_id' => $supplier->id, 'order_date' => now()->toDateString(),
            'items' => [
                ['ingredient_id' => $this->beans->id, 'unit_id' => $kg, 'quantity' => '1', 'unit_price' => 300000],
                ['ingredient_id' => $this->milk->id, 'unit_id' => $l, 'quantity' => '5', 'unit_price' => 20000],
            ],
        ])->assertRedirect();
        $po = Purchase::with('items')->firstOrFail();
        $this->actingAs($gudang)->post("/purchasing/purchases/{$po->id}/order")->assertRedirect();

        // Barang datang tetapi belum divalidasi: stok belum boleh bertambah.
        $this->actingAs($gudang)->post("/purchasing/purchases/{$po->id}/receipts", [
            'received_date' => now()->toDateString(), 'delivery_note' => 'SJ-UAT',
            'items' => [
                ['purchase_item_id' => $po->items[0]->id, 'quantity' => '1'],
                ['purchase_item_id' => $po->items[1]->id, 'quantity' => '5'],
            ],
        ])->assertSessionHas('success');
        $this->assertSame('1000.0000', $this->stockOf($this->beans), 'Stok bertambah hanya setelah validasi');
        $receipt = $po->receipts()->firstOrFail();
        $this->actingAs($gudang)->post("/purchasing/receipts/{$receipt->id}/validate")->assertSessionHas('success');
        // Kopi: (1000×250 + 1000×300) / 2000 = 275 per gram. Susu tetap 20 per ml.
        $this->assertSame('2000.0000', $this->stockOf($this->beans));
        $this->assertSame('275.0000', (string) $this->beans->fresh()->average_cost);
        $this->assertSame('6000.0000', $this->stockOf($this->milk));

        // 2. Pesanan makan di tempat masuk dapur, dimasak, lalu dibayar QRIS + tunai.
        $o1 = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'order_type' => 'dine_in', 'dining_table_id' => $this->table->id,
        ]))->assertCreated()->json('order');
        $chef = $this->userWithRole(PermissionCatalog::KITCHEN, ['username' => 'koki']);
        $ticket = KitchenOrder::where('order_id', $o1['id'])->firstOrFail();
        foreach (['cooking', 'ready', 'served'] as $status) {
            $this->actingAs($chef)->postJson("/kitchen/tickets/{$ticket->id}/advance")
                ->assertOk()->assertJsonPath('status', $status);
        }
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$o1['id']}/payments", ['payments' => [
            ['payment_method_id' => $this->qris(), 'amount' => 30000, 'reference_no' => 'QR-UAT-1'],
            ['payment_method_id' => $this->cash(), 'tendered' => 50000],
        ]])->assertOk()->assertJsonPath('order.status', 'paid')->assertJsonPath('order.totals.change_total', 24000);

        // 3. Bawa pulang: latte + extra shot, tunai.
        $o2 = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'quantity' => 1, 'modifier_ids' => [$this->shot->id]]],
            'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 50000]],
        ]))->assertCreated()->json('order');
        $this->assertSame(34000, $o2['totals']['grand_total']);

        // 4. Diskon 10% hanya dengan persetujuan manager.
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'quantity' => 1]],
            'discount' => ['type' => 'percent', 'value' => '10'],
        ]))->assertStatus(422);
        $auth = $this->approval('discount');
        $o3 = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'quantity' => 1]],
            'discount' => ['type' => 'percent', 'value' => '10'],
            'authorization' => ['id' => $auth['id'], 'token' => $auth['token']],
            'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 25200]],
        ]))->assertCreated()->json('order');
        $this->assertSame(25200, $o3['totals']['grand_total']);

        // 5. Salah input dibatalkan (void) dengan persetujuan; bahan dikembalikan.
        $o4 = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload())->json('order');
        $void = $this->approval('void');
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$o4['id']}/void", [
            'reason' => 'Salah input', 'restock' => true, 'authorization' => ['id' => $void['id'], 'token' => $void['token']],
        ])->assertOk()->assertJsonPath('order.status', 'void');

        // 6. Pesanan yang bahannya tidak cukup ditolak tanpa jejak setengah jadi.
        $before = Order::count();
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'quantity' => 100]],
        ]))->assertStatus(422);
        $this->assertSame($before, Order::count());

        // 7. Pelanggan mengembalikan pesanan diskon; refund tunai disetujui manager, bahan kembali.
        $this->actingAs($this->cashier)->post("/orders/{$o3['id']}/refund", [
            'quantities' => [$o3['items'][0]['id'] => 1], 'reason' => 'Rasa tidak sesuai', 'restock' => '1',
            'payment_method_id' => $this->cash(), 'approver_username' => 'manajer', 'approver_pin' => '482916',
        ])->assertSessionHas('success');
        $this->assertSame(Order::REFUNDED, Order::find($o3['id'])->status);

        // 8. Kasir membeli es batu dari laci; tercatat sebagai pengeluaran kas kecil.
        $shift = app(ShiftService::class)->current($this->cashier);
        $this->actingAs($this->cashier)->post("/shifts/{$shift->id}/transactions", [
            'type' => 'expense', 'amount' => '15.000', 'description' => 'Beli es batu',
        ])->assertSessionHas('success');
        $this->assertSame(15000, (int) Expense::sum('amount'));

        // 9. Tutup shift. Kas seharusnya: 200.000 awal + (26.000 + 34.000 + 25.200) tunai
        //    − 25.200 refund − 15.000 es batu = 245.000.
        $this->assertSame(245000, app(ShiftService::class)->summary($shift)['expected_cash']);
        $this->actingAs($this->cashier)->put("/shifts/{$shift->id}/close", ['actual_cash' => '245.000'])->assertRedirect();
        $shift->refresh();
        $this->assertSame(0, $shift->cash_difference);

        // 10. Stok: kopi 2000 − (36 + 36 + 18) + 18 refund = 1928 g; susu 6000 − (300 + 150 + 150) + 150 = 5550 ml.
        $this->assertSame('1928.0000', $this->stockOf($this->beans));
        $this->assertSame('5550.0000', $this->stockOf($this->milk));
        // Kartu stok harus cocok dengan saldo: jumlah semua mutasi = stok sekarang.
        foreach ([$this->beans, $this->milk] as $ingredient) {
            $this->assertLedgerMatchesBalance($ingredient);
        }

        // 11. Laba rugi hari ini.
        //   Pendapatan = 56.000 + 34.000 + 25.200 − 25.200 refund = 90.000
        //   HPP: pesanan 1 = 2×(18×275 + 150×20) = 15.900; pesanan 2 = 36×275 + 3.000 = 12.900;
        //        pesanan 3 = 18×275 + 3.000 = 7.950, lalu dikembalikan ke stok −7.950 → 28.800
        //   Laba kotor 61.200; pengeluaran 15.000; laba bersih 46.200.
        $pl = app(ReportService::class)->profitLoss(...$day);
        $this->assertSame(90000, $pl['sales']['revenue']);
        $this->assertSame(28800, $pl['cogs']['total']);
        $this->assertSame(61200, $pl['gross_profit']);
        $this->assertSame(0, $pl['inventory_loss']['total']);
        $this->assertSame(15000, $pl['expenses']['total']);
        $this->assertSame(46200, $pl['net_profit']);

        // 12. Jejak audit untuk tindakan sensitif.
        foreach (['order.void', 'shift.closed'] as $event) {
            $this->assertDatabaseHas('audit_logs', ['event' => $event]);
        }

        // 13. Pemilik membuka laporan dan unduhan tanpa galat.
        $owner = $this->userWithRole(PermissionCatalog::OWNER, ['username' => 'pemilik']);
        $q = '?from='.now()->toDateString().'&to='.now()->toDateString();
        $this->actingAs($owner)->get('/dashboard')->assertOk();
        $this->actingAs($owner)->get('/reports/profit-loss'.$q)->assertOk()->assertSee('46.200');
        $this->actingAs($owner)->get('/reports/sales'.$q)->assertOk();
        $this->actingAs($owner)->get("/shifts/{$shift->id}")->assertOk();
    }

    private function assertLedgerMatchesBalance(Ingredient $ingredient): void
    {
        $sum = IngredientMovement::where('ingredient_id', $ingredient->id)->get()
            ->reduce(fn (BigDecimal $carry, $m) => $carry->plus((string) $m->quantity), BigDecimal::zero())->toScale(4);
        $this->assertSame($this->stockOf($ingredient), (string) $sum, "Kartu stok {$ingredient->name} tidak cocok dengan saldo");
    }
}
