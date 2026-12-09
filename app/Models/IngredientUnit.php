<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IngredientUnit extends Model
{
    public const MASS = 'mass';

    public const VOLUME = 'volume';

    public const COUNT = 'count';

    public const PACKAGE = 'package';

    public const DIMENSIONS = [
        self::MASS => 'Massa (dasar: gram)',
        self::VOLUME => 'Volume (dasar: mililiter)',
        self::COUNT => 'Hitungan (dasar: pcs)',
        self::PACKAGE => 'Kemasan (faktor per bahan)',
    ];

    protected $fillable = ['code', 'name', 'dimension', 'factor_to_base', 'is_base'];

    protected function casts(): array
    {
        return ['is_base' => 'boolean', 'factor_to_base' => 'decimal:6'];
    }

    public function label(): string
    {
        return "{$this->name} ({$this->code})";
    }
}
