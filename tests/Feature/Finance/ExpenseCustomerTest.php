<?php

namespace Tests\Feature\Finance;

use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Pos\ShiftService;
use App\Support\PermissionCatalog;
use Tests\Feature\Pos\PosTestCase;

class ExpenseCustomerTest extends PosTestCase
{
    private function category(string $name = 'Sewa tempat'): int
    {
        return ExpenseCategory::where('name', $name)->value('id');
    }

    public function test_expense_crud_cancel_and_audit(): void
    {
        $this->actingAs($this->manager)->post('/finance/expenses', [
            'expense_date' => now()->toDateString(), 'expense_category_id' => $this->category(), 'amount' => '3.500.000',
            'payment_method' => 'transfer', 'description' => 'Sewa Desember', 'reference_no' => 'TRF-88',
        ])->assertRedirect('/finance/expenses')->assertSessionHas('success');
        $e = Expense::firstOrFail();
        $this->assertSame(3500000, $e->amount);
        $this->assertMatchesRegularExpression('/^EX-\d{6}-0001$/', $e->expense_number);

        $this->actingAs($this->manager)->put("/finance/expenses/{$e->id}", [
            'expense_date' => now()->toDateString(), 'expense_category_id' => $this->category(), 'amount' => '3000000',
            'payment_method' => 'transfer', 'description' => 'Sewa Desember (koreksi)',
        ])->assertRedirect();
        $this->assertSame(3000000, $e->fresh()->amount);

        // Tanggal masa depan dan nominal nol ditolak.
        $this->actingAs($this->manager)->post('/finance/expenses', [
            'expense_date' => now()->addDay()->toDateString(), 'expense_category_id' => $this->category(), 'amount' => '0',
            'payment_method' => 'cash', 'description' => 'x',
        ])->assertSessionHasErrors(['expense_date', 'amount']);

        $this->actingAs($this->manager)->post("/finance/expenses/{$e->id}/cancel", ['reason' => 'Dobel input'])->assertSessionHas('success');
        $e->refresh();
        $this->assertSame(Expense::CANCELLED, $e->status);
        $this->assertSame($this->manager->id, $e->cancelled_by);
        $this->assertSame(1, Expense::count(), 'Pengeluaran tidak pernah dihapus');
        $this->actingAs($this->manager)->get('/finance/expenses')->assertOk()->assertSee('Dibatalkan')->assertSee('Rp 0');
        foreach (['expense.created', 'expense.updated', 'expense.cancelled'] as $event) {
            $this->assertDatabaseHas('audit_logs', ['event' => $event]);
        }
    }

    public function test_shift_cash_expense_becomes_locked_expense(): void
    {
        $shift = CashierShift::where('user_id', $this->cashier->id)->firstOrFail();
        $this->actingAs($this->cashier)->post("/shifts/{$shift->id}/transactions", [
            'type' => 'expense', 'amount' => '15.000', 'description' => 'Beli es batu', 'expense_category_id' => $this->category('Perlengkapan & kemasan non-resep'),
        ])->assertSessionHas('success');
        // Kas masuk tidak membuat pengeluaran.
        $this->actingAs($this->cashier)->post("/shifts/{$shift->id}/transactions", ['type' => 'cash_in', 'amount' => '5000', 'description' => 'Tambah receh']);

        $e = Expense::firstOrFail();
        $this->assertSame(1, Expense::count());
        $this->assertSame(15000, $e->amount);
        $this->assertSame('cash', $e->payment_method);
        $this->assertTrue($e->fromShift());
        $this->assertSame('Perlengkapan & kemasan non-resep', $e->category->name);
        $this->assertSame(200000 - 15000 + 5000, app(ShiftService::class)->summary($shift)['expected_cash']);

        // Nominal terkunci; kategori boleh dikoreksi; tidak bisa dibatalkan.
        $this->actingAs($this->manager)->put("/finance/expenses/{$e->id}", [
            'expense_category_id' => $this->category('Lain-lain'), 'amount' => '1', 'description' => 'Es batu',
        ])->assertRedirect();
        $e->refresh();
        $this->assertSame(15000, $e->amount);
        $this->assertSame('Lain-lain', $e->category->name);
        $this->actingAs($this->manager)->post("/finance/expenses/{$e->id}/cancel", ['reason' => 'coba'])->assertSessionHas('error');
        $this->assertSame(Expense::RECORDED, $e->fresh()->status);

        // Tanpa kategori → kategori kas kecil.
        $this->actingAs($this->cashier)->post("/shifts/{$shift->id}/transactions", ['type' => 'expense', 'amount' => '2000', 'description' => 'Parkir']);
        $this->assertSame(ExpenseCategory::PETTY_CASH, Expense::latest('id')->first()->category->name);
    }

