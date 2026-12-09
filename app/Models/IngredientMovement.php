<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/** Baris ledger stok: append-only, tidak dapat diubah atau dihapus. */
class IngredientMovement extends Model
{
    public const UPDATED_AT = null;

    public const OPENING = 'opening';

    public const PURCHASE_RECEIPT = 'purchase_receipt';

    public const SALE = 'sale';

    public const SALE_REVERSAL = 'sale_reversal';

    public const ADJUSTMENT_IN = 'adjustment_in';

    public const ADJUSTMENT_OUT = 'adjustment_out';

    public const WASTE = 'waste';

    public const EXPIRED = 'expired';

    public const OPNAME = 'opname';

    public const PURCHASE_RETURN = 'purchase_return';

    /** Jenis yang menambah stok dan membawa harga satuan sendiri (memengaruhi rata-rata). */
    public const COSTED_INBOUND = [self::OPENING, self::PURCHASE_RECEIPT, self::ADJUSTMENT_IN];

    public const LABELS = [
        self::OPENING => 'Stok awal',
        self::PURCHASE_RECEIPT => 'Penerimaan pembelian',
        self::SALE => 'Penjualan',
        self::SALE_REVERSAL => 'Pembatalan penjualan',
        self::ADJUSTMENT_IN => 'Penyesuaian masuk',
        self::ADJUSTMENT_OUT => 'Penyesuaian keluar',
        self::WASTE => 'Waste',
        self::EXPIRED => 'Kedaluwarsa',
        self::OPNAME => 'Stock opname',
        self::PURCHASE_RETURN => 'Retur pembelian',
    ];

    protected $fillable = [
        'ingredient_id', 'type', 'quantity', 'unit_cost', 'total_cost', 'balance_after',
        'average_cost_after', 'reference_type', 'reference_id', 'user_id', 'reason', 'occurred_at',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'created_at' => 'datetime', 'quantity' => 'decimal:4', 'unit_cost' => 'decimal:4', 'total_cost' => 'decimal:4', 'balance_after' => 'decimal:4', 'average_cost_after' => 'decimal:4'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ledger stok tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Ledger stok tidak boleh dihapus.'));
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function label(): string
    {
        return self::LABELS[$this->type] ?? $this->type;
    }
}
