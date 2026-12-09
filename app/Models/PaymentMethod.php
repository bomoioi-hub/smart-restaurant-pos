<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    protected $fillable = ['code', 'name', 'is_cash', 'requires_reference', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_cash' => 'boolean', 'requires_reference' => 'boolean', 'is_active' => 'boolean'];
    }
}
