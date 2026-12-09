<?php

namespace App\Services\Ai;

use App\Models\AiModel;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Services\Reports\ReportService;
use Illuminate\Support\Carbon;

/**
 * Mengumpulkan fakta bisnis 7 hari terakhir (sampai kemarin) dibanding 7 hari
 * sebelumnya. Isinya HANYA angka agregat dan nama menu/bahan; tidak ada data
 * pelanggan, nama kasir, nomor pesanan, atau kredensial.
 */
class InsightFactsService
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly StockNeedsService $needs,
    ) {}

    public function build(): array
    {
        $end = now()->subDay()->endOfDay();
        $start = $end->copy()->subDays(6)->startOfDay();
        $prevEnd = $start->copy()->subDay()->endOfDay();
        $prevStart = $prevEnd->copy()->subDays(6)->startOfDay();

        $now = $this->reports->profitLoss($start, $end);
        $prev = $this->reports->profitLoss($prevStart, $prevEnd);
        $daily = $this->reports->daily($start, $end);

        return [
            'periode' => [
                'mulai' => $start->toDateString(), 'selesai' => $end->toDateString(),
                'pembanding_mulai' => $prevStart->toDateString(), 'pembanding_selesai' => $prevEnd->toDateString(),
            ],
            'penjualan' => [
                'pendapatan_bersih' => $now['sales']['revenue'],
                'pendapatan_bersih_sebelumnya' => $prev['sales']['revenue'],
                'perubahan_pendapatan_persen' => $this->pct($now['sales']['revenue'], $prev['sales']['revenue']),
                'jumlah_pesanan' => $now['sales']['orders'],
                'jumlah_pesanan_sebelumnya' => $prev['sales']['orders'],
                'rata_rata_per_pesanan' => $now['sales']['average_ticket'],
                'rata_rata_per_pesanan_sebelumnya' => $prev['sales']['average_ticket'],
                'refund' => $now['sales']['refund_total'],
                'diskon' => $now['sales']['item_discount'] + $now['sales']['order_discount'],
            ],
            'hari' => $this->bestWorstDay($daily),
            'menu' => $this->menuMovers($start, $end, $prevStart, $prevEnd),
            'laba' => [
                'laba_kotor' => $now['gross_profit'],
                'margin_kotor_persen' => $now['gross_margin'],
                'margin_kotor_persen_sebelumnya' => $prev['gross_margin'],
                'selisih_persediaan' => $now['inventory_loss']['total'],
                'pengeluaran' => $now['expenses']['total'],
                'pengeluaran_terbesar' => array_slice($now['expenses']['by_category'], 0, 3, true),
                'laba_bersih' => $now['net_profit'],
                'laba_bersih_sebelumnya' => $prev['net_profit'],
            ],
            'stok' => $this->stock(),
            'prakiraan' => $this->forecast($now['sales']['revenue']),
            'utang_supplier' => $this->payables(),
        ];
    }

    private function pct(int|float $now, int|float $before): ?float
    {
        return $before > 0 ? round(($now - $before) / $before * 100, 1) : null;
    }

    private function bestWorstDay($daily): array
    {
        $withSales = $daily->filter(fn ($d) => $d['orders'] > 0);
        if ($withSales->isEmpty()) {
            return ['hari_tanpa_penjualan' => $daily->count()];
        }
        $name = fn ($d) => Carbon::parse($d['date'])->locale('id')->translatedFormat('l, d M');
        $best = $withSales->sortByDesc('grand_total')->first();
        $worst = $withSales->sortBy('grand_total')->first();

        return [
            'tertinggi' => ['tanggal' => $name($best), 'total_tagihan' => $best['grand_total']],
            'terendah' => ['tanggal' => $name($worst), 'total_tagihan' => $worst['grand_total']],
            'hari_tanpa_penjualan' => $daily->count() - $withSales->count(),
        ];
    }

    private function menuMovers(Carbon $start, Carbon $end, Carbon $prevStart, Carbon $prevEnd): array
    {
        $now = $this->reports->byProduct($start, $end)->keyBy('product_id');
        $prev = $this->reports->byProduct($prevStart, $prevEnd)->keyBy('product_id');

        $changes = $now->keys()->merge($prev->keys())->unique()->map(function ($id) use ($now, $prev) {
            $n = $now->get($id);
            $p = $prev->get($id);

            return ['nama' => $n['name'] ?? $p['name'], 'porsi' => $n['qty'] ?? 0, 'porsi_sebelumnya' => $p['qty'] ?? 0];
        })->map(fn ($r) => $r + ['selisih_porsi' => $r['porsi'] - $r['porsi_sebelumnya']]);

        return [
            'terlaris' => $now->sortByDesc('qty')->take(5)->map(fn ($r) => ['nama' => $r['name'], 'porsi' => $r['qty'], 'penjualan' => $r['sales']])->values()->all(),
            'naik' => $changes->filter(fn ($r) => $r['selisih_porsi'] >= 5)->sortByDesc('selisih_porsi')->take(3)->values()->all(),
            'turun' => $changes->filter(fn ($r) => $r['selisih_porsi'] <= -5)->sortBy('selisih_porsi')->take(3)->values()->all(),
        ];
    }

    private function stock(): array
    {
        $low = Ingredient::with('baseUnit')->where('is_active', true)->where('min_stock', '>', 0)
            ->whereColumn('current_stock', '<=', 'min_stock')->orderBy('name')->limit(10)->get()
            ->map(fn (Ingredient $i) => ['nama' => $i->name, 'stok' => (float) $i->current_stock, 'minimum' => (float) $i->min_stock, 'satuan' => $i->baseUnit->code])
            ->all();
        $critical = collect($this->needs->compute()['rows'])
            ->filter(fn ($r) => $r['days_of_cover'] !== null && $r['days_of_cover'] < 3)
            ->map(fn ($r) => ['nama' => $r['ingredient']->name, 'cukup_untuk_hari' => $r['days_of_cover']])
            ->values()->all();

        return ['di_bawah_minimum' => $low, 'diperkirakan_habis_kurang_3_hari' => $critical];
    }

    private function forecast(int $lastWeekRevenue): array
    {
        $model = AiModel::with('forecasts')->where('target', 'revenue')->where('is_active', true)->first();
        if (! $model || $model->status === 'insufficient' || $model->forecasts->isEmpty()) {
            return ['tersedia' => false, 'alasan' => $model?->message ?? 'Prakiraan lokal belum pernah dilatih.'];
        }
        $total = (int) round((float) $model->forecasts->sum('yhat'));

        return [
            'tersedia' => true,
            'prakiraan_7_hari' => $total,
            'perubahan_vs_7_hari_terakhir_persen' => $this->pct($total, $lastWeekRevenue),
            'model' => $model->algorithm,
            'rata_rata_meleset_persen' => $model->wape !== null ? round((float) $model->wape * 100, 1) : null,
            'dilatih' => $model->trained_at->toDateString(),
        ];
    }

    private function payables(): array
    {
        $due = Purchase::with('items')->whereIn('status', [Purchase::PARTIAL, Purchase::RECEIVED])
            ->where('payment_status', '!=', 'paid')->whereNotNull('due_date')
            ->whereDate('due_date', '<=', now()->addDays(7)->toDateString())->get()
            ->filter(fn (Purchase $p) => $p->amountDue() > 0);

        return ['jatuh_tempo_7_hari' => $due->count(), 'total' => (int) $due->sum(fn (Purchase $p) => $p->amountDue())];
    }
}
