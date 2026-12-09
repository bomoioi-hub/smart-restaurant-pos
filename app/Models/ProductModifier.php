<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasRecipes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductModifier extends Model
{
    use Auditable, HasRecipes;

    public const TOPPING = 'topping';

    public const MODIFIER = 'modifier';

    public const TYPES = [self::TOPPING => 'Topping', self::MODIFIER => 'Modifier'];

    protected $fillable = ['product_id', 'type', 'name', 'price', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['price' => 'integer', 'is_active' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
