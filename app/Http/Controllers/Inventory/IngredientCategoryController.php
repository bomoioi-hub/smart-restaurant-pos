<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\IngredientCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IngredientCategoryController extends Controller
{
    public function index(): View
    {
        return view('inventory.categories.index', [
            'categories' => IngredientCategory::withCount('ingredients')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:ingredient_categories,name']], [], ['name' => 'nama kategori']);
        IngredientCategory::create($data);

        return back()->with('success', "Kategori {$data['name']} ditambahkan.");
    }

    public function update(Request $request, IngredientCategory $category): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('ingredient_categories', 'name')->ignore($category->id)]], [], ['name' => 'nama kategori']);
        $category->update($data);

        return back()->with('success', 'Kategori diperbarui.');
    }

    public function destroy(IngredientCategory $category): RedirectResponse
    {
        if ($category->ingredients()->withTrashed()->exists()) {
            return back()->with('error', "Kategori {$category->name} masih dipakai bahan.");
        }
        $category->delete();

        return back()->with('success', 'Kategori dihapus.');
    }
}
