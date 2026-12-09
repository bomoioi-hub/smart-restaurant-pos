<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiInsight extends Model
{
    public const ROUTE_LABELS = [
        'local' => 'Insight lokal',
        'cloud' => 'Lokal + interpretasi cloud',
        'fallback' => 'Lokal (cloud gagal/tidak dipakai)',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'facts' => 'array', 'unverified_numbers' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