    public function test_expense_categories(): void
    {
        $this->actingAs($this->manager)->post('/finance/expense-categories', ['name' => 'Langganan musik'])->assertSessionHas('success');
        $cat = ExpenseCategory::where('name', 'Langganan musik')->firstOrFail();
        $this->actingAs($this->manager)->put("/finance/expense-categories/{$cat->id}", ['name' => 'Langganan musik'])->assertSessionHas('success');
        $this->assertFalse($cat->fresh()->is_active);
        // Kategori nonaktif tidak bisa dipakai.
        $this->actingAs($this->manager)->post('/finance/expenses', [
            'expense_date' => now()->toDateString(), 'expense_category_id' => $cat->id, 'amount' => '1000', 'payment_method' => 'cash', 'description' => 'x',
        ])->assertSessionHasErrors('expense_category_id');
        $petty = ExpenseCategory::where('name', ExpenseCategory::PETTY_CASH)->first();
        $this->actingAs($this->manager)->put("/finance/expense-categories/{$petty->id}", ['name' => 'Ganti', 'is_active' => '1'])->assertSessionHas('error');
        $this->actingAs($this->manager)->get('/finance/expense-categories')->assertOk();
    }

    public function test_customer_management_and_history(): void
    {
        $this->actingAs($this->cashier)->post('/customers', ['name' => 'Rina', 'phone' => '0812-1111-2222', 'notes' => 'Susu oat'])->assertRedirect();
        $rina = Customer::where('name', 'Rina')->firstOrFail();

        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'customer_id' => $rina->id, 'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 56000]],
        ]))->assertCreated();
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'customer_id' => $rina->id, 'action' => 'hold',
        ]));

        $this->actingAs($this->cashier)->get("/customers/{$rina->id}")->assertOk()
            ->assertSee('Rp 56.000')->assertSee('Cafe Latte')->assertSee('Susu oat');
        $this->actingAs($this->cashier)->get('/customers?sort=spend&q=0812')->assertOk()->assertSee('Rina');

        // Nomor telepon unik, termasuk pelanggan yang sudah dihapus.
        $this->actingAs($this->cashier)->post('/customers', ['name' => 'Rina 2', 'phone' => '0812-1111-2222'])->assertSessionHasErrors('phone');
        $this->actingAs($this->cashier)->put("/customers/{$rina->id}", ['name' => 'Rina Ayu', 'phone' => '0812-1111-2222'])->assertRedirect();
        $this->actingAs($this->cashier)->delete("/customers/{$rina->id}")->assertRedirect('/customers');
        $this->assertSoftDeleted($rina);
        $this->actingAs($this->cashier)->post('/customers', ['name' => 'Baru', 'phone' => '0812-1111-2222'])->assertSessionHasErrors('phone');
        $this->assertDatabaseHas('orders', ['customer_id' => $rina->id]);

        // Owner hanya melihat; tidak bisa mengubah.
        $owner = $this->userWithRole(PermissionCatalog::OWNER);
        $this->actingAs($owner)->get('/customers')->assertOk();
        $this->actingAs($owner)->post('/customers', ['name' => 'X'])->assertForbidden();
    }
}
