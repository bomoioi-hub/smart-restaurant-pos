<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiForecast extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['forecast_date' => 'date', 'yhat' => 'decimal:4', 'lower' => 'decimal:4', 'upper' => 'decimal:4'];
    }
}
