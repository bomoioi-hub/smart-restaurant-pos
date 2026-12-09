<?php

namespace App\Services\Ai;

use App\Models\AiModel;
use App\Models\Ingredient;
use App\Models\Product;
use App\Services\Menu\RecipeCostingService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Perkiraan kebutuhan bahan dari prakiraan porsi menu × resep.
 *
 * Batasan yang ditampilkan ke pengguna: hanya menu yang diprakirakan (menu
 * terlaris) yang dihitung, resep dasar tanpa varian/topping, dan prakiraan
 * dengan status "data belum cukup" tidak ikut dijumlahkan. Karena itu angka ini
 * cenderung lebih rendah dari kebutuhan sebenarnya dan perlu ditambah cadangan.
 */
class StockNeedsService
{
    public function __construct(private readonly RecipeCostingService $recipes) {}

    /** @return array{rows: array<int, array>, products: int, horizon_days: int} */
    public function compute(): array
    {
        $models = AiModel::with(['forecasts', 'product'])->where('is_active', true)
            ->whereNotNull('product_id')->whereIn('status', ['ok', 'limited'])->get();

        $need = [];
        $horizon = 0;
        foreach ($models as $model) {
            $product = $model->product;
            if (! $product instanceof Product || $model->forecasts->isEmpty()) {
                continue;
            }
            $horizon = max($horizon, $model->forecasts->count());
            $portions = $model->forecasts->reduce(fn (BigDecimal $c, $f) => $c->plus((string) $f->yhat), BigDecimal::zero());
            $perPortion = $this->recipes->requirements($this->recipes->effectiveRecipes($product));
            foreach ($perPortion as $ingredientId => $qty) {
                $need[$ingredientId] = ($need[$ingredientId] ?? BigDecimal::zero())->plus($qty->multipliedBy($portions));
            }
        }

        $ingredients = Ingredient::with('baseUnit')->whereIn('id', array_keys($need))->get()->keyBy('id');
        $rows = [];
        foreach ($need as $id => $qty) {
            $ing = $ingredients->get($id);
            if (! $ing) {
                continue;
            }
            $stock = BigDecimal::of((string) $ing->current_stock);
            $needed = $qty->toScale(4, RoundingMode::HalfUp);
            $daily = $horizon > 0 ? $needed->dividedBy($horizon, 4, RoundingMode::HalfUp) : BigDecimal::zero();
            $rows[] = [
                'ingredient' => $ing,
                'needed' => $needed,
                'stock' => $stock,
                'shortfall' => $needed->isGreaterThan($stock) ? $needed->minus($stock) : BigDecimal::zero(),
                'days_of_cover' => $daily->isPositive() ? $stock->dividedBy($daily, 1, RoundingMode::Down)->toFloat() : null,
            ];
        }
        usort($rows, fn ($a, $b) => ($a['days_of_cover'] ?? INF) <=> ($b['days_of_cover'] ?? INF));

        return ['rows' => $rows, 'products' => $models->count(), 'horizon_days' => $horizon];
    }
}
