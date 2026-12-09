<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExpenseCategoryController extends Controller
{
    public function index(): View
    {
        return view('finance.categories.index', ['categories' => ExpenseCategory::withCount('expenses')->orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:expense_categories,name'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [], ['name' => 'nama kategori']);
        ExpenseCategory::create($data + ['is_active' => true]);

        return back()->with('success', "Kategori {$data['name']} ditambahkan.");
    }

    public function update(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('expense_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ], [], ['name' => 'nama kategori']);
        if ($category->name === ExpenseCategory::PETTY_CASH && $data['name'] !== $category->name) {
            return back()->with('error', 'Kategori kas kecil shift dipakai sistem dan tidak dapat diganti namanya.');
        }
        $category->update(['name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => $request->boolean('is_active')]);

        return back()->with('success', "Kategori {$category->name} diperbarui.");
    }
}
