<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Periode promosi; hari promosi menjadi fitur prakiraan. */
class Promotion extends Model
{
    use Auditable;

    protected $fillable = ['name', 'start_date', 'end_date', 'notes'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }
}
