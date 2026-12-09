<?php

namespace Tests\Feature\Pos;

use App\Models\Authorization;
use App\Models\IngredientMovement;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Pos\ShiftService;
use App\Services\SettingService;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\Hash;

class ApprovalVoidRefundTest extends PosTestCase
{
    private function discounted(array $auth = []): array
    {
        return $this->orderPayload(['discount' => ['type' => 'percent', 'value' => '10']] + ($auth ? ['authorization' => $auth] : []));
    }

    public function test_every_discount_needs_manager_approval_for_cashier(): void
    {
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->discounted())
            ->assertStatus(422)->assertJsonPath('message', 'Diskon wajib disetujui manager.');
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'quantity' => 1, 'discount' => ['type' => 'amount', 'value' => '1000']]],
        ]))->assertStatus(422);
        $this->assertSame(0, Order::count());
        $this->assertSame('1000.0000', $this->stockOf($this->beans), 'Penolakan tidak mengurangi stok');

        $auth = $this->approval('discount');
        $res = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->discounted(['id' => $auth['id'], 'token' => $auth['token']]))->assertCreated();

        $order = Order::findOrFail($res->json('order.id'));
        $this->assertSame(5600, $order->discount_amount);
        $this->assertSame(50400, $order->grand_total);
        $this->assertSame($this->manager->id, $order->discountAuthorization->approved_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'authorization.granted']);
    }

    public function test_approval_token_is_single_use_and_bound_to_requester_and_action(): void
    {
        $auth = $this->approval('discount');
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->discounted(['id' => $auth['id'], 'token' => $auth['token']]))->assertCreated();
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->discounted(['id' => $auth['id'], 'token' => $auth['token']]))
            ->assertStatus(422)->assertJsonPath('message', 'Persetujuan tidak valid, sudah dipakai, atau kedaluwarsa. Minta persetujuan ulang.');

        $other = $this->userWithRole(PermissionCatalog::CASHIER);
        app(ShiftService::class)->open($other, 0);
        $fresh = $this->approval('discount');
        $this->actingAs($other)->postJson('/pos/orders', $this->discounted(['id' => $fresh['id'], 'token' => $fresh['token']]))->assertStatus(422);

        $voidAuth = $this->approval('void');
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->discounted(['id' => $voidAuth['id'], 'token' => $voidAuth['token']]))->assertStatus(422);

        $expired = $this->approval('discount');
        Authorization::whereKey($expired['id'])->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->discounted(['id' => $expired['id'], 'token' => $expired['token']]))->assertStatus(422);

        $wrong = $this->approval('discount');
        $this->actingAs($this->cashier)->postJson('/pos/orders', $this->discounted(['id' => $wrong['id'], 'token' => 'palsu']))->assertStatus(422);
    }

    public function test_wrong_pin_unauthorized_approver_and_rate_limit(): void
    {
        // Bekukan jam agar sisa waktu blokir selalu terbaca 60 detik, bukan 59
        // bila detik berganti di tengah pengujian (pernah gagal acak di CI).
        $this->freezeSecond();
        $this->actingAs($this->cashier)->postJson('/pos/authorizations', ['action' => 'discount', 'username' => 'manajer', 'pin' => '000000'])
            ->assertStatus(422)->assertJsonValidationErrors('pin');

        $otherCashier = $this->userWithRole(PermissionCatalog::CASHIER, ['username' => 'kasir2']);
        $otherCashier->forceFill(['pin_hash' => Hash::make('135790')])->save();
        $this->actingAs($this->cashier)->postJson('/pos/authorizations', ['action' => 'discount', 'username' => 'kasir2', 'pin' => '135790'])
            ->assertStatus(422)->assertJsonPath('errors.pin.0', 'Pengguna ini tidak berwenang menyetujui aksi tersebut.');

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($this->cashier)->postJson('/pos/authorizations', ['action' => 'discount', 'username' => 'manajer', 'pin' => '999999']);
        }
        $this->actingAs($this->cashier)->postJson('/pos/authorizations', ['action' => 'discount', 'username' => 'manajer', 'pin' => '482916'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Terlalu banyak percobaan PIN. Coba lagi dalam 60 detik.'])->assertJsonValidationErrors('pin');
        $this->assertDatabaseHas('audit_logs', ['event' => 'authorization.failed']);
    }

    public function test_manager_discount_is_self_approved_and_recorded(): void
    {
        app(ShiftService::class)->open($this->manager, 0);

        $res = $this->actingAs($this->manager)->postJson('/pos/orders', $this->discounted())->assertCreated();

        $this->assertSame($this->manager->id, Order::find($res->json('order.id'))->discountAuthorization->approved_by);
    }

    public function test_void_with_restock_returns_ingredients(): void
    {
        $order = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload())->json('order');
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/void", ['reason' => 'Salah input', 'restock' => true])
            ->assertStatus(422)->assertJsonPath('message', 'Pembatalan transaksi wajib disetujui manager.');

        $auth = $this->approval('void');
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/void", [
            'reason' => 'Salah input', 'restock' => true, 'authorization' => ['id' => $auth['id'], 'token' => $auth['token']],
        ])->assertOk()->assertJsonPath('order.status', 'void');

        $this->assertSame('1000.0000', $this->stockOf($this->beans));
        $this->assertSame('1000.0000', $this->stockOf($this->milk));
        $this->assertSame('250.0000', $this->beans->fresh()->average_cost, 'Pengembalian memakai biaya saat terjual');
        $o = Order::find($order['id']);
        $this->assertSame('Salah input', $o->void_reason);
        $this->assertSame($this->manager->id, $o->voidAuthorization->approved_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'order.void']);
    }

    public function test_void_without_restock_records_waste_and_keeps_stock_consumed(): void
    {
        $order = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload())->json('order');
        $auth = $this->approval('void');

        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/void", [
            'reason' => 'Pelanggan pergi, minuman sudah dibuat', 'restock' => false, 'authorization' => ['id' => $auth['id'], 'token' => $auth['token']],
        ])->assertOk();

        $this->assertSame('964.0000', $this->stockOf($this->beans));
        $this->assertSame(2, IngredientMovement::where('type', 'waste')->count());
    }

    public function test_paid_order_cannot_be_voided(): void
    {
        $order = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 56000]],
        ]))->json('order');
        $auth = $this->approval('void');

        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/void", [
            'reason' => 'x', 'restock' => true, 'authorization' => ['id' => $auth['id'], 'token' => $auth['token']],
        ])->assertStatus(422);
        $this->assertSame(Order::PAID, Order::find($order['id'])->status);
    }

    public function test_partial_then_full_refund_matches_amount_paid_exactly(): void
    {
        // 3 latte dengan diskon 10% + pajak 10% → angka tidak bulat agar alokasi teruji.
        app(SettingService::class)->update(['tax_enabled' => true, 'tax_rate' => '10']);
        $auth = $this->approval('discount');
        $order = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'quantity' => 3], ['product_id' => $this->latte->id, 'quantity' => 1, 'modifier_ids' => [$this->shot->id]]],
            'discount' => ['type' => 'percent', 'value' => '7.5'], 'authorization' => ['id' => $auth['id'], 'token' => $auth['token']],
            'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 200000]],
        ]))->json('order');
        $paid = $order['totals']['paid_total'];
        [$a, $b] = array_column($order['items'], 'id');

        // Manager melakukan refund dari back office tanpa token (berwenang sendiri).
        app(ShiftService::class)->open($this->manager, 0);
        $this->actingAs($this->manager)->post("/orders/{$order['id']}/refund", [
            'quantities' => [$a => 1], 'reason' => 'Rasa tidak sesuai', 'restock' => '0', 'payment_method_id' => $this->cash(),
        ])->assertSessionHas('success');
        $this->assertSame(Order::PARTIALLY_REFUNDED, Order::find($order['id'])->status);

        $this->actingAs($this->manager)->post("/orders/{$order['id']}/refund", [
            'quantities' => [$a => 2, $b => 1], 'reason' => 'Batal semua', 'restock' => '1', 'payment_method_id' => $this->cash(),
        ])->assertSessionHas('success');

        $o = Order::find($order['id']);
        $this->assertSame(Order::REFUNDED, $o->status);
        $this->assertSame($paid, $o->refunded_total, 'Total refund penuh = total dibayar, tanpa selisih pembulatan');
        $this->assertSame($paid, (int) Refund::sum('amount'));
        $this->assertSame($paid, (int) Payment::where('type', 'refund')->sum('amount'));
        // 1 latte tidak dikembalikan (terbuang/dikonsumsi), 2 latte + 1 latte+shot dikembalikan.
        // Terjual 90 g (3×18 + 18+18). Latte pertama tidak dikembalikan; 2 latte (36 g) + latte+shot (36 g) kembali.
        $this->assertSame('982.0000', $this->stockOf($this->beans));

        $this->actingAs($this->manager)->post("/orders/{$order['id']}/refund", [
            'quantities' => [$a => 1], 'reason' => 'lagi', 'restock' => '0', 'payment_method_id' => $this->cash(),
        ])->assertSessionHas('error');
    }

    public function test_cashier_refund_from_back_office_needs_approver_pin(): void
    {
        $this->cashier->role->permissions()->syncWithoutDetaching([]); // kasir memiliki orders.view
        $order = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 56000]],
        ]))->json('order');
        $item = $order['items'][0]['id'];
        $payload = ['quantities' => [$item => 1], 'reason' => 'Tumpah', 'restock' => '0', 'payment_method_id' => $this->cash()];

        $this->actingAs($this->cashier)->post("/orders/{$order['id']}/refund", $payload)->assertSessionHas('error', 'Refund wajib disetujui manager.');
        $this->actingAs($this->cashier)->post("/orders/{$order['id']}/refund", $payload + ['approver_username' => 'manajer', 'approver_pin' => '482916'])
            ->assertSessionHas('success');

        $this->assertSame(28000, Refund::firstOrFail()->amount);
        $summary = app(ShiftService::class)->summary(app(ShiftService::class)->current($this->cashier));
        $this->assertSame(28000, $summary['cash_refunds']);
        $this->assertSame(228000, $summary['expected_cash']);
    }
}
