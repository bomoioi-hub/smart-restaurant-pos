<?php

namespace App\Http\Controllers\Inventory;

use App\Exceptions\UnitConversionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\IngredientRequest;
use App\Models\Ingredient;
use App\Models\IngredientCategory;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Models\Recipe;
use App\Models\RecipeItem;
use App\Models\Supplier;
use App\Services\Inventory\StockService;
use App\Services\Inventory\UnitConverter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class IngredientController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:low,inactive'],
        ]);

        $ingredients = Ingredient::query()
            ->with('category', 'baseUnit', 'defaultSupplier')
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%")))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('ingredient_category_id', $c))
            ->when(($filters['status'] ?? null) === 'low', fn ($q) => $q->where('min_stock', '>', 0)->whereColumn('current_stock', '<=', 'min_stock'))
            ->when(($filters['status'] ?? null) === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('inventory.ingredients.index', [
            'ingredients' => $ingredients,
            'categories' => IngredientCategory::orderBy('name')->get(),
            'filters' => $filters,
            'lowCount' => Ingredient::where('is_active', true)->where('min_stock', '>', 0)->whereColumn('current_stock', '<=', 'min_stock')->count(),
        ]);
    }

    public function create(): View
    {
        return view('inventory.ingredients.form', $this->formData(new Ingredient(['is_active' => true, 'min_stock' => '0'])));
    }

    /**
     * Membuat bahan dan (opsional) mencatat stok awal sebagai movement "opening".
     * Harga diinput per satuan yang dipilih, lalu dikonversi ke harga per satuan dasar.
     */
    public function store(IngredientRequest $request, StockService $stock, UnitConverter $converter): RedirectResponse
    {
        $data = $request->validated();

        $ingredient = DB::transaction(function () use ($data, $request, $stock, $converter) {
            $ingredient = Ingredient::create(collect($data)->except(['opening_quantity', 'opening_unit_id', 'opening_price'])->all());

            if (! empty($data['opening_quantity'])) {
                $ingredient->load('baseUnit', 'conversions');
                $unit = IngredientUnit::findOrFail($data['opening_unit_id']);
                try {
                    $factor = $converter->factor($ingredient, $unit);
                } catch (UnitConversionException $e) {
                    throw ValidationException::withMessages(['opening_unit_id' => $e->getMessage()]);
                }
                $baseQty = BigDecimal::of((string) $data['opening_quantity'])->multipliedBy($factor)->toScale(4, RoundingMode::HalfUp);
                $unitCost = BigDecimal::of((string) $data['opening_price'])->dividedBy($factor, 4, RoundingMode::HalfUp);
                $stock->record($ingredient, IngredientMovement::OPENING, $baseQty, $unitCost,
                    "Stok awal {$data['opening_quantity']} {$unit->code} @ Rp {$data['opening_price']}/{$unit->code}",
                    $ingredient, $request->user()->id);
            }

            return $ingredient;
        });

        return redirect()->route('inventory.ingredients.show', $ingredient)->with('success', "Bahan {$ingredient->name} ditambahkan.");
    }

    public function show(Ingredient $ingredient, UnitConverter $converter): View
    {
        $ingredient->load('category', 'baseUnit', 'defaultSupplier', 'conversions.unit');

        return view('inventory.ingredients.show', [
            'ingredient' => $ingredient,
            'movements' => $ingredient->movements()->with('user')->latest('occurred_at')->latest('id')->paginate(20),
            'usedIn' => Recipe::query()->where('is_active', true)
                ->whereHas('items', fn ($q) => $q->where('ingredient_id', $ingredient->id))
                ->with('recipeable')->get(),
            'units' => IngredientUnit::query()->where('id', '!=', $ingredient->base_unit_id)
                ->whereNotIn('id', $ingredient->conversions->pluck('unit_id'))->orderBy('dimension')->orderBy('name')->get(),
            'usableUnits' => $converter->usableUnits($ingredient),
        ]);
    }

    public function edit(Ingredient $ingredient): View
    {
        return view('inventory.ingredients.form', $this->formData($ingredient));
    }

    public function update(IngredientRequest $request, Ingredient $ingredient): RedirectResponse
    {
        $ingredient->update($request->validated());

        return redirect()->route('inventory.ingredients.show', $ingredient)->with('success', "Bahan {$ingredient->name} diperbarui.");
    }

    public function destroy(Ingredient $ingredient): RedirectResponse
    {
        $usedInActiveRecipe = Recipe::where('is_active', true)
            ->whereHas('items', fn ($q) => $q->where('ingredient_id', $ingredient->id))->exists();
        if ($usedInActiveRecipe) {
            return back()->with('error', "Bahan {$ingredient->name} masih dipakai resep aktif. Ubah resepnya terlebih dahulu.");
        }
        if (! BigDecimal::of((string) $ingredient->current_stock)->isZero()) {
            return back()->with('error', "Bahan {$ingredient->name} masih memiliki stok. Nolkan stok melalui penyesuaian sebelum menghapus.");
        }

        $ingredient->update(['is_active' => false]);
        $ingredient->delete();

        return redirect()->route('inventory.ingredients.index')->with('success', "Bahan {$ingredient->name} dihapus. Riwayat stoknya tetap tersimpan.");
    }

    public function storeConversion(Request $request, Ingredient $ingredient): RedirectResponse
    {
        $data = $request->validateWithBag('conversion', [
            'unit_id' => ['required', 'integer', 'exists:ingredient_units,id', 'not_in:'.$ingredient->base_unit_id,
                Rule::unique('ingredient_unit_conversions', 'unit_id')->where('ingredient_id', $ingredient->id)],
            'factor_to_base' => ['required', 'numeric', 'gt:0', 'max:999999999', 'decimal:0,6'],
        ], ['unit_id.unique' => 'Konversi untuk satuan ini sudah ada.', 'unit_id.not_in' => 'Satuan dasar tidak perlu dikonversi.'],
            ['unit_id' => 'satuan', 'factor_to_base' => 'faktor konversi']);

        $ingredient->conversions()->create($data);

        return redirect()->to(route('inventory.ingredients.show', $ingredient).'#conversions')->with('success', 'Konversi satuan ditambahkan.');
    }

    public function destroyConversion(Ingredient $ingredient, int $conversion): RedirectResponse
    {
        $row = $ingredient->conversions()->findOrFail($conversion);
        $inUse = RecipeItem::where('ingredient_id', $ingredient->id)->where('unit_id', $row->unit_id)
            ->whereHas('recipe', fn ($q) => $q->where('is_active', true))->exists();
        if ($inUse) {
            return back()->with('error', 'Konversi ini dipakai resep aktif sehingga tidak dapat dihapus.');
        }
        $row->delete();

        return redirect()->to(route('inventory.ingredients.show', $ingredient).'#conversions')->with('success', 'Konversi satuan dihapus.');
    }

    private function formData(Ingredient $ingredient): array
    {
        return [
            'ingredient' => $ingredient,
            'categories' => IngredientCategory::orderBy('name')->get(),
            'baseUnits' => IngredientUnit::where('is_base', true)->orderBy('dimension')->get(),
            'units' => IngredientUnit::whereNotNull('factor_to_base')->orderBy('dimension')->orderBy('factor_to_base')->get(),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(),
        ];
    }
}
