<?php

namespace App\Services\Finance;

use App\Exceptions\PosException;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ShiftTransaction;
use App\Services\AuditLogger;
use App\Services\Pos\DocumentNumberService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan pengeluaran operasional. Pengeluaran tidak pernah dihapus:
 * kesalahan dikoreksi dengan pembatalan beralasan agar jejaknya tetap ada.
 */
class ExpenseService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{expense_date:string, expense_category_id:int, amount:int, payment_method:string, description:string, reference_no?:?string} $data */
    public function record(array $data, int $userId, ?ShiftTransaction $shiftTransaction = null): Expense
    {
        if ((int) $data['amount'] <= 0) {
            throw new PosException('Nominal pengeluaran harus lebih dari nol.');
        }
        $category = ExpenseCategory::findOrFail($data['expense_category_id']);
        if (! $category->is_active) {
            throw new PosException("Kategori {$category->name} sedang nonaktif.");
        }

        return DB::transaction(function () use ($data, $userId, $shiftTransaction) {
            $expense = Expense::create([
                'expense_number' => $this->numbers->next('expense', 'EX', Carbon::parse($data['expense_date'])),
                'expense_date' => $data['expense_date'],
                'expense_category_id' => $data['expense_category_id'],
                'amount' => (int) $data['amount'],
                'payment_method' => $data['payment_method'],
                'description' => $data['description'],
                'reference_no' => $data['reference_no'] ?? null,
                'shift_transaction_id' => $shiftTransaction?->id,
                'status' => Expense::RECORDED,
                'created_by' => $userId,
            ]);
            $this->audit->log('expense.created', $expense, [], [
                'number' => $expense->expense_number, 'amount' => $expense->amount,
                'category' => $expense->expense_category_id, 'from_shift' => $shiftTransaction !== null,
            ], null, $userId);

            return $expense;
        });
    }

    /**
     * Membuat pengeluaran dari transaksi kas shift. Tanggal mengikuti waktu
     * transaksi, metode selalu tunai karena uang keluar dari laci kasir.
     */
    public function recordFromShift(ShiftTransaction $tx, ?int $categoryId, int $userId): Expense
    {
        $categoryId ??= ExpenseCategory::firstOrCreate(['name' => ExpenseCategory::PETTY_CASH], ['is_active' => true])->id;

        return $this->record([
            'expense_date' => ($tx->created_at ?? now())->toDateString(),
            'expense_category_id' => $categoryId,
            'amount' => $tx->amount,
            'payment_method' => 'cash',
            'description' => $tx->description,
        ], $userId, $tx);
    }

    /**
     * Ubah data pengeluaran. Nominal, tanggal, dan metode pengeluaran dari shift
     * dikunci karena sudah masuk perhitungan kas shift; hanya kategori dan
     * keterangan yang boleh diperbaiki.
     */
    public function update(Expense $expense, array $data, int $userId): Expense
    {
        if ($expense->status !== Expense::RECORDED) {
            throw new PosException('Pengeluaran yang dibatalkan tidak dapat diubah.');
        }
        $allowed = $expense->fromShift()
            ? ['expense_category_id', 'description', 'reference_no']
            : ['expense_date', 'expense_category_id', 'amount', 'payment_method', 'description', 'reference_no'];
        $changes = array_intersect_key($data, array_flip($allowed));
        if (isset($changes['amount']) && (int) $changes['amount'] <= 0) {
            throw new PosException('Nominal pengeluaran harus lebih dari nol.');
        }

        $old = $expense->only(array_keys($changes));
        $expense->fill($changes)->save();
        $this->audit->log('expense.updated', $expense, $old, $expense->only(array_keys($changes)), null, $userId);

        return $expense;
    }

    public function cancel(Expense $expense, string $reason, int $userId): Expense
    {
        if ($expense->status !== Expense::RECORDED) {
            throw new PosException('Pengeluaran ini sudah dibatalkan.');
        }
        if ($expense->fromShift()) {
            throw new PosException('Pengeluaran dari kas shift tidak dapat dibatalkan karena uangnya sudah keluar dari laci. Catat koreksi sebagai kas masuk di shift bila perlu.');
        }
        $expense->forceFill([
            'status' => Expense::CANCELLED, 'cancel_reason' => $reason,
            'cancelled_at' => now(), 'cancelled_by' => $userId,
        ])->save();
        $this->audit->log('expense.cancelled', $expense, ['status' => Expense::RECORDED], ['status' => Expense::CANCELLED], $reason, $userId);

        return $expense;
    }
}
