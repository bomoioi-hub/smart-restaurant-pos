<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\IngredientCategory;
use App\Models\StockOpname;
use App\Services\Inventory\StockOpnameService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockOpnameController extends Controller
{
    public function __construct(private readonly StockOpnameService $opnames) {}

    public function index(): View
    {
        return view('inventory.opnames.index', [
            'opnames' => StockOpname::with(['creator', 'finalizer'])->withCount('items')->latest('id')->paginate(20),
            'categories' => IngredientCategory::orderBy('name')->get(['id', 'name']),
            'hasDraft' => StockOpname::where('status', StockOpname::DRAFT)->exists(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'count_date' => ['required', 'date', 'before_or_equal:today'],
            'category_id' => ['nullable', 'integer', 'exists:ingredient_categories,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $ids = isset($data['category_id'])
            ? Ingredient::where('ingredient_category_id', $data['category_id'])->pluck('id')->all()
            : null;
        if ($ids === []) {
            return back()->with('error', 'Kategori itu belum punya bahan.');
        }
        $opname = $this->opnames->create($data['count_date'], $data['notes'] ?? null, $ids, $request->user()->id);

        return redirect()->route('inventory.opnames.show', $opname)->with('success', "Lembar hitung {$opname->number} dibuat. Isi hasil hitung fisik lalu finalkan.");
    }

    public function show(StockOpname $opname): View
    {
        return view('inventory.opnames.show', [
            'opname' => $opname->load(['items.ingredient.baseUnit', 'items.ingredient.category', 'creator', 'finalizer']),
        ]);
    }

    public function update(Request $request, StockOpname $opname): RedirectResponse
    {
        $data = $request->validate([
            'counts' => ['required', 'array'],
            'counts.*.counted_qty' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'counts.*.notes' => ['nullable', 'string', 'max:255'],
            'finalize' => ['nullable', 'boolean'],
        ], [], ['counts.*.counted_qty' => 'hasil hitung']);

        $this->opnames->saveCounts($opname, $data['counts']);
        if ($request->boolean('finalize')) {
            $this->opnames->finalize($opname, $request->user()->id);

            return redirect()->route('inventory.opnames.show', $opname)->with('success', "Stock opname {$opname->number} difinalkan. Selisih sudah dicatat ke stok.");
        }

        return back()->with('success', 'Hasil hitung disimpan (belum difinalkan).');
    }

    public function cancel(Request $request, StockOpname $opname): RedirectResponse
    {
        $this->opnames->cancel($opname, $request->user()->id);

        return redirect()->route('inventory.opnames.index')->with('success', "Stock opname {$opname->number} dibatalkan.");
    }

    public function print(StockOpname $opname): View
    {
        return view('inventory.opnames.print', ['opname' => $opname->load(['items.ingredient.baseUnit', 'items.ingredient.category'])]);
    }
}
