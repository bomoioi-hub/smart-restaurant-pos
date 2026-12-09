<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    public const RECORDED = 'recorded';

    public const CANCELLED = 'cancelled';

    public const METHODS = ['cash' => 'Tunai', 'transfer' => 'Transfer bank', 'other' => 'Lainnya'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expense_date' => 'date', 'amount' => 'integer', 'cancelled_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }

    public function shiftTransaction(): BelongsTo
    {
        return $this->belongsTo(ShiftTransaction::class);
    }

    /** Hanya pengeluaran yang berlaku (tidak dibatalkan). */
    public function scopeRecorded(Builder $query): Builder
    {
        return $query->where('status', self::RECORDED);
    }

    public function fromShift(): bool
    {
        return $this->shift_transaction_id !== null;
    }
}
