<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\DiningTable;
use App\Models\Order;
use App\Services\Pos\OrderService;
use App\Services\Pos\TableService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Papan meja: status, pindah meja, gabung meja, dan riwayat pemakaian. */
class TableBoardController extends Controller
{
    public function __construct(private readonly TableService $tables) {}

    public function board(): View
    {
        $tables = DiningTable::query()->where('is_active', true)->orderBy('area')->orderBy('number')
            ->with(['activeSessions.order' => fn ($q) => $q->with('kitchenOrders')])->get();

        return view('sales.tables.board', [
            'tables' => $tables,
            'statuses' => DiningTable::STATUSES,
            'openOrders' => Order::query()->where('order_type', 'dine_in')->whereIn('status', [Order::OPEN, Order::HELD])
                ->with('table')->orderBy('order_number')->get(),
        ]);
    }

    public function status(Request $request, DiningTable $table): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(TableService::MANUAL)]]);
        $this->tables->setStatus($table, $data['status'], $request->user());

        return back()->with('success', "Meja {$table->number}: ".DiningTable::STATUSES[$data['status']].'.');
    }

    public function move(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['dining_table_id' => ['required', 'integer']], [], ['dining_table_id' => 'meja tujuan']);
        $this->tables->move($order, (int) $data['dining_table_id'], $request->user());

        return back()->with('success', "Pesanan {$order->order_number} dipindah.");
    }

    public function merge(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $data = $request->validate(['target_order_id' => ['required', 'integer', 'exists:orders,id']], [], ['target_order_id' => 'pesanan tujuan']);
        $target = $this->tables->merge($order, Order::findOrFail($data['target_order_id']), $request->user(), $orders);

        return back()->with('success', "Pesanan {$order->order_number} digabung ke {$target->order_number}.");
    }

    public function history(DiningTable $table): View
    {
        return view('sales.tables.history', [
            'table' => $table,
            'sessions' => $table->sessions()->with('order:id,order_number,status,grand_total')->latest('started_at')->paginate(30),
        ]);
    }
}
