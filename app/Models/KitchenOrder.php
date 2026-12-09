<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tiket dapur (Kitchen Order Ticket). */
class KitchenOrder extends Model
{
    public const PENDING = 'pending';

    public const COOKING = 'cooking';

    public const READY = 'ready';

    public const SERVED = 'served';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::PENDING => 'Menunggu', self::COOKING => 'Dimasak', self::READY => 'Siap',
        self::SERVED => 'Disajikan', self::CANCELLED => 'Dibatalkan',
    ];

    /** Urutan maju yang sah. */
    public const NEXT = [self::PENDING => self::COOKING, self::COOKING => self::READY, self::READY => self::SERVED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime', 'cooking_at' => 'datetime', 'ready_at' => 'datetime',
            'served_at' => 'datetime', 'cancelled_at' => 'datetime', 'sequence' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(KitchenOrderItem::class);
    }

    /** Durasi pengerjaan (detik): dari diterima sampai siap, atau sampai sekarang bila belum siap. */
    public function prepSeconds(): int
    {
        $end = $this->ready_at ?? ($this->status === self::CANCELLED ? $this->cancelled_at : now());

        return (int) max(0, $this->received_at->diffInSeconds($end));
    }
}
