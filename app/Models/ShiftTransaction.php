<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftTransaction extends Model
{
    public const UPDATED_AT = null;

    public const CASH_IN = 'cash_in';

    public const CASH_OUT = 'cash_out';

    public const EXPENSE = 'expense';

    public const TYPES = [self::CASH_IN => 'Kas masuk', self::CASH_OUT => 'Kas keluar', self::EXPENSE => 'Pengeluaran kas'];

    protected $fillable = ['cashier_shift_id', 'type', 'amount', 'description', 'user_id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
