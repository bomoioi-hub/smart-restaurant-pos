<?php

namespace App\Services\Reports;

use App\Models\Expense;
use App\Models\IngredientMovement;
use App\Models\Order;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Perhitungan laporan penjualan dan laba rugi.
 *
 * Definisi yang dipakai (lihat docs/TECHNICAL_SPECIFICATION.md §Laporan):
 *  - Pendapatan diakui saat pesanan LUNAS (paid_at), refund diakui pada tanggal refund.
 *  - Pajak (PBJT) adalah titipan untuk pemerintah, bukan pendapatan.
 *  - HPP = biaya bahan yang tercatat saat stok dikurangi untuk pesanan yang lunas
 *    pada periode, dikurangi biaya bahan yang dikembalikan ke stok karena refund.
 *  - Selisih persediaan = waste, kedaluwarsa, hasil opname, dan penyesuaian stok.
 *  - Pengeluaran operasional = tabel expenses (tidak termasuk pembelian bahan,
 *    karena pembelian adalah persediaan yang menjadi HPP ketika terpakai).
 * Semua nilai uang dalam Rupiah bulat; pecahan biaya dibulatkan setengah ke atas
 * hanya pada hasil akhir agar tidak terjadi akumulasi galat pembulatan.
 */
class ReportService
{
    public const INVENTORY_LOSS_TYPES = [
        IngredientMovement::WASTE, IngredientMovement::EXPIRED, IngredientMovement::OPNAME,
        IngredientMovement::ADJUSTMENT_IN, IngredientMovement::ADJUSTMENT_OUT,
    ];

    /** @return array{0: Carbon, 1: Carbon} */
    public static function range(string $from, string $to): array
    {
        return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
    }

    private function paidOrders(Carbon $start, Carbon $end)
    {
        return Order::query()->whereIn('orders.status', Order::REVENUE_STATUSES)->whereBetween('orders.paid_at', [$start, $end]);
    }

