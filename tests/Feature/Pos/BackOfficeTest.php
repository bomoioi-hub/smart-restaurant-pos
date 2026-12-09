<?php

namespace Tests\Feature\Pos;

use App\Models\CashierShift;
use App\Models\DiningTable;
use App\Models\ShiftTransaction;
use App\Services\Pos\ShiftService;
use App\Services\SettingService;
use App\Support\PermissionCatalog;
use App\Support\SettingCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class BackOfficeTest extends PosTestCase
{
    private function paidOrder(): array
    {
        return $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 60000]],
        ]))->json('order');
    }

    public function test_pos_page_renders_with_catalog_for_open_shift(): void
    {
        $this->actingAs($this->cashier)->get('/pos')->assertOk()->assertSee('Cafe Latte')->assertSee('window.POS_BOOT', false);
    }

    public function test_receipt_pdf_and_invoice_pdf_are_generated(): void
    {
        $order = $this->paidOrder();

        $pdf = $this->actingAs($this->cashier)->get("/orders/{$order['id']}/receipt.pdf")->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $inv = $this->actingAs($this->cashier)->get("/orders/{$order['id']}/invoice.pdf")->assertOk();
        $this->assertStringStartsWith('%PDF', $inv->getContent());
        $this->assertStringContainsString('invoice-', $inv->headers->get('content-disposition'));
    }

    public function test_thermal_receipt_supports_58_and_80mm(): void
    {
        $order = $this->paidOrder();

        $this->actingAs($this->cashier)->get("/orders/{$order['id']}/receipt?w=80")->assertOk()->assertSee('size: 80mm auto', false);
        $this->actingAs($this->cashier)->get("/orders/{$order['id']}/receipt?w=58&print=1")->assertOk()
            ->assertSee('size: 58mm auto', false)->assertSee('window.print()', false)->assertSee('Kembalian');
    }

    public function test_order_history_and_detail_pages(): void
    {
        $order = $this->paidOrder();

        $this->actingAs($this->manager)->get('/orders')->assertOk()->assertSee($order['order_number']);
        $this->actingAs($this->manager)->get("/orders/{$order['id']}")->assertOk()->assertSee('Proses refund')->assertDontSee('Persetujuan manager');
        $this->actingAs($this->cashier)->get("/orders/{$order['id']}")->assertOk()->assertSee('Persetujuan manager');
    }

    public function test_shift_cash_movements_and_closing_difference(): void
    {
        $shift = app(ShiftService::class)->current($this->cashier);
        $this->paidOrder(); // tunai 56.000

        $this->actingAs($this->cashier)->post("/shifts/{$shift->id}/transactions", ['type' => 'cash_in', 'amount' => '50.000', 'description' => 'Tambah kembalian'])->assertSessionHas('success');
        $this->actingAs($this->cashier)->post("/shifts/{$shift->id}/transactions", ['type' => 'expense', 'amount' => '15000', 'description' => 'Beli es batu'])->assertSessionHas('success');
        $this->actingAs($this->cashier)->post("/shifts/{$shift->id}/transactions", ['type' => 'cash_out', 'amount' => '999999', 'description' => 'Setor'])->assertSessionHas('error');

        // 200.000 + 56.000 + 50.000 − 15.000 = 291.000; dihitung 290.000 → selisih −1.000
        $this->actingAs($this->cashier)->put("/shifts/{$shift->id}/close", ['actual_cash' => '290.000'])->assertRedirect();
        $shift->refresh();
        $this->assertSame(CashierShift::CLOSED, $shift->status);
        $this->assertSame(291000, $shift->expected_cash);
        $this->assertSame(-1000, $shift->cash_difference);
        $this->assertSame(2, ShiftTransaction::count());

        $this->actingAs($this->cashier)->put("/shifts/{$shift->id}/close", ['actual_cash' => '1'])->assertSessionHas('error');
        $this->actingAs($this->cashier)->get('/pos')->assertRedirect('/shifts/create');
    }

    public function test_cashier_cannot_open_two_shifts_or_view_others_shift(): void
    {
        $this->actingAs($this->cashier)->post('/shifts', ['opening_cash' => '100000'])->assertSessionHas('error');

        $other = $this->userWithRole(PermissionCatalog::CASHIER);
        $foreign = app(ShiftService::class)->open($other, 0);
        $this->actingAs($this->cashier)->get("/shifts/{$foreign->id}")->assertForbidden();
        $this->actingAs($this->manager)->get("/shifts/{$foreign->id}")->assertOk();
    }

    public function test_pin_can_be_set_and_is_stored_hashed(): void
    {
        $this->actingAs($this->manager)->put('/password/pin', ['current_password' => 'Password123', 'pin' => '1234', 'pin_confirmation' => '1234'])
            ->assertSessionHasErrors('pin', null, 'pin');
        $this->actingAs($this->manager)->put('/password/pin', ['current_password' => 'salah', 'pin' => '739215', 'pin_confirmation' => '739215'])
            ->assertSessionHasErrors('current_password', null, 'pin');
        $this->actingAs($this->manager)->put('/password/pin', ['current_password' => 'Password123', 'pin' => '739215', 'pin_confirmation' => '739215'])
            ->assertSessionHas('success');

        $hash = $this->manager->fresh()->pin_hash;
        $this->assertNotSame('739215', $hash);
        $this->assertTrue(Hash::check('739215', $hash));
        $this->assertDatabaseHas('audit_logs', ['event' => 'pin.changed']);
    }

    public function test_logo_upload_in_settings(): void
    {
        Storage::fake('public');
        $admin = $this->superAdmin();
        $payload = collect(SettingCatalog::definitions())->map(fn ($d) => is_bool($d['default']) ? ($d['default'] ? '1' : null) : $d['default'])->filter(fn ($v) => $v !== null)->all();

        $this->actingAs($admin)->put('/admin/settings', $payload + ['logo' => UploadedFile::fake()->image('logo.png', 300, 120)])->assertRedirect();
        $path = app(SettingService::class)->get('business_logo');
        Storage::disk('public')->assertExists($path);

        $this->actingAs($admin)->put('/admin/settings', $payload + ['logo' => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('logo');
    }

    public function test_table_management(): void
    {
        $this->actingAs($this->cashier)->post('/tables', ['number' => 'B9', 'capacity' => 6, 'area' => 'Teras'])->assertSessionHas('success');
        $this->actingAs($this->cashier)->post('/tables', ['number' => 'B9', 'capacity' => 2])->assertSessionHasErrors('number');
        $t = DiningTable::where('number', 'B9')->firstOrFail();
        $t->update(['status' => DiningTable::OCCUPIED]);
        $this->actingAs($this->cashier)->delete("/tables/{$t->id}")->assertSessionHas('error');
    }

    /** @return array<string, array{string, string, bool}> */
    public static function phase3Matrix(): array
    {
        $pages = ['/orders' => 'orders.view', '/tables' => 'tables.manage', '/shifts' => ['shifts.manage', 'shifts.view_all']];
        $cases = [];
        foreach (array_keys(PermissionCatalog::roles()) as $role) {
            foreach ($pages as $url => $perm) {
                $allowed = (bool) array_intersect((array) $perm, PermissionCatalog::permissionsFor($role));
                $cases["{$role} {$url}"] = [$role, $url, $allowed];
            }
        }

        return $cases;
    }

    #[DataProvider('phase3Matrix')]
    public function test_phase3_pages_follow_permission_matrix(string $role, string $url, bool $allowed): void
    {
        $this->actingAs($this->userWithRole($role))->get($url)->assertStatus($allowed ? 200 : 403);
    }

    public function test_roles_without_pos_access_cannot_use_pos_api(): void
    {
        $kitchen = $this->userWithRole(PermissionCatalog::KITCHEN);
        $this->actingAs($kitchen)->get('/pos')->assertForbidden();
        $this->actingAs($kitchen)->postJson('/pos/orders', $this->orderPayload())->assertForbidden();
        $this->actingAs($this->userWithRole(PermissionCatalog::OWNER))->postJson('/pos/authorizations', ['action' => 'discount', 'username' => 'x', 'pin' => '1234'])->assertForbidden();
    }
}
