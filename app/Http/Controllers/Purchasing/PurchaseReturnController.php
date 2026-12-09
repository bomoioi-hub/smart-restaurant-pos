<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Services\Purchasing\PurchaseService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PurchaseReturnController extends Controller
{
    public function __construct(private readonly PurchaseService $purchases) {}

    public function create(Purchase $purchase): View|RedirectResponse
    {
        if (! in_array($purchase->status, [Purchase::PARTIAL, Purchase::RECEIVED], true)) {
            return redirect()->route('purchasing.purchases.show', $purchase)->with('error', 'Belum ada barang diterima yang bisa diretur.');
        }

        return view('purchasing.returns.form', ['purchase' => $purchase->load(['supplier', 'items.ingredient.baseUnit', 'items.unit'])]);
    }

    public function store(Request $request, Purchase $purchase): RedirectResponse
    {
        $data = $request->validate([
            'return_date' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array'],
            'items.*.purchase_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ], [], ['return_date' => 'tanggal retur', 'reason' => 'alasan', 'items.*.quantity' => 'jumlah retur']);

        $return = $this->purchases->createReturn($purchase, $data, array_values($data['items']), $request->user()->id);

        return redirect()->route('purchasing.purchases.show', $purchase)
            ->with('success', "Retur {$return->return_number} senilai ".Money::format($return->amount).' dicatat. Stok sudah dikurangi.');
    }
}
