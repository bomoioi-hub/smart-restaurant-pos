<?php

namespace App\Http\Controllers\Kitchen;

use App\Http\Controllers\Controller;
use App\Models\KitchenOrder;
use App\Services\Pos\KitchenService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Kitchen Display System: layar dapur dengan pembaruan otomatis (polling). */
class KitchenController extends Controller
{
    public function __construct(private readonly KitchenService $kitchen) {}

    public function index(): View
    {
        return view('kitchen.index');
    }

    public function board(): JsonResponse
    {
        $tickets = $this->kitchen->board();

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'tickets' => $tickets->map(fn (KitchenOrder $t) => [
                'id' => $t->id,
                'ticket_number' => $t->ticket_number,
                'order_number' => $t->order?->order_number,
                'sequence' => $t->sequence,
                'status' => $t->status,
                'status_label' => KitchenOrder::STATUSES[$t->status],
                'order_type' => $t->order?->order_type,
                'table' => $t->order?->table?->number,
                'customer_name' => $t->order?->customer_name,
                'received_at' => $t->received_at->toIso8601String(),
                'ready_at' => $t->ready_at?->toIso8601String(),
                'prep_seconds' => $t->prepSeconds(),
                'items' => $t->items->map(fn ($i) => ['name' => $i->name, 'quantity' => $i->quantity, 'modifiers' => $i->modifiers, 'notes' => $i->notes])->values(),
                'print_url' => route('kitchen.tickets.print', $t),
            ])->values(),
        ]);
    }

    public function advance(Request $request, KitchenOrder $ticket): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(array_values(KitchenOrder::NEXT))]]);
        $ticket = $this->kitchen->advance($ticket, $request->user(), $data['status'] ?? null);

        return response()->json(['id' => $ticket->id, 'status' => $ticket->status]);
    }

    public function print(KitchenOrder $ticket, SettingService $settings): View
    {
        $width = (int) $settings->get('receipt_paper_width') === 58 ? 58 : 80;

        return view('kitchen.ticket', ['ticket' => $ticket->load('items', 'order.table', 'order.cashier'), 'width' => $width]);
    }
}
