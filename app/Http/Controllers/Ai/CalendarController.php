<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\Promotion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Hari libur dan periode promosi sebagai informasi tambahan untuk prakiraan. */
class CalendarController extends Controller
{
    public function index(): View
    {
        return view('ai.calendar', [
            'holidays' => Holiday::orderByDesc('date')->limit(200)->get(),
            'promotions' => Promotion::orderByDesc('start_date')->limit(100)->get(),
        ]);
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'date')],
            'name' => ['required', 'string', 'max:100'],
        ], [], ['date' => 'tanggal', 'name' => 'nama']);
        Holiday::create($data);

        return back()->with('success', 'Hari libur ditambahkan.');
    }

    public function destroyHoliday(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('success', 'Hari libur dihapus.');
    }

    public function storePromotion(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], ['name' => 'nama promo', 'start_date' => 'tanggal mulai', 'end_date' => 'tanggal selesai']);
        Promotion::create($data);

        return back()->with('success', 'Promo ditambahkan.');
    }

    public function destroyPromotion(Promotion $promotion): RedirectResponse
    {
        $promotion->delete();

        return back()->with('success', 'Promo dihapus.');
    }
}
