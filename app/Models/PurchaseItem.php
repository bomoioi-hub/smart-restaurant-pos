<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4', 'factor_to_base' => 'decimal:6', 'unit_price' => 'integer',
            'line_total' => 'integer', 'received_quantity' => 'decimal:4', 'returned_quantity' => 'decimal:4',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(IngredientUnit::class, 'unit_id');
    }

    public function remainingQuantity(): BigDecimal
    {
        return BigDecimal::of((string) $this->quantity)->minus((string) $this->received_quantity);
    }

    public function returnableQuantity(): BigDecimal
    {
        return BigDecimal::of((string) $this->received_quantity)->minus((string) $this->returned_quantity);
    }

    public function receivedValue(): int
    {
        return BigDecimal::of((string) $this->received_quantity)->multipliedBy($this->unit_price)
            ->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    /** Harga per satuan dasar (Rp/g, Rp/ml, Rp/pcs). */
    public function unitCostBase(): BigDecimal
    {
        return BigDecimal::of($this->unit_price)->dividedBy((string) $this->factor_to_base, 4, RoundingMode::HalfUp);
    }
}
