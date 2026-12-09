<?php

namespace App\Services\Inventory;

use App\Exceptions\UnitConversionException;
use App\Models\Ingredient;
use App\Models\IngredientUnit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * Konversi kuantitas ke satuan dasar bahan.
 *
 * Urutan: (1) satuan dasar itu sendiri → faktor 1; (2) konversi khusus bahan
 * (ingredient_unit_conversions) bila ada — dipakai untuk kemasan dan lintas
 * dimensi; (3) faktor standar bila dimensinya sama (kg→g, l→ml). Selain itu
 * konversi ditolak agar tidak ada asumsi diam-diam seperti 1 ml = 1 g.
 */
class UnitConverter
{
    public function factor(Ingredient $ingredient, IngredientUnit $unit): BigDecimal
    {
        $base = $ingredient->baseUnit;

        if ($unit->is($base)) {
            return BigDecimal::one();
        }

        $custom = $ingredient->relationLoaded('conversions')
            ? $ingredient->conversions->firstWhere('unit_id', $unit->id)
            : $ingredient->conversions()->where('unit_id', $unit->id)->first();
        if ($custom) {
            return BigDecimal::of((string) $custom->factor_to_base);
        }

        if ($unit->dimension === $base->dimension && $unit->factor_to_base !== null && $base->factor_to_base !== null) {
            return BigDecimal::of((string) $unit->factor_to_base)->dividedBy((string) $base->factor_to_base, 6, RoundingMode::HalfUp);
        }

        throw new UnitConversionException(
            "Satuan {$unit->code} tidak dapat dikonversi ke {$base->code} untuk bahan {$ingredient->name}. ".
            'Tambahkan konversi khusus pada bahan tersebut.'
        );
    }

    public function toBase(Ingredient $ingredient, string|BigDecimal $quantity, IngredientUnit $unit): BigDecimal
    {
        return BigDecimal::of((string) $quantity)
            ->multipliedBy($this->factor($ingredient, $unit))
            ->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * Satuan yang dapat dipakai untuk bahan ini (dasar, satu dimensi, dan konversi khusus).
     *
     * @return Collection<int, IngredientUnit>
     */
    public function usableUnits(Ingredient $ingredient): Collection
    {
        $base = $ingredient->baseUnit;
        $customIds = $ingredient->conversions()->pluck('unit_id');

        return IngredientUnit::query()
            ->where(fn ($q) => $q->where('dimension', $base->dimension)->whereNotNull('factor_to_base'))
            ->orWhereIn('id', $customIds)
            ->get()
            // Satuan dasar dulu, lalu satuan standar dari kecil ke besar, lalu kemasan.
            ->sortBy(fn (IngredientUnit $u) => [$u->id === $base->id ? 0 : ($u->factor_to_base !== null ? 1 : 2), (float) $u->factor_to_base, $u->code])
            ->values();
    }
}
