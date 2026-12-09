<?php

namespace App\Http\Controllers;

use App\Models\CashierShift;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\Purchase;
use App\Services\Reports\ReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard pemilik/manager. Semua angka dihitung langsung dari transaksi
 * (tidak ada angka contoh); angka laba hanya tampil untuk pemegang reports.financial.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, ReportService $reports): View
    {
        [$todayStart, $todayEnd] = ReportService::range(now()->toDateString(), now()->toDateString());
        $yesterday = now()->subDay();
        [$yStart, $yEnd] = ReportService::range($yesterday->toDateString(), $yesterday->toDateString());
        [$weekStart] = ReportService::range(now()->subDays(6)->toDateString(), now()->toDateString());
        [$chartStart] = ReportService::range(now()->subDays(29)->toDateString(), now()->toDateString());
        [$monthStart] = ReportService::range(now()->startOfMonth()->toDateString(), now()->toDateString());

        $lowStock = Ingredient::with('baseUnit')->where('is_active', true)->where('min_stock', '>', 0)
            ->whereColumn('current_stock', '<=', 'min_stock')->orderBy('name')->limit(10)->get();

        $payables = Purchase::with(['supplier', 'items'])->whereIn('status', [Purchase::PARTIAL, Purchase::RECEIVED])
            ->where('payment_status', '!=', 'paid')->whereNotNull('due_date')
            ->whereDate('due_date', '<=', now()->addDays(7)->toDateString())->orderBy('due_date')->limit(8)->get()
            ->filter(fn (Purchase $p) => $p->amountDue() > 0)->values();

        return view('dashboard', [
            'today' => $reports->salesSummary($todayStart, $todayEnd),
            'yesterday' => $reports->salesSummary($yStart, $yEnd),
            'daily' => $reports->daily($chartStart, $todayEnd),
            'topProducts' => $reports->byProduct($weekStart, $todayEnd, 5),
            'payments' => $reports->byPaymentMethod($todayStart, $todayEnd),
            'month' => $request->user()->can('reports.financial') ? $reports->profitLoss($monthStart, $todayEnd) : null,
            'lowStock' => $lowStock,
            'payables' => $payables,
            'openShifts' => CashierShift::where('status', 'open')->with('user')->get(),
            'activeOrders' => Order::whereIn('status', [Order::OPEN, Order::HELD])->count(),
        ]);
    }
}
