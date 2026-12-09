<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiModelMetric extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['mae' => 'decimal:4', 'rmse' => 'decimal:4', 'wape' => 'decimal:6', 'bias' => 'decimal:4'];
    }
}
