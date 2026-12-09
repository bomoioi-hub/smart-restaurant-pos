<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Finance\ExpenseService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function __construct(private readonly ExpenseService $expenses) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'category_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in([Expense::RECORDED, Expense::CANCELLED])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $filters['from'] ??= now()->startOfMonth()->toDateString();
        $filters['to'] ??= now()->toDateString();

        $query = Expense::query()
            ->whereDate('expense_date', '>=', $filters['from'])->whereDate('expense_date', '<=', $filters['to'])
            ->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('expense_category_id', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('description', 'like', "%{$v}%")->orWhere('expense_number', 'like', "%{$v}%")));

        return view('finance.expenses.index', [
            'expenses' => (clone $query)->with(['category', 'creator'])->latest('expense_date')->latest('id')->paginate(25)->withQueryString(),
            'total' => (int) (clone $query)->where('status', Expense::RECORDED)->sum('amount'),
            'byCategory' => (clone $query)->where('status', Expense::RECORDED)->reorder()
                ->selectRaw('expense_category_id, SUM(amount) as total')->groupBy('expense_category_id')
                ->with('category')->orderByDesc('total')->get(),
            'categories' => ExpenseCategory::orderBy('name')->get(),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('finance.expenses.form', ['expense' => new Expense(['expense_date' => now(), 'payment_method' => 'cash']), 'categories' => $this->activeCategories()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $expense = $this->expenses->record($this->validated($request), $request->user()->id);

        return redirect()->route('finance.expenses.index')->with('success', "Pengeluaran {$expense->expense_number} sebesar ".Money::format($expense->amount).' dicatat.');
    }

    public function edit(Expense $expense): View|RedirectResponse
    {
        if ($expense->status !== Expense::RECORDED) {
            return redirect()->route('finance.expenses.index')->with('error', 'Pengeluaran yang dibatalkan tidak dapat diubah.');
        }

        return view('finance.expenses.form', ['expense' => $expense, 'categories' => $this->activeCategories($expense->expense_category_id)]);
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $this->expenses->update($expense, $this->validated($request, $expense), $request->user()->id);

        return redirect()->route('finance.expenses.index')->with('success', "Pengeluaran {$expense->expense_number} diperbarui.");
    }

    public function cancel(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']], [], ['reason' => 'alasan pembatalan']);
        $this->expenses->cancel($expense, $data['reason'], $request->user()->id);

        return back()->with('success', "Pengeluaran {$expense->expense_number} dibatalkan.");
    }

    private function validated(Request $request, ?Expense $expense = null): array
    {
        $request->merge(['amount' => preg_replace('/[^0-9]/', '', (string) $request->input('amount'))]);
        $locked = $expense?->fromShift();

        return $request->validate([
            'expense_date' => [$locked ? 'nullable' : 'required', 'date', 'before_or_equal:today'],
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')->where('is_active', true)],
            'amount' => [$locked ? 'nullable' : 'required', 'integer', 'min:1', 'max:1000000000000'],
            'payment_method' => [$locked ? 'nullable' : 'required', Rule::in(array_keys(Expense::METHODS))],
            'description' => ['required', 'string', 'max:255'],
            'reference_no' => ['nullable', 'string', 'max:60'],
        ], [], [
            'expense_date' => 'tanggal', 'expense_category_id' => 'kategori', 'amount' => 'nominal',
            'payment_method' => 'metode bayar', 'description' => 'keterangan', 'reference_no' => 'no. bukti',
        ]);
    }

    private function activeCategories(?int $include = null)
    {
        return ExpenseCategory::where('is_active', true)->when($include, fn ($q) => $q->orWhere('id', $include))->orderBy('name')->get();
    }
}
