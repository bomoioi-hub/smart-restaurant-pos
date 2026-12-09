<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasRecipes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariant extends Model
{
    use Auditable, HasRecipes;

    protected $fillable = ['product_id', 'name', 'price_adjustment', 'is_default', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['price_adjustment' => 'integer', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function finalPrice(): int
    {
        return $this->product->price + $this->price_adjustment;
    }
}
