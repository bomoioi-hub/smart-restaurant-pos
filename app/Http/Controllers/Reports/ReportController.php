<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\IngredientMovement;
use App\Services\AuditLogger;
use App\Services\Reports\ReportService;
use App\Services\Reports\SpreadsheetExporter;
use App\Services\SettingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /** Batas periode agar laporan tetap ringan di komputer kasir. */
    private const MAX_DAYS = 366;

    public function __construct(private readonly ReportService $reports) {}

    public function sales(Request $request): View|Response|StreamedResponse
    {
        [$start, $end, $filters] = $this->period($request);
        $data = [
            'filters' => $filters, 'start' => $start, 'end' => $end,
            'summary' => $this->reports->salesSummary($start, $end),
            'daily' => $this->reports->daily($start, $end),
            'products' => $this->reports->byProduct($start, $end),
            'categories' => $this->reports->byCategory($start, $end),
            'payments' => $this->reports->byPaymentMethod($start, $end),
            'cashiers' => $this->reports->byCashier($start, $end),
            'types' => $this->reports->byOrderType($start, $end),
            'hours' => $this->reports->byHour($start, $end),
        ];

        return match ($request->query('export')) {
            'pdf' => $this->pdf('reports.pdf.sales', $data, 'laporan-penjualan', $start, $end, $request),
            'xlsx' => $this->salesXlsx($data, $request),
            default => view('reports.sales', $data),
        };
    }

    public function profitLoss(Request $request): View|Response|StreamedResponse
    {
        [$start, $end, $filters] = $this->period($request);
        $data = ['filters' => $filters, 'start' => $start, 'end' => $end, 'pl' => $this->reports->profitLoss($start, $end),
            'lossLabels' => IngredientMovement::LABELS];

        return match ($request->query('export')) {
            'pdf' => $this->pdf('reports.pdf.profit-loss', $data, 'laporan-laba-rugi', $start, $end, $request),
            'xlsx' => $this->profitLossXlsx($data, $request),
            default => view('reports.profit-loss', $data),
        };
    }

    /** @return array{0: Carbon, 1: Carbon, 2: array} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'export' => ['nullable', 'in:pdf,xlsx'],
        ], [], ['from' => 'tanggal awal', 'to' => 'tanggal akhir']);
        $from = $data['from'] ?? now()->startOfMonth()->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        [$start, $end] = ReportService::range($from, $to);
        if ($start->diffInDays($end) > self::MAX_DAYS) {
            $start = $end->copy()->subDays(self::MAX_DAYS)->startOfDay();
            $from = $start->toDateString();
            session()->flash('error', 'Periode dibatasi maksimal satu tahun.');
        }

        return [$start, $end, ['from' => $from, 'to' => $to]];
    }

    private function pdf(string $view, array $data, string $name, Carbon $start, Carbon $end, Request $request): Response
    {
        $this->logExport($name.'.pdf', $start, $end, $request);
        $settings = app(SettingService::class);

        return Pdf::loadView($view, $data + ['business' => [
            'name' => $settings->get('business_name'), 'address' => $settings->get('business_address'),
        ], 'printedAt' => now(), 'printedBy' => $request->user()->name])
            ->setPaper('a4')->download($this->filename($name, $start, $end, 'pdf'));
    }

    private function salesXlsx(array $d, Request $request): StreamedResponse
    {
        $this->logExport('laporan-penjualan.xlsx', $d['start'], $d['end'], $request);
        $s = $d['summary'];
        $title = 'Laporan Penjualan '.$d['start']->translatedFormat('d M Y').' – '.$d['end']->translatedFormat('d M Y');

        return (new SpreadsheetExporter($title))
            ->sheet('Ringkasan', ['Komponen', 'Nilai'], [
                ['Jumlah pesanan lunas', $s['orders']], ['Item terjual', $s['items']],
                ['Penjualan kotor', $s['gross_sales']], ['Diskon item', -$s['item_discount']], ['Diskon transaksi', -$s['order_discount']],
                ['Penjualan bersih', $s['net_sales']], ['Service charge', $s['service_charge']], ['Pajak (PBJT)', $s['tax']],
                ['Pembulatan', $s['rounding']], ['Total tagihan', $s['grand_total']], ['Refund', -$s['refund_total']],
                ['Pendapatan bersih (tanpa pajak, setelah refund)', $s['revenue']], ['Rata-rata per pesanan', $s['average_ticket']],
            ], [1], [$title])
            ->sheet('Harian', ['Tanggal', 'Pesanan', 'Total tagihan', 'Pajak', 'Refund'],
                $d['daily']->map(fn ($r) => [$r['date'], $r['orders'], $r['grand_total'], $r['tax'], $r['refunds']]), [2, 3, 4])
            ->sheet('Per menu', ['Menu', 'Kategori', 'Terjual', 'Direfund', 'Penjualan', 'HPP'],
                $d['products']->map(fn ($r) => [$r['name'], $r['category'], $r['qty'], $r['refunded_qty'], $r['sales'], $r['cost']]), [4, 5])
            ->sheet('Per kategori', ['Kategori', 'Terjual', 'Penjualan', 'HPP'],
                $d['categories']->map(fn ($r) => [$r['category'], $r['qty'], $r['sales'], $r['cost']]), [2, 3])
            ->sheet('Metode bayar', ['Metode', 'Transaksi', 'Diterima', 'Refund', 'Bersih'],
                $d['payments']->map(fn ($r) => [$r['method'], $r['count'], $r['received'], $r['refunded'], $r['net']]), [2, 3, 4])
            ->sheet('Per kasir', ['Kasir', 'Pesanan', 'Total'], $d['cashiers']->map(fn ($r) => array_values($r)), [2])
            ->download($this->filename('laporan-penjualan', $d['start'], $d['end'], 'xlsx'));
    }

    private function profitLossXlsx(array $d, Request $request): StreamedResponse
    {
        $this->logExport('laporan-laba-rugi.xlsx', $d['start'], $d['end'], $request);
        $pl = $d['pl'];
        $s = $pl['sales'];
        $rows = [
            ['Penjualan bersih (setelah diskon)', $s['net_sales']],
            ['Service charge', $s['service_charge']],
            ['Pembulatan', $s['rounding']],
            ['Refund (tanpa porsi pajak)', -$s['refund_excl_tax']],
            ['PENDAPATAN BERSIH', $s['revenue']],
            ['HPP bahan terjual', -$pl['cogs']['sold']],
            ['Bahan kembali ke stok karena refund', $pl['cogs']['returned']],
            ['LABA KOTOR', $pl['gross_profit']],
        ];
        foreach ($pl['inventory_loss']['by_type'] as $type => $value) {
            $rows[] = ['Selisih persediaan: '.($d['lossLabels'][$type] ?? $type), -$value];
        }
        foreach ($pl['expenses']['by_category'] as $cat => $value) {
            $rows[] = ['Pengeluaran: '.$cat, -$value];
        }
        $rows[] = ['LABA BERSIH', $pl['net_profit']];
        $rows[] = ['Catatan: pajak dipungut (bukan pendapatan)', $s['tax'] - $s['refund_tax']];
        $title = 'Laba Rugi '.$d['start']->translatedFormat('d M Y').' – '.$d['end']->translatedFormat('d M Y');

        return (new SpreadsheetExporter($title))
            ->sheet('Laba Rugi', ['Pos', 'Nilai (Rp)'], $rows, [1], [$title])
            ->download($this->filename('laporan-laba-rugi', $d['start'], $d['end'], 'xlsx'));
    }

    private function filename(string $name, Carbon $start, Carbon $end, string $ext): string
    {
        return "{$name}_{$start->format('Ymd')}-{$end->format('Ymd')}.{$ext}";
    }

    private function logExport(string $what, Carbon $start, Carbon $end, Request $request): void
    {
        app(AuditLogger::class)->log('report.exported', null, [], [
            'file' => $what, 'from' => $start->toDateString(), 'to' => $end->toDateString(),
        ], null, $request->user()->id);
    }
}
