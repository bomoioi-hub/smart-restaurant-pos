<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Registri model: satu baris per pelatihan per target, lengkap dengan galat backtest. */
class AiModel extends Model
{
    public const STATUS_LABELS = [
        'ok' => 'Siap',
        'limited' => 'Data terbatas (baseline)',
        'insufficient' => 'Data belum cukup',
    ];

    public const ALGORITHM_LABELS = [
        'naive' => 'Naive (nilai hari terakhir)',
        'seasonal_naive_7' => 'Seasonal naive (hari yang sama minggu lalu)',
        'moving_average_28' => 'Rata-rata 28 hari',
        'random_forest' => 'Random Forest',
        'xgboost' => 'XGBoost',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data_start' => 'date', 'data_end' => 'date', 'trained_at' => 'datetime',
            'interval' => 'array', 'notes' => 'array', 'is_active' => 'boolean',
            'wape' => 'decimal:6', 'mae' => 'decimal:4', 'skill_vs_seasonal_naive' => 'decimal:6',
        ];
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(AiModelMetric::class);
    }

    public function forecasts(): HasMany
    {
        return $this->hasMany(AiForecast::class)->orderBy('forecast_date');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trained_by')->withTrashed();
    }

    public function algorithmLabel(): string
    {
        return self::ALGORITHM_LABELS[$this->algorithm] ?? (string) $this->algorithm;
    }
}
