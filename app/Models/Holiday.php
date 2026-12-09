<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Hari libur/acara yang memengaruhi penjualan; dipakai sebagai fitur prakiraan. */
class Holiday extends Model
{
    use Auditable;

    protected $fillable = ['date', 'name'];

    /**
     * Disimpan murni sebagai Y-m-d (tanpa jam) agar aturan unik per tanggal
     * berlaku sama di SQLite dan MariaDB.
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : Carbon::parse($value)->startOfDay(),
            set: fn ($value) => $value === null ? null : Carbon::parse($value)->toDateString(),
        );
    }
}
