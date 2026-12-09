<?php

namespace Database\Seeders;

use App\Models\IngredientUnit;
use Illuminate\Database\Seeder;

/**
 * Satuan standar. Satuan dasar tiap dimensi: gram, mililiter, pcs.
 * Satuan kemasan (pack, botol, dus, karton, sachet, butir) tidak punya faktor
 * global; faktornya ditetapkan per bahan lewat konversi khusus.
 */
class IngredientUnitSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            ['g', 'Gram', IngredientUnit::MASS, '1', true],
            ['kg', 'Kilogram', IngredientUnit::MASS, '1000', false],
            ['ons', 'Ons', IngredientUnit::MASS, '100', false],
            ['ml', 'Mililiter', IngredientUnit::VOLUME, '1', true],
            ['l', 'Liter', IngredientUnit::VOLUME, '1000', false],
            ['pcs', 'Pcs', IngredientUnit::COUNT, '1', true],
            ['lusin', 'Lusin', IngredientUnit::COUNT, '12', false],
            ['pack', 'Pack', IngredientUnit::PACKAGE, null, false],
            ['botol', 'Botol', IngredientUnit::PACKAGE, null, false],
            ['dus', 'Dus', IngredientUnit::PACKAGE, null, false],
            ['karton', 'Karton', IngredientUnit::PACKAGE, null, false],
            ['sachet', 'Sachet', IngredientUnit::PACKAGE, null, false],
            ['butir', 'Butir', IngredientUnit::PACKAGE, null, false],
        ];

        foreach ($units as [$code, $name, $dimension, $factor, $isBase]) {
            IngredientUnit::updateOrCreate(['code' => $code], [
                'name' => $name, 'dimension' => $dimension, 'factor_to_base' => $factor, 'is_base' => $isBase,
            ]);
        }
    }
}
