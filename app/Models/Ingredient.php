<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Bahan baku. current_stock dan average_cost adalah saldo turunan dari
 * ingredient_movements dan hanya boleh diubah oleh StockService; keduanya
 * tidak termasuk $fillable sehingga tidak bisa diisi lewat form.
 */
class Ingredient extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'ingredient_category_id', 'base_unit_id', 'default_supplier_id', 'code', 'name',
        'min_stock', 'max_stock', 'lead_time_days', 'is_active',
    ];

    /** Pergerakan saldo dicatat di ledger dan audit stok tersendiri. */
    protected array $auditExclude = ['current_stock', 'average_cost'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'lead_time_days' => 'integer', 'current_stock' => 'decimal:4', 'average_cost' => 'decimal:4', 'min_stock' => 'decimal:4', 'max_stock' => 'decimal:4'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(IngredientCategory::class, 'ingredient_category_id');
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(IngredientUnit::class, 'base_unit_id');
    }

    public function defaultSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'default_supplier_id')->withTrashed();
    }

    public function conversions(): HasMany
    {
        return $this->hasMany(IngredientUnitConversion::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(IngredientMovement::class);
    }

    public function isBelowMinimum(): bool
    {
        return BigDecimal::of((string) $this->current_stock)->isLessThanOrEqualTo((string) $this->min_stock)
            && BigDecimal::of((string) $this->min_stock)->isPositive();
    }

    /** Nilai persediaan = stok × biaya rata-rata (Rp, desimal). */
    public function stockValue(): BigDecimal
    {
        return BigDecimal::of((string) $this->current_stock)->multipliedBy((string) $this->average_cost);
    }
}
