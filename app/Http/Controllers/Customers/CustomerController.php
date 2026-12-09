<?php

namespace App\Http\Controllers\Customers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Data pelanggan. Data ini bersifat pribadi: hanya untuk operasional toko dan
 * tidak pernah dikirim ke layanan cloud.
 */
class CustomerController extends Controller
{
    public const PAID_STATUSES = Order::REVENUE_STATUSES;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['name', 'spend', 'visits', 'recent'])],
        ]);
        $sort = $filters['sort'] ?? 'recent';

        $customers = Customer::query()
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%")))
            ->withCount(['orders as visits' => fn ($q) => $q->whereIn('status', self::PAID_STATUSES)])
            ->withSum(['orders as gross_spend' => fn ($q) => $q->whereIn('status', self::PAID_STATUSES)], 'grand_total')
            ->withSum(['orders as refunded' => fn ($q) => $q->whereIn('status', self::PAID_STATUSES)], 'refunded_total')
            ->withMax(['orders as last_visit' => fn ($q) => $q->whereIn('status', self::PAID_STATUSES)], 'paid_at');

        match ($sort) {
            'name' => $customers->orderBy('name'),
            'spend' => $customers->orderByRaw('(COALESCE(gross_spend,0) - COALESCE(refunded,0)) DESC'),
            'visits' => $customers->orderByDesc('visits'),
            default => $customers->orderByDesc('last_visit')->orderByDesc('id'),
        };

        return view('customers.index', ['customers' => $customers->paginate(25)->withQueryString(), 'filters' => $filters + ['sort' => $sort]]);
    }

    public function create(): View
    {
        return view('customers.form', ['customer' => new Customer]);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = Customer::create($this->validated($request));

        return redirect()->route('customers.show', $customer)->with('success', "Pelanggan {$customer->name} ditambahkan.");
    }

    public function show(Customer $customer): View
    {
        $paid = $customer->orders()->whereIn('status', self::PAID_STATUSES);

        $favorites = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.customer_id', $customer->id)->whereIn('orders.status', self::PAID_STATUSES)
            ->selectRaw('order_items.product_name, SUM(order_items.quantity - order_items.refunded_quantity) as qty')
            ->groupBy('order_items.product_name')->orderByDesc('qty')->limit(5)->get();

        return view('customers.show', [
            'customer' => $customer,
            'stats' => [
                'visits' => (clone $paid)->count(),
                'spend' => (int) (clone $paid)->sum('grand_total') - (int) (clone $paid)->sum('refunded_total'),
                'first' => (clone $paid)->min('paid_at'),
                'last' => (clone $paid)->max('paid_at'),
            ],
            'favorites' => $favorites,
            'orders' => $customer->orders()->latest('id')->paginate(15),
        ]);
    }

    public function edit(Customer $customer): View
    {
        return view('customers.form', ['customer' => $customer]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $customer->update($this->validated($request, $customer));

        return redirect()->route('customers.show', $customer)->with('success', 'Data pelanggan diperbarui.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        // Riwayat pesanan tetap utuh; pelanggan hanya disembunyikan (soft delete).
        $customer->delete();

        return redirect()->route('customers.index')->with('success', "Pelanggan {$customer->name} dihapus dari daftar. Riwayat pesanannya tetap tersimpan.");
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // Unik termasuk data yang sudah dihapus, karena indeks database juga unik.
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s-]+$/', Rule::unique('customers', 'phone')->ignore($customer?->id)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['phone.unique' => 'Nomor telepon ini sudah dipakai pelanggan lain (termasuk yang sudah dihapus).'], ['name' => 'nama', 'phone' => 'telepon', 'notes' => 'catatan']);
    }
}
