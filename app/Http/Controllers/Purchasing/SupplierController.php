<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        $q = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? null;

        return view('purchasing.suppliers.index', [
            'suppliers' => Supplier::withCount('ingredients')
                ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")))
                ->orderBy('name')->paginate(20)->withQueryString(),
            'q' => $q,
        ]);
    }

    public function create(): View
    {
        return view('purchasing.suppliers.form', ['supplier' => new Supplier(['is_active' => true, 'lead_time_days' => 1])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = Supplier::create($this->validated($request));

        return redirect()->route('purchasing.suppliers.index')->with('success', "Supplier {$supplier->name} ditambahkan.");
    }

    public function edit(Supplier $supplier): View
    {
        return view('purchasing.suppliers.form', ['supplier' => $supplier]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validated($request));

        return redirect()->route('purchasing.suppliers.index')->with('success', "Supplier {$supplier->name} diperbarui.");
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $supplier->update(['is_active' => false]);
        $supplier->delete();

        return redirect()->route('purchasing.suppliers.index')->with('success', "Supplier {$supplier->name} dihapus. Riwayatnya tetap tersimpan.");
    }

    private function validated(Request $request): array
    {
        $request->merge(['is_active' => $request->boolean('is_active')]);

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s-]+$/'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'lead_time_days' => ['required', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ], ['phone.regex' => 'Nomor telepon hanya boleh angka, spasi, +, -, dan tanda kurung.'],
            ['name' => 'nama supplier', 'contact_person' => 'kontak', 'phone' => 'telepon', 'lead_time_days' => 'lead time']);
    }
}
