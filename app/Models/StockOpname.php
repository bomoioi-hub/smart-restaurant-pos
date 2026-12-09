<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockOpname extends Model
{
    public const DRAFT = 'draft';

    public const FINALIZED = 'finalized';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::DRAFT => 'Draft (sedang dihitung)', self::FINALIZED => 'Final', self::CANCELLED => 'Dibatalkan'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['count_date' => 'date', 'finalized_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockOpnameItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by')->withTrashed();
    }
}
