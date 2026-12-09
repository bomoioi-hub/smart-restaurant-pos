<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\KitchenOrder;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Services\Pos\AuthorizationService;
use App\Services\Pos\KitchenService;
use App\Services\Pos\OrderService;
use App\Services\Pos\ShiftService;
use App\Services\SettingService;
use App\Support\OrderPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Halaman kasir dan endpoint JSON-nya. Semua aturan bisnis ada di OrderService. */
class PosController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(Request $request, ShiftService $shifts, SettingService $settings): View|RedirectResponse
    {
        $shift = $shifts->current($request->user());
        if (! $shift) {
            return redirect()->route('shifts.create')->with('warning', 'Buka shift terlebih dahulu sebelum memakai kasir.');
        }

        $now = now();
        $products = Product::query()->with(['variants' => fn ($q) => $q->where('is_active', true), 'modifiers' => fn ($q) => $q->where('is_active', true), 'schedules'])
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->get()
            ->filter(fn (Product $p) => $p->isAvailableAt($now))
            ->map(fn (Product $p) => [
                'id' => $p->id, 'category_id' => $p->category_id, 'name' => $p->name, 'sku' => $p->sku, 'barcode' => $p->barcode,
                'price' => $p->price, 'photo' => $p->photoUrl(),
                'variants' => $p->variants->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'price' => $p->price + $v->price_adjustment, 'is_default' => $v->is_default])->values(),
                'modifiers' => $p->modifiers->map(fn ($m) => ['id' => $m->id, 'type' => $m->type, 'name' => $m->name, 'price' => $m->price])->values(),
            ])->values();

        return view('pos.index', [
            'shift' => $shift,
            'boot' => [
                'categories' => Category::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
                'products' => $products,
                'tables' => DiningTable::where('is_active', true)->orderBy('number')->get(['id', 'number', 'area', 'capacity', 'status']),
                'paymentMethods' => PaymentMethod::where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'name', 'is_cash', 'requires_reference']),
                'settings' => [
                    'tax_rate' => $settings->get('tax_enabled') ? $settings->get('tax_rate') : '0',
                    'service_charge_rate' => $settings->get('service_charge_enabled') ? $settings->get('service_charge_rate') : '0',
                    'service_charge_taxable' => (bool) $settings->get('service_charge_taxable'),
                    'rounding' => (int) $settings->get('cash_rounding'),
                    'auto_print' => (bool) $settings->get('receipt_auto_print'),
                ],
                'can' => [
                    'discount' => $request->user()->hasPermission('orders.discount'),
                    'approve_discount' => $request->user()->hasPermission('discounts.approve'),
                    'void' => $request->user()->hasPermission('orders.void'),
                ],
                'urls' => [
                    'orders' => route('pos.orders.store'), 'open' => route('pos.orders.open'),
                    'authorize' => route('pos.authorizations.store'), 'customers' => route('pos.customers.index'),
                    'order' => url('/pos/orders'),
                ],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->orderRules() + [
            'order_id' => ['nullable', 'integer'],
            'action' => ['required', Rule::in(['hold', 'submit'])],
            'order_type' => ['required', Rule::in(array_keys(Order::TYPES))],
            'dining_table_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'discount' => ['nullable', 'array'],
            'discount.type' => ['nullable', Rule::in(['percent', 'amount'])],
            'discount.value' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'payments' => ['nullable', 'array'],
        ] + $this->paymentRules('payments'));
        $this->assertDiscountPermission($request, $data);

        $order = $this->orders->save($request->user(), $data);

        return response()->json(['order' => OrderPresenter::toArray($order)], 201);
    }

    public function open(KitchenService $kitchen): JsonResponse
    {
        $orders = Order::query()->whereIn('status', [Order::HELD, Order::OPEN])
            ->with('table', 'cashier', 'kitchenOrders')->latest('id')->limit(100)->get()
            ->map(fn (Order $o) => [
                'id' => $o->id, 'order_number' => $o->order_number, 'status' => $o->status, 'status_label' => $o->statusLabel(),
                'order_type' => Order::TYPES[$o->order_type], 'table' => $o->table?->number, 'customer_name' => $o->customer_name,
                'grand_total' => $o->grand_total, 'balance_due' => $o->balanceDue(), 'cashier' => $o->cashier?->name,
                'time' => $o->created_at->format('H:i'),
                'kitchen_status' => $ks = $kitchen->orderStatus($o->kitchenOrders),
                'kitchen_label' => $ks ? KitchenOrder::STATUSES[$ks] : null,
            ]);

        return response()->json(['orders' => $orders]);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json(['order' => OrderPresenter::toArray($order)]);
    }

    public function addItems(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate($this->orderRules());
        $this->assertDiscountPermission($request, $data);

        return response()->json(['order' => OrderPresenter::toArray(
            $this->orders->appendItems($order, $request->user(), $data['items'], $data['authorization'] ?? null)
        )]);
    }

    public function pay(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate(['payments' => ['required', 'array', 'min:1', 'max:5']] + $this->paymentRules('payments'));

        return response()->json(['order' => OrderPresenter::toArray($this->orders->pay($order, $request->user(), $data['payments']))]);
    }

    public function split(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json(['order' => OrderPresenter::toArray($this->orders->split($order, $request->user(), $data['items']))], 201);
    }

    public function void(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'restock' => ['nullable', 'boolean'],
            'authorization.id' => ['nullable', 'integer'],
            'authorization.token' => ['nullable', 'string', 'max:100'],
        ]);

        return response()->json(['order' => OrderPresenter::toArray(
            $this->orders->void($order, $request->user(), $data['reason'], isset($data['restock']) ? (bool) $data['restock'] : null, $data['authorization'] ?? null)
        )]);
    }

    public function authorizeAction(Request $request, AuthorizationService $service): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['discount', 'void', 'refund'])],
            'username' => ['required', 'string', 'max:50'],
            'pin' => ['required', 'string', 'digits_between:4,8'],
        ], [], ['pin' => 'PIN']);

        [$auth, $token] = $service->grant($data['action'], $request->user(), $data['username'], $data['pin']);

        return response()->json(['id' => $auth->id, 'token' => $token, 'approver' => $auth->approver->name, 'expires_at' => $auth->expires_at->toIso8601String()]);
    }

    public function customers(Request $request): JsonResponse
    {
        $q = (string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '');

        return response()->json(['customers' => Customer::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")))
            ->orderBy('name')->limit(20)->get(['id', 'name', 'phone'])]);
    }

    public function storeCustomer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s-]+$/', Rule::unique('customers', 'phone')->whereNull('deleted_at')],
        ], [], ['name' => 'nama pelanggan', 'phone' => 'telepon']);

        return response()->json(['customer' => Customer::create($data)->only(['id', 'name', 'phone'])], 201);
    }

    private function orderRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_variant_id' => ['nullable', 'integer'],
            'items.*.modifier_ids' => ['nullable', 'array', 'max:20'],
            'items.*.modifier_ids.*' => ['integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            'items.*.discount' => ['nullable', 'array'],
            'items.*.discount.type' => ['nullable', Rule::in(['percent', 'amount'])],
            'items.*.discount.value' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'authorization' => ['nullable', 'array'],
            'authorization.id' => ['nullable', 'integer'],
            'authorization.token' => ['nullable', 'string', 'max:100'],
        ];
    }

    private function paymentRules(string $key): array
    {
        return [
            "{$key}.*.payment_method_id" => ['required', 'integer'],
            "{$key}.*.amount" => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            "{$key}.*.tendered" => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            "{$key}.*.reference_no" => ['nullable', 'string', 'max:100'],
        ];
    }

    private function assertDiscountPermission(Request $request, array $data): void
    {
        $hasDiscount = ! empty($data['discount']['type'])
            || collect($data['items'] ?? [])->contains(fn ($i) => ! empty($i['discount']['type']));
        abort_if($hasDiscount && ! $request->user()->hasPermission('orders.discount') && ! $request->user()->hasPermission('discounts.approve'),
            403, 'Anda tidak berwenang mengajukan diskon.');
    }
}
