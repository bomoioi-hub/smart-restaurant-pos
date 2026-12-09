<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\CashierShift;
use App\Models\ExpenseCategory;
use App\Models\Payment;
use App\Models\ShiftTransaction;
use App\Services\Pos\ShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShiftController extends Controller
{
    public function __construct(private readonly ShiftService $shifts) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('sales.shifts.index', [
            'current' => $this->shifts->current($user),
            'shifts' => CashierShift::query()->with('user')
                ->when(! $user->hasPermission('shifts.view_all'), fn ($q) => $q->where('user_id', $user->id))
                ->latest('id')->paginate(20),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if ($current = $this->shifts->current($request->user())) {
            return redirect()->route('shifts.show', $current);
        }

        return view('sales.shifts.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['opening_cash' => preg_replace('/[^0-9]/', '', (string) $request->input('opening_cash'))]);
        $data = $request->validate([
            'opening_cash' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'opening_note' => ['nullable', 'string', 'max:255'],
        ], [], ['opening_cash' => 'modal awal']);

        $this->shifts->open($request->user(), (int) $data['opening_cash'], $data['opening_note'] ?? null);

        return redirect()->route('pos.index')->with('success', 'Shift dibuka. Selamat bekerja!');
    }

    public function show(Request $request, CashierShift $shift): View
    {
        $this->authorizeView($request, $shift);

        return view('sales.shifts.show', [
            'shift' => $shift->load('user', 'closer', 'transactions.user'),
            'summary' => $this->shifts->summary($shift),
            'payments' => Payment::query()->where('cashier_shift_id', $shift->id)->with('method')
                ->selectRaw('payment_method_id, type, SUM(amount) as total, COUNT(*) as cnt')->groupBy('payment_method_id', 'type')->get(),
            'types' => ShiftTransaction::TYPES,
            'expenseCategories' => ExpenseCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'isOwner' => $shift->user_id === $request->user()->id,
        ]);
    }

    public function transaction(Request $request, CashierShift $shift): RedirectResponse
    {
        abort_unless($shift->user_id === $request->user()->id, 403);
        $request->merge(['amount' => preg_replace('/[^0-9]/', '', (string) $request->input('amount'))]);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ShiftTransaction::TYPES))],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'description' => ['required', 'string', 'max:255'],
            'expense_category_id' => ['nullable', 'integer', Rule::exists('expense_categories', 'id')->where('is_active', true)],
        ], [], ['type' => 'jenis', 'amount' => 'nominal', 'description' => 'keterangan', 'expense_category_id' => 'kategori pengeluaran']);

        $this->shifts->addTransaction($shift, $data['type'], (int) $data['amount'], $data['description'], $request->user(),
            $data['type'] === ShiftTransaction::EXPENSE ? ($data['expense_category_id'] ?? null) : null);

        return back()->with('success', ShiftTransaction::TYPES[$data['type']].' dicatat.');
    }

    public function close(Request $request, CashierShift $shift): RedirectResponse
    {
        abort_unless($shift->user_id === $request->user()->id || $request->user()->hasPermission('shifts.view_all'), 403);
        $request->merge(['actual_cash' => preg_replace('/[^0-9]/', '', (string) $request->input('actual_cash'))]);
        $data = $request->validate([
            'actual_cash' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'closing_note' => ['nullable', 'string', 'max:255'],
        ], [], ['actual_cash' => 'kas aktual']);

        $closed = $this->shifts->close($shift, (int) $data['actual_cash'], $data['closing_note'] ?? null, $request->user());

        return redirect()->route('shifts.show', $closed)->with('success', 'Shift ditutup. Selisih kas: Rp '.number_format($closed->cash_difference, 0, ',', '.'));
    }

    private function authorizeView(Request $request, CashierShift $shift): void
    {
        abort_unless($shift->user_id === $request->user()->id || $request->user()->hasPermission('shifts.view_all'), 403);
    }
}
