<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DiningTable extends Model
{
    use Auditable, SoftDeletes;

    public const AVAILABLE = 'available';

    public const OCCUPIED = 'occupied';

    public const RESERVED = 'reserved';

    public const CLEANING = 'cleaning';

    public const STATUSES = [
        self::AVAILABLE => 'Tersedia', self::OCCUPIED => 'Terisi',
        self::RESERVED => 'Dipesan', self::CLEANING => 'Dibersihkan',
    ];

    protected $fillable = ['number', 'area', 'capacity', 'status', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'capacity' => 'integer'];
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TableSession::class);
    }

    public function activeSessions(): HasMany
    {
        return $this->hasMany(TableSession::class)->whereNull('ended_at');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
