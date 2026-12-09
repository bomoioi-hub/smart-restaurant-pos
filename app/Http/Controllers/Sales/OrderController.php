<?php

namespace App\Http\Controllers\Sales;

use App\Exceptions\PosException;
use App\Http\Controllers\Controller;
use App\Models\Authorization;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Services\Pos\AuthorizationService;
use App\Services\Pos\OrderService;
use App\Services\SettingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Riwayat pesanan, detail, void/refund dari back office, dan cetak struk. */
class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', Rule::in(array_keys(Order::STATUSES))],
            'type' => ['nullable', Rule::in(array_keys(Order::TYPES))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = $filters['from'] ?? now()->toDateString();
        $to = $filters['to'] ?? $from;

        $query = Order::query()->with('cashier', 'table')
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('order_number', 'like', "%{$s}%")->orWhere('customer_name', 'like', "%{$s}%")))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('order_type', $t))
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59']);

        return view('sales.orders.index', [
            'orders' => (clone $query)->latest('id')->paginate(25)->withQueryString(),
            'summary' => [
                'count' => (clone $query)->whereIn('status', [Order::PAID, Order::PARTIALLY_REFUNDED, Order::REFUNDED])->count(),
                'gross' => (int) (clone $query)->whereIn('status', [Order::PAID, Order::PARTIALLY_REFUNDED, Order::REFUNDED])->sum('grand_total'),
                'refunded' => (int) (clone $query)->sum('refunded_total'),
            ],
            'filters' => $filters + ['from' => $from, 'to' => $to],
        ]);
    }

    public function show(Order $order): View
    {
        $order->load('items.modifiers', 'payments.method', 'payments.receiver', 'refunds.items', 'refunds.method', 'refunds.user',
            'refunds.authorization.approver', 'table', 'customer', 'cashier', 'voider', 'voidAuthorization.approver',
            'discountAuthorization.approver', 'parent');

        return view('sales.orders.show', [
            'order' => $order,
            'methods' => PaymentMethod::where('is_active', true)->orderBy('sort_order')->get(),
            'children' => Order::where('parent_order_id', $order->id)->get(['id', 'order_number']),
        ]);
    }

    public function void(Request $request, Order $order, OrderService $orders, AuthorizationService $auths): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'restock' => ['required', 'in:auto,1,0'],
            'approver_username' => ['nullable', 'string', 'max:50'],
            'approver_pin' => ['nullable', 'string', 'digits_between:4,8'],
        ], [], ['reason' => 'alasan', 'approver_pin' => 'PIN']);

        $orders->void($order, $request->user(), $data['reason'], $data['restock'] === 'auto' ? null : (bool) $data['restock'],
            $this->approval($request, $auths, Authorization::VOID, $data));

        return back()->with('success', "Pesanan {$order->order_number} dibatalkan.");
    }

    public function refund(Request $request, Order $order, OrderService $orders, AuthorizationService $auths): RedirectResponse
    {
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
            'restock' => ['required', 'boolean'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'approver_username' => ['nullable', 'string', 'max:50'],
            'approver_pin' => ['nullable', 'string', 'digits_between:4,8'],
        ], [], ['reason' => 'alasan', 'payment_method_id' => 'metode pengembalian', 'approver_pin' => 'PIN']);

        $selection = collect($data['quantities'])->filter(fn ($q) => (int) $q > 0)
            ->map(fn ($q, $id) => ['order_item_id' => (int) $id, 'quantity' => (int) $q])->values()->all();
        if ($selection === []) {
            throw new PosException('Isi jumlah item yang direfund.');
        }

        $refund = $orders->refund($order, $request->user(), $selection, $data['reason'], (bool) $data['restock'],
            (int) $data['payment_method_id'], $this->approval($request, $auths, Authorization::REFUND, $data));

        return back()->with('success', "Refund {$refund->refund_number} sebesar Rp ".number_format($refund->amount, 0, ',', '.').' tercatat.');
    }

    public function receipt(Request $request, Order $order, SettingService $settings): View
    {
        $width = (int) $request->query('w', $settings->get('receipt_paper_width'));

        return view('receipts.thermal', $this->receiptData($order, $settings) + [
            'width' => in_array($width, [58, 80], true) ? $width : 80,
            'autoPrint' => $request->boolean('print'),
        ]);
    }

    public function receiptPdf(Order $order, SettingService $settings): Response
    {
        $width = (int) $settings->get('receipt_paper_width') === 58 ? 58 : 80;
        $points = $width / 25.4 * 72;
        $lines = 40 + $order->items()->count() * 3;

        return Pdf::loadView('receipts.pdf-receipt', $this->receiptData($order, $settings) + ['width' => $width])
            ->setPaper([0, 0, $points, max(400, $lines * 12)])
            ->download("struk-{$order->order_number}.pdf");
    }

    public function invoicePdf(Order $order, SettingService $settings): Response
    {
        return Pdf::loadView('receipts.pdf-invoice', $this->receiptData($order, $settings))
            ->setPaper('a4')
            ->download("invoice-{$order->order_number}.pdf");
    }

    private function receiptData(Order $order, SettingService $settings): array
    {
        $order->load('items.modifiers', 'payments.method', 'table', 'cashier', 'customer');
        $logo = $settings->get('business_logo');
        $logoPath = $logo ? storage_path('app/public/'.$logo) : null;

        return [
            'order' => $order,
            'business' => [
                'name' => $settings->get('business_name'), 'address' => $settings->get('business_address'),
                'phone' => $settings->get('business_phone'), 'tax_id' => $settings->get('business_tax_id'),
                'footer' => $settings->get('receipt_footer'),
                'logo_url' => $logo && $settings->get('receipt_show_logo') ? asset('storage/'.$logo) : null,
                'logo_data' => $logoPath && is_file($logoPath) && $settings->get('receipt_show_logo')
                    ? 'data:'.mime_content_type($logoPath).';base64,'.base64_encode((string) file_get_contents($logoPath)) : null,
            ],
        ];
    }

    /** Persetujuan dari form back office: atasan mengetik username + PIN di form yang sama. */
    private function approval(Request $request, AuthorizationService $auths, string $action, array $data): ?array
    {
        if ($request->user()->hasPermission(Authorization::PERMISSIONS[$action]) || empty($data['approver_username'])) {
            return null;
        }
        [$auth, $token] = $auths->grant($action, $request->user(), $data['approver_username'], (string) ($data['approver_pin'] ?? ''));

        return ['id' => $auth->id, 'token' => $token];
    }
}
