<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\SupplierPayment;
use App\Services\Purchasing\PurchaseService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupplierPaymentController extends Controller
{
    public function __construct(private readonly PurchaseService $purchases) {}

    /** Daftar utang supplier: PO yang barangnya sudah diterima tetapi belum lunas. */
    public function payables(): View
    {
        $purchases = Purchase::with(['supplier', 'items'])
            ->whereIn('status', [Purchase::PARTIAL, Purchase::RECEIVED])
            ->where('payment_status', '!=', 'paid')
            ->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id')
            ->get()->filter(fn (Purchase $p) => $p->amountDue() > 0)->values();

        return view('purchasing.payables', [
            'purchases' => $purchases,
            'total' => $purchases->sum(fn (Purchase $p) => $p->amountDue()),
        ]);
    }

    public function store(Request $request, Purchase $purchase): RedirectResponse
    {
        // Kasir sering mengetik "1.500.000"; titik ribuan dibuang sebelum validasi.
        $request->merge(['amount' => preg_replace('/[^0-9]/', '', (string) $request->input('amount'))]);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::in(array_keys(SupplierPayment::METHODS))],
            'paid_date' => ['required', 'date', 'before_or_equal:today'],
            'reference_no' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], ['amount' => 'nominal', 'paid_date' => 'tanggal bayar']);

        $payment = $this->purchases->recordPayment($purchase, $data, $request->user()->id);

        return back()->with('success', "Pembayaran {$payment->payment_number} sebesar ".Money::format($payment->amount).' dicatat.');
    }
}
