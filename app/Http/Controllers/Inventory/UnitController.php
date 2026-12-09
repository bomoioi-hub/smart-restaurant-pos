<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\IngredientUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Satuan standar bersifat tetap (seeder). Pengguna hanya dapat menambah
 * satuan kemasan, yang faktornya ditetapkan per bahan.
 */
class UnitController extends Controller
{
    public function index(): View
    {
        return view('inventory.units.index', [
            'units' => IngredientUnit::orderBy('dimension')->orderByRaw('factor_to_base is null')->orderBy('factor_to_base')->orderBy('name')->get(),
            'dimensions' => IngredientUnit::DIMENSIONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['code' => strtolower(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[a-z0-9]+$/', 'unique:ingredient_units,code'],
            'name' => ['required', 'string', 'max:50'],
        ], ['code.regex' => 'Kode satuan hanya huruf kecil dan angka.'], ['code' => 'kode', 'name' => 'nama']);

        IngredientUnit::create($data + ['dimension' => IngredientUnit::PACKAGE, 'factor_to_base' => null, 'is_base' => false]);

        return back()->with('success', "Satuan kemasan {$data['name']} ditambahkan. Atur faktornya di halaman tiap bahan.");
    }
}
