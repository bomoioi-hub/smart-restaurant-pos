<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductAvailabilitySchedule extends Model
{
    use Auditable;

    public const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    protected $fillable = ['product_id', 'day_of_week', 'start_time', 'end_time'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
