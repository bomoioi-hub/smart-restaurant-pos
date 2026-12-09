<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Riwayat pembayaran dan refund: tidak dapat diubah atau dihapus. */
class Payment extends Model
{
    public const PAYMENT = 'payment';

    public const REFUND = 'refund';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'tendered_amount' => 'integer', 'change_amount' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat pembayaran tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Riwayat pembayaran tidak boleh dihapus.'));
    }

    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by')->withTrashed();
    }
}
