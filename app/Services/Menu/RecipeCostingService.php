<?php

namespace App\Services\Menu;

use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\ProductVariant;
use App\Models\Recipe;
use App\Models\RecipeItem;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * Recipe costing dan kebutuhan bahan.
 *
 * HPP per porsi = Σ (quantity_base × (1 + waste%/100)) × biaya rata-rata bahan.
 * Untuk penjualan: resep varian (bila aktif) MENGGANTIKAN resep dasar produk,
 * lalu resep setiap topping/modifier DITAMBAHKAN.
 */
class RecipeCostingService
{
    public function cost(?Recipe $recipe): BigDecimal
    {
        if (! $recipe) {
            return BigDecimal::zero()->toScale(4);
        }

        return $this->breakdown($recipe)
            ->reduce(fn (BigDecimal $sum, array $row) => $sum->plus($row['cost']), BigDecimal::zero())
            ->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * @return Collection<int, array{item: RecipeItem, required: BigDecimal, unit_cost: BigDecimal, cost: BigDecimal}>
     */
    public function breakdown(Recipe $recipe): Collection
    {
        $recipe->loadMissing('items.ingredient.baseUnit', 'items.unit');

        return $recipe->items->map(function ($item) {
            $required = $item->requiredBaseQuantity();
            $unitCost = BigDecimal::of((string) $item->ingredient->average_cost);

            return [
                'item' => $item,
                'required' => $required,
                'unit_cost' => $unitCost,
                'cost' => $required->multipliedBy($unitCost)->toScale(4, RoundingMode::HalfUp),
            ];
        });
    }

    /**
     * Resep yang berlaku untuk satu baris penjualan.
     *
     * @param  iterable<ProductModifier>  $modifiers
     * @return list<Recipe>
     */
    public function effectiveRecipes(Product $product, ?ProductVariant $variant = null, iterable $modifiers = []): array
    {
        $recipes = [];
        $base = $variant?->activeRecipe ?? $product->activeRecipe;
        if ($base) {
            $recipes[] = $base;
        }
        foreach ($modifiers as $modifier) {
            if ($modifier->activeRecipe) {
                $recipes[] = $modifier->activeRecipe;
            }
        }

        return $recipes;
    }

    /**
     * Total kebutuhan bahan (satuan dasar) untuk sejumlah porsi.
     *
     * @param  list<Recipe>  $recipes
     * @return array<int, BigDecimal> ingredient_id => jumlah
     */
    public function requirements(array $recipes, int $portions = 1): array
    {
        $totals = [];
        foreach ($recipes as $recipe) {
            $recipe->loadMissing('items');
            foreach ($recipe->items as $item) {
                $need = $item->requiredBaseQuantity()->multipliedBy($portions);
                $totals[$item->ingredient_id] = isset($totals[$item->ingredient_id])
                    ? $totals[$item->ingredient_id]->plus($need)
                    : $need;
            }
        }
        ksort($totals);

        return $totals;
    }
}
