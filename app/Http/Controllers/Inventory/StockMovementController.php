<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StockMovementController extends Controller
{
    /** Ledger pergerakan stok seluruh bahan dengan filter. */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'ingredient_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(array_keys(IngredientMovement::LABELS))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = IngredientMovement::with(['ingredient.baseUnit', 'user'])
            ->when($filters['ingredient_id'] ?? null, fn ($q, $v) => $q->where('ingredient_id', $v))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('occurred_at', '>=', $v.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('occurred_at', '<=', $v.' 23:59:59'));

        return view('inventory.movements.index', [
            'movements' => (clone $query)->latest('occurred_at')->latest('id')->paginate(30)->withQueryString(),
            // Total nilai per jenis untuk periode terfilter (bertanda: + masuk, − keluar).
            'summary' => (clone $query)->reorder()->selectRaw('type, count(*) as n, sum(total_cost) as value')->groupBy('type')->get(),
            'ingredients' => Ingredient::withTrashed()->orderBy('name')->get(['id', 'name']),
            'types' => IngredientMovement::LABELS,
            'filters' => $filters,
        ]);
    }

    /**
     * Daftar barang yang mendekati/lewat tanggal kedaluwarsa berdasarkan tanggal
     * yang dicatat saat penerimaan. Sistem belum melacak batch per pemakaian (FIFO),
     * jadi laporan ini adalah pengingat untuk dicek fisik, bukan saldo per batch.
     */
    public function expiring(Request $request): View
    {
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:365']])['days'] ?? 14);

        $rows = PurchaseReceiptItem::query()
            ->with(['purchaseItem.ingredient.baseUnit', 'receipt.purchase.supplier'])
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', now()->addDays($days)->toDateString())
            ->whereHas('receipt', fn ($q) => $q->where('status', PurchaseReceipt::VALIDATED)->whereDate('received_date', '>=', now()->subDays(365)->toDateString()))
            ->whereHas('purchaseItem.ingredient', fn ($q) => $q->where('current_stock', '>', 0))
            ->orderBy('expiry_date')->limit(200)->get();

        return view('inventory.movements.expiring', ['rows' => $rows, 'days' => $days]);
    }
}
