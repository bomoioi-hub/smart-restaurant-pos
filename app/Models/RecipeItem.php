<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecipeItem extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'quantity_base' => 'decimal:4', 'waste_percentage' => 'decimal:2'];
    }

    protected $fillable = ['recipe_id', 'ingredient_id', 'quantity', 'unit_id', 'quantity_base', 'waste_percentage'];

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(IngredientUnit::class, 'unit_id');
    }

    /**
     * Kebutuhan bahan per porsi dalam satuan dasar, termasuk waste:
     * quantity_base × (1 + waste% / 100), dibulatkan ke 4 desimal.
     */
    public function requiredBaseQuantity(): BigDecimal
    {
        $factor = BigDecimal::one()->plus(BigDecimal::of((string) $this->waste_percentage)->dividedBy(100, 6, RoundingMode::HalfUp));

        return BigDecimal::of((string) $this->quantity_base)->multipliedBy($factor)->toScale(4, RoundingMode::HalfUp);
    }
}
