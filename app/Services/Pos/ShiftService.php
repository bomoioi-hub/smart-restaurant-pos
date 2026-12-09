<?php

namespace App\Services\Pos;

use App\Exceptions\PosException;
use App\Models\CashierShift;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ShiftTransaction;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Finance\ExpenseService;
use Illuminate\Support\Facades\DB;

/**
 * Shift kasir. Kas yang diharapkan saat tutup shift:
 *   modal awal + penjualan tunai − refund tunai + kas masuk − kas keluar − pengeluaran kas
 * Penjualan tunai dihitung dari nilai yang dibebankan (bukan uang diterima),
 * sehingga kembalian tidak ikut terhitung.
 */
class ShiftService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function current(User $user): ?CashierShift
    {
        return CashierShift::query()->where('user_id', $user->id)->where('status', CashierShift::OPEN)->latest('id')->first();
    }

    public function requireOpen(User $user): CashierShift
    {
        return $this->current($user) ?? throw new PosException('Buka shift kasir terlebih dahulu.');
    }

    public function open(User $user, int $openingCash, ?string $note = null): CashierShift
    {
        return DB::transaction(function () use ($user, $openingCash, $note) {
            // Kunci baris pengguna agar dua permintaan bersamaan tidak membuka dua shift.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            if ($this->current($user)) {
                throw new PosException('Anda masih memiliki shift yang terbuka.');
            }
            $shift = CashierShift::create([
                'user_id' => $user->id, 'status' => CashierShift::OPEN, 'opened_at' => now(),
                'opening_cash' => $openingCash, 'opening_note' => $note,
            ]);
            $this->audit->log('shift.opened', $shift, [], ['opening_cash' => $openingCash], 'Buka shift');

            return $shift;
        });
    }

    public function addTransaction(CashierShift $shift, string $type, int $amount, string $description, User $user, ?int $expenseCategoryId = null): ShiftTransaction
    {
        if (! $shift->isOpen()) {
            throw new PosException('Shift sudah ditutup.');
        }
        if (! array_key_exists($type, ShiftTransaction::TYPES) || $amount <= 0) {
            throw new PosException('Transaksi kas tidak valid.');
        }
        if ($type !== ShiftTransaction::CASH_IN && $amount > $this->summary($shift)['expected_cash']) {
            throw new PosException('Kas di laci tidak cukup untuk pengeluaran ini.');
        }

        return DB::transaction(function () use ($shift, $type, $amount, $description, $user, $expenseCategoryId) {
            $tx = $shift->transactions()->create(['type' => $type, 'amount' => $amount, 'description' => $description, 'user_id' => $user->id]);
            $this->audit->log('shift.'.$type, $shift, [], ['amount' => $amount, 'description' => $description], ShiftTransaction::TYPES[$type]);

            // Pengeluaran kas di shift juga dicatat sebagai pengeluaran operasional (Phase 6).
            if ($type === ShiftTransaction::EXPENSE) {
                app(ExpenseService::class)->recordFromShift($tx->fresh(), $expenseCategoryId, $user->id);
            }

            return $tx;
        });
    }

    /** @return array<string, int> */
    public function summary(CashierShift $shift): array
    {
        $payments = Payment::query()->where('cashier_shift_id', $shift->id)
            ->join('payment_methods', 'payment_methods.id', '=', 'payments.payment_method_id')
            ->selectRaw('payments.type, payment_methods.is_cash, SUM(payments.amount) as total, COUNT(*) as cnt')
            ->groupBy('payments.type', 'payment_methods.is_cash')->get();
        $sum = fn (string $type, bool $cash) => (int) ($payments->first(fn ($r) => $r->type === $type && (bool) $r->is_cash === $cash)?->total ?? 0);
        $tx = $shift->transactions()->selectRaw('type, SUM(amount) as total')->groupBy('type')->pluck('total', 'type');

        $data = [
            'opening_cash' => $shift->opening_cash,
            'cash_sales' => $sum(Payment::PAYMENT, true),
            'non_cash_sales' => $sum(Payment::PAYMENT, false),
            'cash_refunds' => $sum(Payment::REFUND, true),
            'non_cash_refunds' => $sum(Payment::REFUND, false),
            'cash_in' => (int) ($tx[ShiftTransaction::CASH_IN] ?? 0),
            'cash_out' => (int) ($tx[ShiftTransaction::CASH_OUT] ?? 0),
            'expense' => (int) ($tx[ShiftTransaction::EXPENSE] ?? 0),
            'orders_paid' => Order::query()->where('cashier_shift_id', $shift->id)->whereNotNull('paid_at')->count(),
            'orders_open' => Order::query()->where('cashier_shift_id', $shift->id)->whereIn('status', [Order::HELD, Order::OPEN])->count(),
        ];
        $data['expected_cash'] = $data['opening_cash'] + $data['cash_sales'] - $data['cash_refunds']
            + $data['cash_in'] - $data['cash_out'] - $data['expense'];

        return $data;
    }

    public function close(CashierShift $shift, int $actualCash, ?string $note, User $by): CashierShift
    {
        return DB::transaction(function () use ($shift, $actualCash, $note, $by) {
            $locked = CashierShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw new PosException('Shift sudah ditutup.');
            }
            $expected = $this->summary($locked)['expected_cash'];
            $locked->update([
                'status' => CashierShift::CLOSED, 'closed_at' => now(), 'closed_by' => $by->id,
                'expected_cash' => $expected, 'actual_cash' => $actualCash,
                'cash_difference' => $actualCash - $expected, 'closing_note' => $note,
            ]);
            $this->audit->log('shift.closed', $locked, [], [
                'expected_cash' => $expected, 'actual_cash' => $actualCash, 'difference' => $actualCash - $expected,
            ], 'Tutup shift');

            return $locked;
        });
    }
}