    /** Ringkasan penjualan (komponen pembentuk total tagihan). */
    public function salesSummary(Carbon $start, Carbon $end): array
    {
        $row = $this->paidOrders($start, $end)->selectRaw('COUNT(*) as orders,
            COALESCE(SUM(subtotal),0) as subtotal, COALESCE(SUM(item_discount_total),0) as item_discount,
            COALESCE(SUM(discount_amount),0) as order_discount, COALESCE(SUM(service_charge_amount),0) as service,
            COALESCE(SUM(tax_amount),0) as tax, COALESCE(SUM(rounding_amount),0) as rounding,
            COALESCE(SUM(grand_total),0) as grand')->first();

        $refunds = $this->refundSplit($start, $end);
        $items = (int) DB::table('order_items')->joinSub($this->paidOrders($start, $end)->select('orders.id'), 'po', 'po.id', '=', 'order_items.order_id')->sum('order_items.quantity');

        $orders = (int) $row->orders;
        $grand = (int) $row->grand;

        return [
            'orders' => $orders,
            'items' => $items,
            // subtotal tersimpan SETELAH diskon item; penjualan kotor = sebelum diskon apa pun.
            'gross_sales' => (int) $row->subtotal + (int) $row->item_discount,
            'item_discount' => (int) $row->item_discount,
            'order_discount' => (int) $row->order_discount,
            'net_sales' => (int) $row->subtotal - (int) $row->order_discount,
            'service_charge' => (int) $row->service,
            'tax' => (int) $row->tax,
            'rounding' => (int) $row->rounding,
            'grand_total' => $grand,
            'refund_total' => $refunds['total'],
            'refund_tax' => $refunds['tax'],
            'refund_excl_tax' => $refunds['excl_tax'],
            'refund_count' => $refunds['count'],
            'average_ticket' => $orders > 0 ? intdiv($grand, $orders) : 0,
            // Pendapatan bersih (omzet) tidak termasuk pajak dan sudah dikurangi refund.
            'revenue' => $grand - (int) $row->tax - $refunds['excl_tax'],
        ];
    }

    /**
     * Refund pada periode, dipisah menjadi porsi pajak dan non-pajak secara
     * proporsional terhadap tagihan aslinya (sama seperti alokasi refund).
     *
     * @return array{total:int, tax:int, excl_tax:int, count:int}
     */
    public function refundSplit(Carbon $start, Carbon $end): array
    {
        $rows = DB::table('refunds')->join('orders', 'orders.id', '=', 'refunds.order_id')
            ->whereBetween('refunds.created_at', [$start, $end])
            ->get(['refunds.amount', 'orders.grand_total', 'orders.tax_amount']);

        $total = 0;
        $tax = 0;
        foreach ($rows as $r) {
            $total += (int) $r->amount;
            if ((int) $r->grand_total > 0 && (int) $r->tax_amount > 0) {
                $tax += BigDecimal::of((int) $r->amount)->multipliedBy((int) $r->tax_amount)
                    ->dividedBy((int) $r->grand_total, 0, RoundingMode::HalfUp)->toInt();
            }
        }

        return ['total' => $total, 'tax' => $tax, 'excl_tax' => $total - $tax, 'count' => $rows->count()];
    }

    /** HPP periode (Rupiah, desimal penuh sebelum dibulatkan). */
    public function cogs(Carbon $start, Carbon $end): array
    {
        $sold = BigDecimal::of((string) (DB::table('order_items')
            ->joinSub($this->paidOrders($start, $end)->select('orders.id'), 'po', 'po.id', '=', 'order_items.order_id')
            ->sum('order_items.cost_total') ?: '0'));

        // Bahan yang kembali ke stok karena refund. Void hanya untuk pesanan yang belum
        // dibayar, jadi pembalikan pada pesanan yang pernah lunas pasti berasal dari refund.
        $returned = BigDecimal::of((string) (DB::table('ingredient_movements')
            ->join('order_items', 'order_items.id', '=', 'ingredient_movements.reference_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('ingredient_movements.reference_type', 'order_item')
            ->where('ingredient_movements.type', IngredientMovement::SALE_REVERSAL)
            ->whereNotNull('orders.paid_at')
            ->whereBetween('ingredient_movements.occurred_at', [$start, $end])
            ->sum('ingredient_movements.total_cost') ?: '0'));

        return [
            'sold' => $this->rupiah($sold),
            'returned' => $this->rupiah($returned),
            'total' => $this->rupiah($sold->minus($returned)),
        ];
    }

    /** Selisih persediaan per jenis; nilai positif = kerugian. */
    public function inventoryLoss(Carbon $start, Carbon $end): array
    {
        $rows = IngredientMovement::query()->whereIn('type', self::INVENTORY_LOSS_TYPES)
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('type, COALESCE(SUM(total_cost),0) as value')->groupBy('type')->pluck('value', 'type');

        $byType = [];
        $sum = BigDecimal::zero();
        foreach (self::INVENTORY_LOSS_TYPES as $type) {
            // total_cost bertanda: stok keluar negatif. Kerugian = kebalikannya.
            $value = BigDecimal::of((string) ($rows[$type] ?? '0'))->negated();
            $sum = $sum->plus($value);
            $byType[$type] = $this->rupiah($value);
        }

        return ['by_type' => $byType, 'total' => $this->rupiah($sum)];
    }

    public function expenses(Carbon $start, Carbon $end): array
    {
        $rows = Expense::recorded()->whereDate('expense_date', '>=', $start->toDateString())->whereDate('expense_date', '<=', $end->toDateString())
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->selectRaw('expense_categories.name as category, SUM(expenses.amount) as total')
            ->groupBy('expense_categories.name')->orderByDesc('total')->get();

        return [
            'by_category' => $rows->mapWithKeys(fn ($r) => [$r->category => (int) $r->total])->all(),
            'total' => (int) $rows->sum('total'),
        ];
    }

    /** Laporan laba rugi lengkap untuk satu periode. */
    public function profitLoss(Carbon $start, Carbon $end): array
    {
        $sales = $this->salesSummary($start, $end);
        $cogs = $this->cogs($start, $end);
        $loss = $this->inventoryLoss($start, $end);
        $expenses = $this->expenses($start, $end);

        $gross = $sales['revenue'] - $cogs['total'];
        $net = $gross - $loss['total'] - $expenses['total'];

        return [
            'period' => ['start' => $start, 'end' => $end],
            'sales' => $sales,
            'cogs' => $cogs,
            'gross_profit' => $gross,
            'gross_margin' => $sales['revenue'] > 0 ? round($gross / $sales['revenue'] * 100, 1) : null,
            'inventory_loss' => $loss,
            'expenses' => $expenses,
            'net_profit' => $net,
            'net_margin' => $sales['revenue'] > 0 ? round($net / $sales['revenue'] * 100, 1) : null,
        ];
    }

    /** Penjualan per hari dalam periode (hari tanpa transaksi tetap muncul bernilai 0). */
    public function daily(Carbon $start, Carbon $end): Collection
    {
        $rows = $this->paidOrders($start, $end)->get(['paid_at', 'grand_total', 'tax_amount'])
            ->groupBy(fn (Order $o) => $o->paid_at->toDateString());
        $refunds = DB::table('refunds')->whereBetween('created_at', [$start, $end])->get(['created_at', 'amount'])
            ->groupBy(fn ($r) => Carbon::parse($r->created_at)->toDateString());

        $days = collect();
        for ($d = $start->copy()->startOfDay(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $orders = $rows->get($key, collect());
            $days->push([
                'date' => $key,
                'orders' => $orders->count(),
                'grand_total' => (int) $orders->sum('grand_total'),
                'tax' => (int) $orders->sum('tax_amount'),
                'refunds' => (int) $refunds->get($key, collect())->sum('amount'),
            ]);
        }

        return $days;
    }

    /** Penjualan per menu: jumlah terjual dan nilai baris (setelah diskon item, sebelum diskon transaksi). */
    public function byProduct(Carbon $start, Carbon $end, int $limit = 100): Collection
    {
        return DB::table('order_items')
            ->joinSub($this->paidOrders($start, $end)->select('orders.id'), 'po', 'po.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->selectRaw('order_items.product_id, MAX(order_items.product_name) as name, MAX(categories.name) as category,
                SUM(order_items.quantity) as qty, SUM(order_items.refunded_quantity) as refunded_qty,
                SUM(order_items.line_total) as sales, SUM(order_items.cost_total) as cost')
            ->groupBy('order_items.product_id')->orderByDesc('qty')->limit($limit)->get()
            ->map(fn ($r) => [
                'product_id' => $r->product_id, 'name' => $r->name, 'category' => $r->category ?? '—',
                'qty' => (int) $r->qty, 'refunded_qty' => (int) $r->refunded_qty,
                'sales' => (int) $r->sales, 'cost' => $this->rupiah(BigDecimal::of((string) ($r->cost ?? '0'))),
            ]);
    }

    public function byCategory(Carbon $start, Carbon $end): Collection
    {
        return $this->byProduct($start, $end, 10000)->groupBy('category')
            ->map(fn ($rows, $cat) => ['category' => $cat, 'qty' => $rows->sum('qty'), 'sales' => $rows->sum('sales'), 'cost' => $rows->sum('cost')])
            ->sortByDesc('sales')->values();
    }

    /** Uang masuk per metode bayar berdasarkan tanggal pembayaran; refund dikurangkan. */
    public function byPaymentMethod(Carbon $start, Carbon $end): Collection
    {
        return DB::table('payments')->join('payment_methods', 'payment_methods.id', '=', 'payments.payment_method_id')
            ->whereBetween('payments.created_at', [$start, $end])
            ->selectRaw("payment_methods.name as method,
                SUM(CASE WHEN payments.type = 'payment' THEN payments.amount ELSE 0 END) as received,
                SUM(CASE WHEN payments.type = 'refund' THEN payments.amount ELSE 0 END) as refunded,
                SUM(CASE WHEN payments.type = 'payment' THEN 1 ELSE 0 END) as count")
            ->groupBy('payment_methods.name')->orderByDesc('received')->get()
            ->map(fn ($r) => ['method' => $r->method, 'count' => (int) $r->count, 'received' => (int) $r->received,
                'refunded' => (int) $r->refunded, 'net' => (int) $r->received - (int) $r->refunded]);
    }

    public function byCashier(Carbon $start, Carbon $end): Collection
    {
        return $this->paidOrders($start, $end)->join('users', 'users.id', '=', 'orders.user_id')
            ->selectRaw('users.name as cashier, COUNT(*) as orders, SUM(orders.grand_total) as total')
            ->groupBy('users.name')->orderByDesc('total')->get()
            ->map(fn ($r) => ['cashier' => $r->cashier, 'orders' => (int) $r->orders, 'total' => (int) $r->total]);
    }

    public function byOrderType(Carbon $start, Carbon $end): Collection
    {
        return $this->paidOrders($start, $end)->selectRaw('order_type, COUNT(*) as orders, SUM(grand_total) as total')
            ->groupBy('order_type')->get()
            ->map(fn ($r) => ['type' => Order::TYPES[$r->order_type] ?? $r->order_type, 'orders' => (int) $r->orders, 'total' => (int) $r->total]);
    }

    /** Jumlah pesanan lunas per jam (0–23), dihitung di PHP agar sama di SQLite dan MariaDB. */
    public function byHour(Carbon $start, Carbon $end): array
    {
        $hours = array_fill(0, 24, ['orders' => 0, 'total' => 0]);
        foreach ($this->paidOrders($start, $end)->get(['paid_at', 'grand_total']) as $o) {
            $h = (int) $o->paid_at->format('G');
            $hours[$h]['orders']++;
            $hours[$h]['total'] += (int) $o->grand_total;
        }

        return $hours;
    }

    private function rupiah(BigDecimal $value): int
    {
        return $value->toScale(0, RoundingMode::HalfUp)->toInt();
    }
}
