<?php

namespace App\Models\Concerns;

use App\Models\Recipe;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

trait HasRecipes
{
    public function recipes(): MorphMany
    {
        return $this->morphMany(Recipe::class, 'recipeable')->orderByDesc('version');
    }

    public function activeRecipe(): MorphOne
    {
        return $this->morphOne(Recipe::class, 'recipeable')->where('is_active', true);
    }
}
