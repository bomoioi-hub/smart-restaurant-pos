<?php

namespace Tests\Feature\Reports;

use App\Models\CashierShift;
use App\Models\ExpenseCategory;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Models\Order;
use App\Services\Finance\ExpenseService;
use App\Services\Inventory\StockService;
use App\Services\Pos\ShiftService;
use App\Services\Reports\ReportService;
use App\Services\SettingService;
use App\Support\PermissionCatalog;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Pos\PosTestCase;

/**
 * Rekonsiliasi laporan dengan hitungan manual.
 * Biaya 1 latte = 18 g kopi × Rp250 + 150 ml susu × Rp20 = Rp7.500; extra shot = 18 g × Rp250 = Rp4.500.
 */
class ProfitLossTest extends PosTestCase
{
    private function pay(array $items, int $tendered): array
    {
        return $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => $items, 'payments' => [['payment_method_id' => $this->cash(), 'tendered' => $tendered]],
        ]))->assertCreated()->json('order');
    }

    private function scenario(): void
    {
        // A: 2 latte = 56.000 (HPP 15.000). B: latte + shot = 34.000 (HPP 12.000).
        $a = $this->pay([['product_id' => $this->latte->id, 'quantity' => 2]], 56000);
        $this->pay([['product_id' => $this->latte->id, 'quantity' => 1, 'modifier_ids' => [$this->shot->id]]], 34000);

        // C: dikirim ke dapur lalu di-void tanpa restock → bukan pendapatan, tercatat waste 7.500.
        $c = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload(['items' => [['product_id' => $this->latte->id, 'quantity' => 1]]]))->json('order');
        $auth = $this->approval('void');
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$c['id']}/void", [
            'reason' => 'Pelanggan pergi', 'restock' => false, 'authorization' => ['id' => $auth['id'], 'token' => $auth['token']],
        ])->assertOk();

        // Refund 1 latte dari pesanan A dengan bahan kembali ke stok: −28.000 pendapatan, −7.500 HPP.
        app(ShiftService::class)->open($this->manager, 0);
        $this->actingAs($this->manager)->post("/orders/{$a['id']}/refund", [
            'quantities' => [$a['items'][0]['id'] => 1], 'reason' => 'Salah pesan', 'restock' => '1', 'payment_method_id' => $this->cash(),
        ])->assertSessionHas('success');

        // Susu tumpah 100 ml = 2.000.
        app(StockService::class)->record($this->milk, IngredientMovement::WASTE, '-100', null, 'tumpah');

        // Pengeluaran: listrik 50.000 + kas kecil shift 10.000; satu pengeluaran dibatalkan tidak dihitung.
        $svc = app(ExpenseService::class);
        $listrik = ExpenseCategory::where('name', 'Listrik & air')->value('id');
        $svc->record(['expense_date' => now()->toDateString(), 'expense_category_id' => $listrik, 'amount' => 50000, 'payment_method' => 'transfer', 'description' => 'Token listrik'], $this->manager->id);
        $wrong = $svc->record(['expense_date' => now()->toDateString(), 'expense_category_id' => $listrik, 'amount' => 999000, 'payment_method' => 'cash', 'description' => 'salah ketik'], $this->manager->id);
        $svc->cancel($wrong, 'salah ketik nominal', $this->manager->id);
        $shift = CashierShift::where('user_id', $this->cashier->id)->where('status', 'open')->firstOrFail();
        app(ShiftService::class)->addTransaction($shift, 'expense', 10000, 'Beli es batu', $this->cashier);
    }

    public function test_profit_and_loss_reconciles_with_manual_calculation(): void
    {
        $this->scenario();
        [$start, $end] = ReportService::range(now()->toDateString(), now()->toDateString());
        $pl = app(ReportService::class)->profitLoss($start, $end);

        $this->assertSame(2, $pl['sales']['orders'], 'Pesanan void tidak dihitung');
        $this->assertSame(90000, $pl['sales']['grand_total']);
        $this->assertSame(28000, $pl['sales']['refund_total']);
        $this->assertSame(62000, $pl['sales']['revenue']);
        $this->assertSame(27000, $pl['cogs']['sold']);
        $this->assertSame(7500, $pl['cogs']['returned']);
        $this->assertSame(19500, $pl['cogs']['total']);
        $this->assertSame(42500, $pl['gross_profit']);
        $this->assertSame(9500, $pl['inventory_loss']['by_type'][IngredientMovement::WASTE]);
        $this->assertSame(9500, $pl['inventory_loss']['total']);
        $this->assertSame(60000, $pl['expenses']['total']);
        $this->assertSame(['Listrik & air' => 50000, ExpenseCategory::PETTY_CASH => 10000], $pl['expenses']['by_category']);
        $this->assertSame(-27000, $pl['net_profit']);

        // Identitas komponen tagihan harus selalu terpenuhi.
        $s = $pl['sales'];
        $this->assertSame($s['grand_total'], $s['gross_sales'] - $s['item_discount'] - $s['order_discount'] + $s['service_charge'] + $s['tax'] + $s['rounding']);

        // Uang per metode: tunai 90.000 diterima, 28.000 direfund.
        $cash = app(ReportService::class)->byPaymentMethod($start, $end)->firstWhere('method', 'Tunai');
        $this->assertSame([90000, 28000, 62000], [$cash['received'], $cash['refunded'], $cash['net']]);
        $this->assertSame(90000, app(ReportService::class)->daily($start, $end)->sum('grand_total'));
        $latte = app(ReportService::class)->byProduct($start, $end)->firstWhere('name', 'Cafe Latte');
        $this->assertSame([3, 1, 90000], [$latte['qty'], $latte['refunded_qty'], $latte['sales']]);
    }

    public function test_tax_is_not_revenue_and_refund_tax_is_split(): void
    {
        app(SettingService::class)->update(['tax_enabled' => true, 'tax_rate' => '10']);
        $order = $this->pay([['product_id' => $this->latte->id, 'quantity' => 1]], 30800);
        $this->assertSame(30800, $order['totals']['grand_total']);

        [$start, $end] = ReportService::range(now()->toDateString(), now()->toDateString());
        $s = app(ReportService::class)->salesSummary($start, $end);
        $this->assertSame(2800, $s['tax']);
        $this->assertSame(28000, $s['revenue']);

        app(ShiftService::class)->open($this->manager, 0);
        $this->actingAs($this->manager)->post("/orders/{$order['id']}/refund", [
            'quantities' => [$order['items'][0]['id'] => 1], 'reason' => 'Batal', 'restock' => '1', 'payment_method_id' => $this->cash(),
        ])->assertSessionHas('success');
        $s = app(ReportService::class)->salesSummary($start, $end);
        $this->assertSame([30800, 2800, 28000], [$s['refund_total'], $s['refund_tax'], $s['refund_excl_tax']]);
        $this->assertSame(0, $s['revenue']);
    }

    public function test_reports_respect_period_boundaries(): void
    {
        $this->pay([['product_id' => $this->latte->id, 'quantity' => 1]], 28000);
        Order::query()->update(['paid_at' => now()->subDays(2)->setTime(23, 59, 59)]);
        $this->pay([['product_id' => $this->latte->id, 'quantity' => 1]], 28000);

        $svc = app(ReportService::class);
        [$s, $e] = ReportService::range(now()->toDateString(), now()->toDateString());
        $this->assertSame(1, $svc->salesSummary($s, $e)['orders']);
        [$s, $e] = ReportService::range(now()->subDays(2)->toDateString(), now()->toDateString());
        $this->assertSame(2, $svc->salesSummary($s, $e)['orders']);
        $this->assertCount(3, $svc->daily($s, $e), 'Hari tanpa transaksi tetap tampil');
        $this->assertSame(0, $svc->daily($s, $e)[1]['orders']);
    }

    public function test_pages_and_exports(): void
    {
        $this->scenario();
        $owner = $this->userWithRole(PermissionCatalog::OWNER);
        $q = '?from='.now()->toDateString().'&to='.now()->toDateString();

        $this->actingAs($owner)->get('/reports/profit-loss'.$q)->assertOk()->assertSee('Laba bersih')->assertSee('− Rp 27.000', false);
        $this->actingAs($owner)->get('/reports/sales'.$q)->assertOk()->assertSee('Cafe Latte')->assertSee('Rp 62.000');
        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertSee('Rp 62.000')->assertSee('Laba bersih');

        $pdf = $this->actingAs($owner)->get('/reports/profit-loss'.$q.'&export=pdf')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($owner)->get('/reports/sales'.$q.'&export=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');

        foreach (['sales' => 'Ringkasan', 'profit-loss' => 'Laba Rugi'] as $report => $sheet) {
            $res = $this->actingAs($owner)->get("/reports/{$report}{$q}&export=xlsx")->assertOk();
            $path = tempnam(sys_get_temp_dir(), 'xlsx');
            file_put_contents($path, $res->streamedContent());
            $book = IOFactory::load($path);
            $this->assertNotNull($book->getSheetByName($sheet));
            $values = collect($book->getSheetByName($sheet)->toArray(null, true, false))->flatten()->filter();
            if ($report === 'profit-loss') {
                $this->assertTrue($values->contains(-27000), 'Laba bersih tertulis sebagai angka');
            } else {
                $this->assertTrue($values->contains(62000));
            }
            @unlink($path);
        }
        $this->assertDatabaseHas('audit_logs', ['event' => 'report.exported']);
    }

    public function test_access_control(): void
    {
        $this->actingAs($this->cashier)->get('/reports/sales')->assertForbidden();
        $this->actingAs($this->cashier)->get('/dashboard')->assertForbidden();
        $this->actingAs($this->cashier)->get('/finance/expenses')->assertForbidden();
        $kitchen = $this->userWithRole(PermissionCatalog::KITCHEN);
        $this->actingAs($kitchen)->get('/customers')->assertForbidden();

        // Manager melihat laporan penjualan & dashboard, tetapi bukan laba rugi.
        $this->actingAs($this->manager)->get('/reports/sales')->assertOk()->assertDontSee('<th class="text-end">HPP</th>', false);
        $this->actingAs($this->manager)->get('/reports/profit-loss')->assertForbidden();
        $this->actingAs($this->manager)->get('/dashboard')->assertOk()->assertDontSee('Laba bersih');
        $this->actingAs($this->manager)->get('/reports/profit-loss?export=xlsx')->assertForbidden();
    }

    public function test_dashboard_lists_low_stock(): void
    {
        $this->milk->forceFill(['min_stock' => '5000'])->save();
        $owner = $this->userWithRole(PermissionCatalog::OWNER);
        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertSee('Susu')->assertSee('Belum ada pembayaran hari ini.');
        $this->assertNotNull(IngredientUnit::first());
    }
}
