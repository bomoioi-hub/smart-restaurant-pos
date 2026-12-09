<?php

namespace App\Http\Controllers\Menu;

use App\Http\Controllers\Controller;
use App\Http\Requests\Menu\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAvailabilitySchedule;
use App\Models\ProductModifier;
use App\Services\Menu\RecipeCostingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:available,unavailable,no_recipe'],
        ]);

        $products = Product::query()
            ->with(['category', 'activeRecipe'])
            ->withCount('variants', 'modifiers')
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhere('sku', 'like', "%{$s}%")->orWhere('barcode', $s)))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category_id', $c))
            ->when(($filters['status'] ?? null) === 'available', fn ($q) => $q->where('is_available', true))
            ->when(($filters['status'] ?? null) === 'unavailable', fn ($q) => $q->where('is_available', false))
            ->when(($filters['status'] ?? null) === 'no_recipe', fn ($q) => $q->whereDoesntHave('activeRecipe'))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('menu.products.index', [
            'products' => $products,
            'categories' => Category::orderBy('sort_order')->orderBy('name')->get(),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('menu.products.form', [
            'product' => new Product(['is_available' => true]),
            'categories' => Category::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(['photo', 'remove_photo']);
        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('products', 'public');
        }

        $product = Product::create($data);

        return redirect()->route('menu.products.edit', $product)
            ->with('success', "Menu {$product->name} dibuat. Lengkapi varian, topping, dan resepnya.");
    }

    public function edit(Product $product, RecipeCostingService $costing): View
    {
        $product->load([
            'category', 'variants.activeRecipe', 'modifiers.activeRecipe', 'schedules',
            'activeRecipe.items.ingredient.baseUnit', 'activeRecipe.items.unit',
        ]);

        return view('menu.products.form', [
            'product' => $product,
            'categories' => Category::orderBy('sort_order')->orderBy('name')->get(),
            'recipeCost' => $costing->cost($product->activeRecipe),
            'variantCosts' => $product->variants->mapWithKeys(fn ($v) => [$v->id => $v->activeRecipe ? $costing->cost($v->activeRecipe) : null]),
            'modifierCosts' => $product->modifiers->mapWithKeys(fn ($m) => [$m->id => $m->activeRecipe ? $costing->cost($m->activeRecipe) : null]),
            'days' => ProductAvailabilitySchedule::DAYS,
            'modifierTypes' => ProductModifier::TYPES,
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->safe()->except(['photo', 'remove_photo']);
        $oldPhoto = $product->photo_path;

        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('products', 'public');
        } elseif ($request->boolean('remove_photo')) {
            $data['photo_path'] = null;
        }

        DB::transaction(fn () => $product->update($data));

        if ($oldPhoto && array_key_exists('photo_path', $data) && $oldPhoto !== $data['photo_path']) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return redirect()->route('menu.products.edit', $product)->with('success', "Menu {$product->name} diperbarui.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        // Soft delete: riwayat penjualan dan resep tetap merujuk produk ini.
        $product->update(['is_available' => false]);
        $product->delete();

        return redirect()->route('menu.products.index')->with('success', "Menu {$product->name} dihapus dari daftar jual.");
    }
}
