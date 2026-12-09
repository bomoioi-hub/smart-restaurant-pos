<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'integer', 'modifiers_price' => 'integer', 'quantity' => 'integer',
            'discount_value' => 'decimal:2', 'discount_amount' => 'integer', 'line_total' => 'integer',
            'cost_total' => 'decimal:4', 'stock_snapshot' => 'array', 'stock_deducted' => 'boolean',
            'refunded_quantity' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function modifiers(): HasMany
    {
        return $this->hasMany(OrderItemModifier::class);
    }

    public function displayName(): string
    {
        return $this->product_name.($this->variant_name ? ' ('.$this->variant_name.')' : '');
    }

    public function grossTotal(): int
    {
        return ($this->unit_price + $this->modifiers_price) * $this->quantity;
    }

    public function refundableQuantity(): int
    {
        return $this->quantity - $this->refunded_quantity;
    }
}
