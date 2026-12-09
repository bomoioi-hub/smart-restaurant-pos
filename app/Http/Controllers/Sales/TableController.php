<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\DiningTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Daftar meja dasar. Status lanjutan, pindah, dan gabung meja dibangun di Phase 4. */
class TableController extends Controller
{
    public function index(): View
    {
        return view('sales.tables.index', ['tables' => DiningTable::orderBy('number')->get(), 'statuses' => DiningTable::STATUSES]);
    }

    public function store(Request $request): RedirectResponse
    {
        DiningTable::create($this->validated($request));

        return back()->with('success', 'Meja ditambahkan.');
    }

    public function update(Request $request, DiningTable $table): RedirectResponse
    {
        $table->update($this->validated($request, $table));

        return back()->with('success', "Meja {$table->number} diperbarui.");
    }

    public function destroy(DiningTable $table): RedirectResponse
    {
        if ($table->status === DiningTable::OCCUPIED) {
            return back()->with('error', "Meja {$table->number} sedang terisi.");
        }
        $table->update(['is_active' => false]);
        $table->delete();

        return back()->with('success', "Meja {$table->number} dihapus.");
    }

    private function validated(Request $request, ?DiningTable $table = null): array
    {
        $request->merge(['is_active' => $request->has('is_active') ? $request->boolean('is_active') : true]);

        return $request->validate([
            'number' => ['required', 'string', 'max:20', Rule::unique('dining_tables', 'number')->ignore($table?->id)->whereNull('deleted_at')],
            'area' => ['nullable', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'is_active' => ['boolean'],
        ], [], ['number' => 'nomor meja', 'capacity' => 'kapasitas']);
    }
}
