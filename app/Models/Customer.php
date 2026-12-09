<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Data pelanggan bersifat rahasia: tidak pernah dikirim ke Cloud AI. */
class Customer extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['name', 'phone', 'notes', 'loyalty_points'];

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
