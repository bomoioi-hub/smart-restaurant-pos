<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Inventory\UnitConverter;
use App\Services\Purchasing\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function __construct(private readonly PurchaseService $purchases) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(Purchase::STATUSES))],
            'payment_status' => ['nullable', Rule::in(array_keys(Purchase::PAYMENT_STATUSES))],
            'supplier_id' => ['nullable', 'integer'],
        ]);

        return view('purchasing.purchases.index', [
            'purchases' => Purchase::with('supplier')
                ->when($filters['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('po_number', 'like', "%{$v}%")->orWhere('invoice_number', 'like', "%{$v}%")))
                ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
                ->when($filters['payment_status'] ?? null, fn ($q, $v) => $q->where('payment_status', $v)->where('status', '!=', Purchase::CANCELLED))
                ->when($filters['supplier_id'] ?? null, fn ($q, $v) => $q->where('supplier_id', $v))
                ->latest('order_date')->latest('id')->paginate(20)->withQueryString(),
            'suppliers' => Supplier::withTrashed()->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function create(UnitConverter $converter): View
    {
        return view('purchasing.purchases.form', $this->formData(new Purchase(['order_date' => now()]), $converter));
    }

    public function store(Request $request): RedirectResponse
    {
        [$header, $lines] = $this->validated($request);
        $purchase = $this->purchases->saveDraft(null, $header, $lines, $request->user()->id);

        return redirect()->route('purchasing.purchases.show', $purchase)->with('success', "PO {$purchase->po_number} disimpan sebagai draft.");
    }

    public function show(Purchase $purchase): View
    {
        $purchase->load(['supplier', 'creator', 'items.ingredient.baseUnit', 'items.unit',
            'receipts.items.purchaseItem.ingredient', 'receipts.receiver', 'receipts.validator',
            'payments.payer', 'returns.items.purchaseItem.ingredient', 'returns.creator']);

        return view('purchasing.purchases.show', ['purchase' => $purchase, 'methods' => SupplierPayment::METHODS]);
    }

    public function edit(Purchase $purchase, UnitConverter $converter): View|RedirectResponse
    {
        if ($purchase->status !== Purchase::DRAFT) {
            return redirect()->route('purchasing.purchases.show', $purchase)->with('error', 'PO yang sudah dipesan tidak dapat diubah.');
        }

        return view('purchasing.purchases.form', $this->formData($purchase->load('items'), $converter));
    }

    public function update(Request $request, Purchase $purchase): RedirectResponse
    {
        [$header, $lines] = $this->validated($request);
        $this->purchases->saveDraft($purchase, $header, $lines, $request->user()->id);

        return redirect()->route('purchasing.purchases.show', $purchase)->with('success', "PO {$purchase->po_number} diperbarui.");
    }

    public function order(Request $request, Purchase $purchase): RedirectResponse
    {
        $this->purchases->markOrdered($purchase, $request->user()->id);

        return back()->with('success', "PO {$purchase->po_number} ditandai sudah dipesan ke supplier.");
    }

    public function cancel(Request $request, Purchase $purchase): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->purchases->cancel($purchase, $data['reason'], $request->user()->id);

        return back()->with('success', "PO {$purchase->po_number} dibatalkan.");
    }

    public function invoice(Request $request, Purchase $purchase): RedirectResponse
    {
        $data = $request->validate([
            'invoice_number' => ['nullable', 'string', 'max:60'],
            'invoice_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
        ]);
        $this->purchases->updateInvoice($purchase, $data, $request->user()->id);

        return back()->with('success', 'Data faktur supplier disimpan.');
    }

    public function print(Purchase $purchase): View
    {
        return view('purchasing.purchases.print', ['purchase' => $purchase->load(['supplier', 'items.ingredient', 'items.unit', 'creator'])]);
    }

    /** @return array{0: array, 1: array} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.ingredient_id' => ['required', 'integer', Rule::exists('ingredients', 'id')->whereNull('deleted_at')],
            'items.*.unit_id' => ['required', 'integer', 'exists:ingredient_units,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'items.*.unit_price' => ['required', 'integer', 'min:0', 'max:999999999999'],
        ], [], [
            'items' => 'daftar bahan', 'items.*.ingredient_id' => 'bahan', 'items.*.unit_id' => 'satuan',
            'items.*.quantity' => 'jumlah', 'items.*.unit_price' => 'harga',
        ]);

        return [collect($data)->except('items')->all(), array_values($data['items'])];
    }

    private function formData(Purchase $purchase, UnitConverter $converter): array
    {
        $ingredients = Ingredient::with(['baseUnit', 'conversions.unit'])->where('is_active', true)->orderBy('name')->get();

        return [
            'purchase' => $purchase,
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'ingredients' => $ingredients,
            // Satuan yang sah per bahan: dipakai JavaScript form untuk mengisi pilihan satuan.
            'unitOptions' => $ingredients->mapWithKeys(fn (Ingredient $i) => [$i->id => $converter->usableUnits($i)
                ->map(fn ($u) => ['id' => $u->id, 'code' => $u->code])->values()]),
        ];
    }
}
