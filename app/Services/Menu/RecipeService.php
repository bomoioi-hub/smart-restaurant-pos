<?php

namespace App\Services\Menu;

use App\Models\Ingredient;
use App\Models\IngredientUnit;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\ProductVariant;
use App\Models\Recipe;
use App\Services\AuditLogger;
use App\Services\Inventory\UnitConverter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Recipe versioning: setiap penyimpanan membuat versi baru dan menonaktifkan
 * versi sebelumnya. Versi lama tetap tersimpan sehingga penjualan lampau dapat
 * dirujuk ke resep yang berlaku saat itu.
 */
class RecipeService
{
    public function __construct(
        private readonly UnitConverter $converter,
        private readonly AuditLogger $audit,
        private readonly ProductCostService $productCosts,
    ) {}

    /**
     * @param  list<array{ingredient_id:int|string, quantity:string|int, unit_id:int|string, waste_percentage?:string|int|null}>  $items
     */
    public function saveVersion(Model $recipeable, array $items, ?string $notes = null, ?int $userId = null): Recipe
    {
        $this->assertRecipeable($recipeable);
        if ($items === []) {
            throw new InvalidArgumentException('Resep minimal berisi satu bahan.');
        }
        $ids = array_map(fn ($i) => (int) $i['ingredient_id'], $items);
        if (count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('Bahan yang sama tidak boleh muncul dua kali dalam satu resep.');
        }

        return DB::transaction(function () use ($recipeable, $items, $notes, $userId) {
            $existing = Recipe::query()
                ->where('recipeable_type', $recipeable->getMorphClass())
                ->where('recipeable_id', $recipeable->getKey())
                ->lockForUpdate()
                ->get();

            $previous = $existing->firstWhere('is_active', true);
            Recipe::query()->whereKey($existing->pluck('id'))->update(['is_active' => false]);

            $recipe = Recipe::create([
                'recipeable_type' => $recipeable->getMorphClass(),
                'recipeable_id' => $recipeable->getKey(),
                'version' => ((int) $existing->max('version')) + 1,
                'is_active' => true,
                'notes' => $notes,
                'created_by' => $userId,
            ]);

            $snapshot = [];
            foreach ($items as $row) {
                $ingredient = Ingredient::with('baseUnit', 'conversions')->findOrFail($row['ingredient_id']);
                $unit = IngredientUnit::findOrFail($row['unit_id']);
                $quantity = BigDecimal::of((string) $row['quantity']);
                if (! $quantity->isPositive()) {
                    throw new InvalidArgumentException("Jumlah {$ingredient->name} harus lebih dari nol.");
                }
                $waste = BigDecimal::of((string) ($row['waste_percentage'] ?? '0'));
                if ($waste->isNegative() || $waste->isGreaterThan(100)) {
                    throw new InvalidArgumentException("Persentase waste {$ingredient->name} harus 0–100.");
                }

                $base = $this->converter->toBase($ingredient, $quantity, $unit);
                $recipe->items()->create([
                    'ingredient_id' => $ingredient->id,
                    'quantity' => $quantity->toScale(4, RoundingMode::HalfUp)->toString(),
                    'unit_id' => $unit->id,
                    'quantity_base' => $base->toString(),
                    'waste_percentage' => $waste->toScale(2, RoundingMode::HalfUp)->toString(),
                ]);
                $snapshot[] = "{$ingredient->name}: {$quantity} {$unit->code} (= {$base} {$ingredient->baseUnit->code}, waste {$waste}%)";
            }

            $this->audit->log('recipe.version_created', $recipeable,
                ['version' => $previous?->version],
                ['version' => $recipe->version, 'items' => $snapshot, 'notes' => $notes],
                "Resep {$this->label($recipeable)} versi {$recipe->version}", $userId);

            $this->refreshCost($recipeable);

            return $recipe->load('items.ingredient', 'items.unit');
        });
    }

    /** Nonaktifkan resep (mis. varian kembali memakai resep dasar produk). */
    public function deactivate(Model $recipeable, ?int $userId = null): void
    {
        $this->assertRecipeable($recipeable);

        DB::transaction(function () use ($recipeable, $userId) {
            $active = Recipe::query()
                ->where('recipeable_type', $recipeable->getMorphClass())
                ->where('recipeable_id', $recipeable->getKey())
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();
            if (! $active) {
                return;
            }
            $active->update(['is_active' => false]);
            $this->audit->log('recipe.deactivated', $recipeable, ['version' => $active->version], [],
                "Resep {$this->label($recipeable)} dinonaktifkan", $userId);
            $this->refreshCost($recipeable);
        });
    }

    public function label(Model $recipeable): string
    {
        return match (true) {
            $recipeable instanceof Product => $recipeable->name,
            $recipeable instanceof ProductVariant => $recipeable->product->name.' – '.$recipeable->name,
            $recipeable instanceof ProductModifier => $recipeable->product->name.' + '.$recipeable->name,
            default => class_basename($recipeable).' #'.$recipeable->getKey(),
        };
    }

    private function refreshCost(Model $recipeable): void
    {
        if ($recipeable instanceof Product) {
            $this->productCosts->refresh($recipeable);
        }
    }

    private function assertRecipeable(Model $recipeable): void
    {
        if (! $recipeable instanceof Product && ! $recipeable instanceof ProductVariant && ! $recipeable instanceof ProductModifier) {
            throw new InvalidArgumentException('Resep hanya dapat dimiliki produk, varian, atau topping/modifier.');
        }
    }
}
