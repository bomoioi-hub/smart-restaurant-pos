<?php

namespace App\Services\Menu;

use App\Models\Product;
use App\Models\Recipe;

/**
 * Menyimpan snapshot HPP resep dasar ke products.cost_price agar daftar menu
 * dan laporan margin tidak perlu menghitung ulang setiap kali. Diperbarui saat
 * resep berubah dan saat biaya rata-rata bahan berubah.
 */
class ProductCostService
{
    public function __construct(private readonly RecipeCostingService $costing) {}

    public function refresh(Product $product): void
    {
        $product->unsetRelation('activeRecipe');
        $cost = $this->costing->cost($product->activeRecipe()->with('items.ingredient')->first());
        $product->forceFill(['cost_price' => $cost->toString()])->saveQuietly();
    }

    public function refreshForIngredient(int $ingredientId): void
    {
        Recipe::query()
            ->where('is_active', true)
            ->where('recipeable_type', (new Product)->getMorphClass())
            ->whereHas('items', fn ($q) => $q->where('ingredient_id', $ingredientId))
            ->pluck('recipeable_id')
            ->each(function ($productId) {
                if ($product = Product::withTrashed()->find($productId)) {
                    $this->refresh($product);
                }
            });
    }
}
