<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Persetujuan sekali pakai (diskon/void/refund) yang diberikan atasan dengan PIN. */
class Authorization extends Model
{
    public const UPDATED_AT = null;

    public const DISCOUNT = 'discount';

    public const VOID = 'void';

    public const REFUND = 'refund';

    /** Permission yang wajib dimiliki pemberi persetujuan untuk tiap aksi. */
    public const PERMISSIONS = [
        self::DISCOUNT => 'discounts.approve',
        self::VOID => 'orders.void',
        self::REFUND => 'orders.refund',
    ];

    protected $fillable = ['action', 'token_hash', 'requested_by', 'approved_by', 'order_id', 'expires_at', 'used_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }
}
