<?php

namespace App\Services\Ai;

use App\Models\Holiday;
use App\Models\Order;
use App\Models\Promotion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menyiapkan data untuk layanan AI: hanya angka agregat per hari, tanpa data
 * pelanggan, kasir, atau nomor transaksi.
 *
 * Hari ini tidak ikut dikirim karena penjualannya belum lengkap; memasukkannya
 * akan membuat model mengira penjualan hari ini rendah.
 */
class ForecastDataService
{
    public function lastCompleteDay(): Carbon
    {
        return now()->subDay()->startOfDay();
    }

    private function base(Carbon $from, Carbon $to)
    {
        return DB::table('orders')->whereIn('orders.status', Order::REVENUE_STATUSES)
            ->whereBetween('orders.paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);
    }

    private function historyStart(Carbon $end): Carbon
    {
        return $end->copy()->subDays((int) config('ai.history_days') - 1);
    }

    /**
     * Penjualan harian tanpa pajak (total tagihan − PBJT), sejak hari lunas pertama.
     *
     * @return array<int, array{date:string, value:float}>
     */
    public function revenueSeries(?Carbon $end = null): array
    {
        $end ??= $this->lastCompleteDay();
        $rows = $this->base($this->historyStart($end), $end)
            ->selectRaw('DATE(orders.paid_at) as d, SUM(orders.grand_total - orders.tax_amount) as v')
            ->groupByRaw('DATE(orders.paid_at)')->orderBy('d')->get();

        return $this->fill($rows, $end);
    }

    /**
     * Menu terlaris 90 hari terakhir.
     *
     * @return array<int, int> product_id
     */
    public function topProductIds(?Carbon $end = null, ?int $limit = null): array
    {
        $end ??= $this->lastCompleteDay();

        return DB::table('order_items')
            ->joinSub($this->base($end->copy()->subDays(89), $end)->select('orders.id'), 'po', 'po.id', '=', 'order_items.order_id')
            ->selectRaw('order_items.product_id, SUM(order_items.quantity) as qty')
            ->groupBy('order_items.product_id')->orderByDesc('qty')->limit($limit ?? (int) config('ai.top_products'))
            ->pluck('order_items.product_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<int, array{date:string, value:float}> jumlah porsi terjual per hari */
    public function productSeries(int $productId, ?Carbon $end = null): array
    {
        $end ??= $this->lastCompleteDay();
        $rows = DB::table('order_items')
            ->joinSub($this->base($this->historyStart($end), $end)->select('orders.id', 'orders.paid_at'), 'po', 'po.id', '=', 'order_items.order_id')
            ->where('order_items.product_id', $productId)
            ->selectRaw('DATE(po.paid_at) as d, SUM(order_items.quantity) as v')
            ->groupByRaw('DATE(po.paid_at)')->orderBy('d')->get();

        return $this->fill($rows, $end);
    }

    /** @return array{holidays: array<int,string>, promo_days: array<int,string>} */
    public function calendar(Carbon $from, Carbon $to): array
    {
        $holidays = Holiday::whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())
            ->orderBy('date')->get()->map(fn (Holiday $h) => $h->date->toDateString())->all();

        $promoDays = [];
        foreach (Promotion::whereDate('end_date', '>=', $from->toDateString())->whereDate('start_date', '<=', $to->toDateString())->get() as $p) {
            for ($d = $p->start_date->copy()->max($from); $d->lte($p->end_date) && $d->lte($to); $d->addDay()) {
                $promoDays[$d->toDateString()] = true;
            }
        }

        return ['holidays' => $holidays, 'promo_days' => array_keys($promoDays)];
    }

    /** Lengkapi hari tanpa penjualan dengan 0, mulai dari hari pertama yang ada data. */
    private function fill($rows, Carbon $end): array
    {
        if ($rows->isEmpty()) {
            return [];
        }
        $values = $rows->mapWithKeys(fn ($r) => [substr((string) $r->d, 0, 10) => (float) $r->v]);
        $points = [];
        for ($d = Carbon::parse($values->keys()->first()); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $points[] = ['date' => $key, 'value' => $values[$key] ?? 0.0];
        }

        return $points;
    }
}
