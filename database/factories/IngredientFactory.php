<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Models\IngredientUnit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Ingredient> */
class IngredientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'base_unit_id' => fn () => IngredientUnit::where('code', 'g')->value('id'),
            'code' => 'BHN-'.Str::upper(Str::random(6)),
            'name' => 'Bahan '.fake()->unique()->word(),
            'min_stock' => '0',
            'is_active' => true,
        ];
    }

    public function unit(string $code): static
    {
        return $this->state(fn () => ['base_unit_id' => IngredientUnit::where('code', $code)->value('id')]);
    }
}
