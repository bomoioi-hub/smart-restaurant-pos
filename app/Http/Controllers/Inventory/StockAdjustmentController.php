<?php

namespace App\Http\Controllers\Inventory;

use App\Exceptions\UnitConversionException;
use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Services\Inventory\StockService;
use App\Services\Inventory\UnitConverter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Penyesuaian stok manual: stok masuk lain-lain, stok keluar, waste (rusak/terbuang)
 * dan kedaluwarsa. Alasan wajib diisi; semuanya tercatat di ledger dan audit log.
 */
class StockAdjustmentController extends Controller
{
    public const TYPES = [
        IngredientMovement::WASTE => 'Waste / rusak / terbuang',
        IngredientMovement::EXPIRED => 'Kedaluwarsa',
        IngredientMovement::ADJUSTMENT_OUT => 'Stok keluar (penyesuaian)',
        IngredientMovement::ADJUSTMENT_IN => 'Stok masuk (penyesuaian)',
    ];

    public function create(Request $request, UnitConverter $converter): View
    {
        $ingredients = Ingredient::with(['baseUnit', 'conversions.unit'])->where('is_active', true)->orderBy('name')->get();

        return view('inventory.adjustments.form', [
            'ingredients' => $ingredients,
            'unitOptions' => $ingredients->mapWithKeys(fn (Ingredient $i) => [$i->id => $converter->usableUnits($i)
                ->map(fn ($u) => ['id' => $u->id, 'code' => $u->code])->values()]),
            'types' => self::TYPES,
            'selected' => (int) $request->query('ingredient'),
            'recent' => IngredientMovement::with(['ingredient.baseUnit', 'user'])
                ->whereIn('type', array_keys(self::TYPES))->latest('occurred_at')->latest('id')->limit(15)->get(),
        ]);
    }

    public function store(Request $request, StockService $stock, UnitConverter $converter): RedirectResponse
    {
        $data = $request->validate([
            'ingredient_id' => ['required', 'integer', Rule::exists('ingredients', 'id')->whereNull('deleted_at')],
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'unit_id' => ['required', 'integer', 'exists:ingredient_units,id'],
            'unit_price' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [], ['ingredient_id' => 'bahan', 'type' => 'jenis', 'quantity' => 'jumlah', 'unit_id' => 'satuan', 'unit_price' => 'harga per satuan', 'reason' => 'alasan']);

        $ingredient = Ingredient::findOrFail($data['ingredient_id']);
        $unit = IngredientUnit::findOrFail($data['unit_id']);
        try {
            $factor = $converter->factor($ingredient, $unit);
        } catch (UnitConversionException $e) {
            throw ValidationException::withMessages(['unit_id' => $e->getMessage()]);
        }
        $qtyBase = BigDecimal::of((string) $data['quantity'])->multipliedBy($factor)->toScale(4, RoundingMode::HalfUp);

        $inbound = $data['type'] === IngredientMovement::ADJUSTMENT_IN;
        // Harga diisi per satuan yang dipilih; StockService butuh harga per satuan dasar.
        $unitCost = $inbound && isset($data['unit_price'])
            ? BigDecimal::of($data['unit_price'])->dividedBy($factor, 4, RoundingMode::HalfUp)
            : null;

        $stock->record($ingredient, $data['type'], $inbound ? $qtyBase : $qtyBase->negated(), $unitCost, $data['reason'], null, $request->user()->id);

        return redirect()->route('inventory.adjustments.create')
            ->with('success', self::TYPES[$data['type']]." untuk {$ingredient->name} dicatat.");
    }
}
