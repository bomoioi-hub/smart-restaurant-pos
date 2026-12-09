<?php

namespace App\Http\Controllers\Menu;

use App\Exceptions\UnitConversionException;
use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\ProductVariant;
use App\Models\Recipe;
use App\Services\Inventory\UnitConverter;
use App\Services\Menu\RecipeCostingService;
use App\Services\Menu\RecipeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

/** Editor resep untuk produk, varian, dan topping/modifier. */
class RecipeController extends Controller
{
    private const TYPES = [
        'product' => Product::class,
        'variant' => ProductVariant::class,
        'modifier' => ProductModifier::class,
    ];

    public function edit(string $type, int $id, RecipeService $recipes, RecipeCostingService $costing, UnitConverter $converter): View
    {
        $owner = $this->owner($type, $id);
        $active = $owner->activeRecipe()->with('items.ingredient.baseUnit', 'items.unit')->first();
        $ingredients = Ingredient::with('baseUnit', 'conversions.unit')->where('is_active', true)->orderBy('name')->get();

        return view('menu.recipes.edit', [
            'type' => $type,
            'owner' => $owner,
            'product' => $owner instanceof Product ? $owner : $owner->product,
            'label' => $recipes->label($owner),
            'active' => $active,
            'breakdown' => $active ? $costing->breakdown($active) : collect(),
            'cost' => $costing->cost($active),
            'history' => $owner->recipes()->with('creator')->withCount('items')->get(),
            'ingredients' => $ingredients,
            // Satuan yang valid per bahan, dipakai JavaScript untuk mengisi pilihan satuan.
            'unitOptions' => $ingredients->mapWithKeys(fn ($i) => [$i->id => $converter->usableUnits($i)
                ->map(fn ($u) => ['id' => $u->id, 'code' => $u->code])->values()]),
        ]);
    }

    public function update(Request $request, string $type, int $id, RecipeService $recipes): RedirectResponse
    {
        $owner = $this->owner($type, $id);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.ingredient_id' => ['required', 'integer', 'distinct', Rule::exists('ingredients', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999', 'decimal:0,4'],
            'items.*.unit_id' => ['required', 'integer', Rule::exists('ingredient_units', 'id')],
            'items.*.waste_percentage' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['items.*.ingredient_id.distinct' => 'Bahan yang sama dipilih lebih dari sekali.'], [
            'items' => 'bahan resep', 'items.*.ingredient_id' => 'bahan', 'items.*.quantity' => 'jumlah',
            'items.*.unit_id' => 'satuan', 'items.*.waste_percentage' => 'waste',
        ]);

        try {
            $recipe = $recipes->saveVersion($owner, array_values($data['items']), $data['notes'] ?? null, $request->user()->id);
        } catch (UnitConversionException|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['items' => $e->getMessage()]);
        }

        return redirect()->route('menu.recipes.edit', [$type, $id])->with('success', "Resep versi {$recipe->version} disimpan dan aktif.");
    }

    public function destroy(Request $request, string $type, int $id, RecipeService $recipes): RedirectResponse
    {
        $recipes->deactivate($this->owner($type, $id), $request->user()->id);

        return redirect()->route('menu.recipes.edit', [$type, $id])->with('success', 'Resep dinonaktifkan.');
    }

    public function show(string $type, int $id, Recipe $recipe, RecipeCostingService $costing): View
    {
        $owner = $this->owner($type, $id);
        abort_unless($recipe->recipeable_type === $owner->getMorphClass() && (int) $recipe->recipeable_id === $owner->id, 404);

        return view('menu.recipes.show', [
            'type' => $type, 'owner' => $owner, 'recipe' => $recipe->load('items.ingredient.baseUnit', 'items.unit', 'creator'),
            'breakdown' => $costing->breakdown($recipe), 'label' => app(RecipeService::class)->label($owner),
        ]);
    }

    private function owner(string $type, int $id): Model
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        $class = self::TYPES[$type];

        return $class::query()->findOrFail($id);
    }
}
