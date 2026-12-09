<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\PurchaseReceipt;
use App\Services\Purchasing\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PurchaseReceiptController extends Controller
{
    public function __construct(private readonly PurchaseService $purchases) {}

    public function create(Purchase $purchase): View|RedirectResponse
    {
        if (! in_array($purchase->status, [Purchase::ORDERED, Purchase::PARTIAL], true)) {
            return redirect()->route('purchasing.purchases.show', $purchase)->with('error', 'PO ini tidak sedang menunggu barang.');
        }

        return view('purchasing.receipts.form', ['purchase' => $purchase->load(['supplier', 'items.ingredient', 'items.unit'])]);
    }

    public function store(Request $request, Purchase $purchase): RedirectResponse
    {
        $data = $request->validate([
            'received_date' => ['required', 'date', 'before_or_equal:today'],
            'delivery_note' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array'],
            'items.*.purchase_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'validate_now' => ['nullable', 'boolean'],
        ], [], ['received_date' => 'tanggal terima', 'items.*.quantity' => 'jumlah diterima', 'items.*.expiry_date' => 'tanggal kedaluwarsa']);

        $receipt = $this->purchases->createReceipt($purchase, $data, array_values($data['items']), $request->user()->id);

        if ($request->boolean('validate_now') && $request->user()->can('purchases.receive')) {
            $this->purchases->validateReceipt($receipt, $request->user()->id);

            return redirect()->route('purchasing.purchases.show', $purchase)->with('success', "Penerimaan {$receipt->receipt_number} divalidasi. Stok sudah bertambah.");
        }

        return redirect()->route('purchasing.purchases.show', $purchase)
            ->with('success', "Penerimaan {$receipt->receipt_number} dicatat sebagai draft. Stok bertambah setelah divalidasi.");
    }

    public function validateReceipt(Request $request, PurchaseReceipt $receipt): RedirectResponse
    {
        $this->purchases->validateReceipt($receipt, $request->user()->id);

        return back()->with('success', "Penerimaan {$receipt->receipt_number} divalidasi. Stok sudah bertambah.");
    }

    public function cancel(Request $request, PurchaseReceipt $receipt): RedirectResponse
    {
        $this->purchases->cancelReceipt($receipt, $request->user()->id);

        return back()->with('success', "Penerimaan {$receipt->receipt_number} dibatalkan.");
    }
}
