<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasRecipes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use Auditable, HasFactory, HasRecipes, SoftDeletes;

    protected $fillable = [
        'category_id', 'sku', 'barcode', 'name', 'description', 'photo_path', 'price', 'is_available',
    ];

    protected function casts(): array
    {
        return ['is_available' => 'boolean', 'price' => 'integer', 'cost_price' => 'decimal:4'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    public function modifiers(): HasMany
    {
        return $this->hasMany(ProductModifier::class)->orderBy('type')->orderBy('sort_order')->orderBy('id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ProductAvailabilitySchedule::class)->orderBy('day_of_week')->orderBy('start_time');
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    /**
     * Produk dapat dijual bila diaktifkan dan, jika memiliki jadwal, waktu
     * yang diberikan jatuh di dalam salah satu jadwal hari tersebut.
     * Tanpa jadwal berarti tersedia sepanjang hari.
     */
    public function isAvailableAt(Carbon $moment): bool
    {
        if (! $this->is_available) {
            return false;
        }

        $schedules = $this->relationLoaded('schedules') ? $this->schedules : $this->schedules()->get();
        if ($schedules->isEmpty()) {
            return true;
        }

        $day = $moment->isoWeekday();
        $time = $moment->format('H:i:s');

        return $schedules->contains(fn ($s) => (int) $s->day_of_week === $day
            && $time >= $s->start_time && $time < $s->end_time);
    }
}
