<?php

namespace Tests\Feature\Purchasing;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Models\Purchase;
use App\Models\PurchaseReceipt;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Support\PermissionCatalog;
use Tests\Feature\FeatureTestCase;

class PurchaseFlowTest extends FeatureTestCase
{
    private User $staff;

    private Supplier $supplier;

    private Ingredient $beans;

    private Ingredient $milk;

    private int $kg;

    private int $l;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = $this->userWithRole(PermissionCatalog::INVENTORY, ['username' => 'gudang']);
        $this->supplier = Supplier::create(['name' => 'CV Kopi Gayo', 'lead_time_days' => 2, 'is_active' => true]);
        $this->beans = Ingredient::factory()->unit('g')->create(['name' => 'Kopi Arabika']);
        $this->milk = Ingredient::factory()->unit('ml')->create(['name' => 'Susu UHT']);
        // Stok awal kopi 1.000 g @ Rp 250/g.
        app(StockService::class)->record($this->beans, IngredientMovement::OPENING, '1000', '250', 'awal');
        $this->kg = IngredientUnit::where('code', 'kg')->value('id');
        $this->l = IngredientUnit::where('code', 'l')->value('id');
    }

    private function poPayload(array $override = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplier->id,
            'order_date' => now()->toDateString(),
            'items' => [
                ['ingredient_id' => $this->beans->id, 'unit_id' => $this->kg, 'quantity' => '2', 'unit_price' => 300000],
                ['ingredient_id' => $this->milk->id, 'unit_id' => $this->l, 'quantity' => '10', 'unit_price' => 18000],
            ],
        ], $override);
    }

    private function orderedPurchase(): Purchase
    {
        $this->actingAs($this->staff)->post('/purchasing/purchases', $this->poPayload())->assertRedirect();
        $po = Purchase::firstOrFail();
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/order")->assertRedirect();

        return $po->fresh('items');
    }

    public function test_full_purchase_cycle_updates_stock_cost_and_payables(): void
    {
        $this->actingAs($this->staff)->post('/purchasing/purchases', $this->poPayload())->assertRedirect();
        $po = Purchase::with('items')->firstOrFail();
        $this->assertSame(Purchase::DRAFT, $po->status);
        $this->assertMatchesRegularExpression('/^PO-\d{6}-0001$/', $po->po_number);
        $this->assertSame(780000, $po->total_amount); // 2×300.000 + 10×18.000
        $this->assertSame('1000.000000', (string) $po->items[0]->factor_to_base);

        // Draft masih bisa diubah.
        $this->actingAs($this->staff)->put("/purchasing/purchases/{$po->id}", $this->poPayload([
            'items' => [['ingredient_id' => $this->beans->id, 'unit_id' => $this->kg, 'quantity' => '2', 'unit_price' => 300000],
                ['ingredient_id' => $this->milk->id, 'unit_id' => $this->l, 'quantity' => '12', 'unit_price' => 18000]],
        ]))->assertRedirect();
        $this->assertSame(816000, $po->fresh()->total_amount);

        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/order")->assertRedirect();
        $this->assertSame(Purchase::ORDERED, $po->fresh()->status);
        // Setelah dipesan, PO terkunci.
        $this->actingAs($this->staff)->put("/purchasing/purchases/{$po->id}", $this->poPayload())->assertSessionHas('error');

        $items = $po->fresh('items')->items;
        // Penerimaan pertama: 1 kg kopi + 12 l susu, langsung divalidasi.
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/receipts", [
            'received_date' => now()->toDateString(), 'delivery_note' => 'SJ-01', 'validate_now' => '1',
            'items' => [
                ['purchase_item_id' => $items[0]->id, 'quantity' => '1', 'expiry_date' => now()->addMonths(6)->toDateString()],
                ['purchase_item_id' => $items[1]->id, 'quantity' => '12', 'expiry_date' => now()->addDays(5)->toDateString()],
            ],
        ])->assertRedirect()->assertSessionHas('success');

        $this->beans->refresh();
        $this->assertSame('2000.0000', (string) $this->beans->current_stock);
        // Rata-rata bergerak: (1000×250 + 1000×300) / 2000 = 275.
        $this->assertSame('275.0000', (string) $this->beans->average_cost);
        $this->assertSame('12000.0000', (string) $this->milk->fresh()->current_stock);
        $this->assertSame('18.0000', (string) $this->milk->fresh()->average_cost);
        $po->refresh();
        $this->assertSame(Purchase::PARTIAL, $po->status);
        $this->assertSame(516000, $po->load('items')->amountDue()); // 300.000 + 216.000

        $receipt = PurchaseReceipt::firstOrFail();
        $this->assertDatabaseHas('ingredient_movements', [
            'ingredient_id' => $this->beans->id, 'type' => IngredientMovement::PURCHASE_RECEIPT,
            'reference_type' => 'purchase_receipt', 'reference_id' => $receipt->id,
        ]);

        // Over-receipt ditolak: sisa kopi 1 kg.
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/receipts", [
            'received_date' => now()->toDateString(),
            'items' => [['purchase_item_id' => $items[0]->id, 'quantity' => '1.5']],
        ])->assertSessionHas('error');

        // Sisa 1 kg diterima → PO lengkap.
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/receipts", [
            'received_date' => now()->toDateString(), 'validate_now' => '1',
            'items' => [['purchase_item_id' => $items[0]->id, 'quantity' => '1']],
        ])->assertRedirect();
        $this->assertSame(Purchase::RECEIVED, $po->fresh()->status);

        // Pembayaran sebagian (format ribuan diterima), lalu kelebihan bayar ditolak.
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/payments", [
            'amount' => '500.000', 'method' => 'transfer', 'paid_date' => now()->toDateString(), 'reference_no' => 'TRF-1',
        ])->assertSessionHas('success');
        $po->refresh();
        $this->assertSame('partial', $po->payment_status);
        $this->assertSame(316000, $po->load('items')->amountDue());
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/payments", [
            'amount' => 400000, 'method' => 'cash', 'paid_date' => now()->toDateString(),
        ])->assertSessionHas('error');

        // Retur 2 liter susu: stok turun 2.000 ml, utang turun 36.000.
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/returns", [
            'return_date' => now()->toDateString(), 'reason' => 'Kemasan bocor',
            'items' => [['purchase_item_id' => $items[1]->id, 'quantity' => '2']],
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('10000.0000', (string) $this->milk->fresh()->current_stock);
        $po->refresh();
        $this->assertSame(36000, $po->returned_amount);
        $this->assertSame(280000, $po->load('items')->amountDue());

        // Retur melebihi yang diterima ditolak.
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/returns", [
            'return_date' => now()->toDateString(), 'reason' => 'x',
            'items' => [['purchase_item_id' => $items[1]->id, 'quantity' => '11']],
        ])->assertSessionHas('error');

        // Pelunasan.
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/payments", [
            'amount' => 280000, 'method' => 'cash', 'paid_date' => now()->toDateString(),
        ])->assertSessionHas('success');
        $this->assertSame('paid', $po->fresh()->payment_status);

        foreach (['purchase.created', 'purchase.ordered', 'purchase_receipt.validated', 'supplier_payment.created', 'purchase_return.created'] as $event) {
            $this->assertDatabaseHas('audit_logs', ['event' => $event]);
        }
    }

    public function test_stock_only_increases_after_receipt_is_validated(): void
    {
        $po = $this->orderedPurchase();
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/receipts", [
            'received_date' => now()->toDateString(),
            'items' => [['purchase_item_id' => $po->items[0]->id, 'quantity' => '2']],
        ])->assertRedirect();

        $receipt = PurchaseReceipt::firstOrFail();
        $this->assertSame(PurchaseReceipt::DRAFT, $receipt->status);
        $this->assertSame('1000.0000', (string) $this->beans->fresh()->current_stock, 'Draft belum menambah stok');

        // Draft yang menunggu juga mengurangi sisa yang boleh diterima.
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/receipts", [
            'received_date' => now()->toDateString(),
            'items' => [['purchase_item_id' => $po->items[0]->id, 'quantity' => '0.5']],
        ])->assertSessionHas('error');

        $this->actingAs($this->staff)->post("/purchasing/receipts/{$receipt->id}/validate")->assertSessionHas('success');
        $this->assertSame('3000.0000', (string) $this->beans->fresh()->current_stock);
        // Validasi kedua ditolak (tidak menambah stok dua kali).
        $this->actingAs($this->staff)->post("/purchasing/receipts/{$receipt->id}/validate")->assertSessionHas('error');
        $this->assertSame('3000.0000', (string) $this->beans->fresh()->current_stock);
    }

    public function test_cancel_rules(): void
    {
        $po = $this->orderedPurchase();
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/receipts", [
            'received_date' => now()->toDateString(), 'validate_now' => '1',
            'items' => [['purchase_item_id' => $po->items[0]->id, 'quantity' => '1']],
        ]);
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/cancel", ['reason' => 'salah'])->assertSessionHas('error');
        $this->assertSame(Purchase::PARTIAL, $po->fresh()->status);

        $this->actingAs($this->staff)->post('/purchasing/purchases', $this->poPayload());
        $second = Purchase::latest('id')->first();
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$second->id}/cancel", ['reason' => 'Supplier tutup'])->assertSessionHas('success');
        $this->assertSame(Purchase::CANCELLED, $second->fresh()->status);
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$second->id}/order")->assertSessionHas('error');
    }

    public function test_validation_rejects_bad_lines(): void
    {
        $this->actingAs($this->staff)->post('/purchasing/purchases', $this->poPayload(['items' => []]))->assertSessionHasErrors('items');
        $this->actingAs($this->staff)->post('/purchasing/purchases', $this->poPayload([
            'items' => [['ingredient_id' => $this->beans->id, 'unit_id' => $this->l, 'quantity' => '1', 'unit_price' => 1000]],
        ]))->assertSessionHas('error'); // liter untuk bahan bersatuan gram ditolak
        $this->actingAs($this->staff)->post('/purchasing/purchases', $this->poPayload([
            'items' => [['ingredient_id' => $this->beans->id, 'unit_id' => $this->kg, 'quantity' => '0', 'unit_price' => 1000]],
        ]))->assertSessionHasErrors('items.0.quantity');
        $this->assertSame(0, Purchase::count());
    }

    public function test_access_control(): void
    {
        $cashier = $this->userWithRole(PermissionCatalog::CASHIER);
        $kitchen = $this->userWithRole(PermissionCatalog::KITCHEN);
        foreach ([$cashier, $kitchen] as $user) {
            $this->actingAs($user)->get('/purchasing/purchases')->assertForbidden();
            $this->actingAs($user)->post('/purchasing/purchases', $this->poPayload())->assertForbidden();
            $this->actingAs($user)->get('/purchasing/payables')->assertForbidden();
        }
        $this->assertSame(0, Purchase::count());
    }

    public function test_pages_render(): void
    {
        $po = $this->orderedPurchase();
        $this->actingAs($this->staff)->post("/purchasing/purchases/{$po->id}/receipts", [
            'received_date' => now()->toDateString(), 'validate_now' => '1',
            'items' => [['purchase_item_id' => $po->items[0]->id, 'quantity' => '1', 'expiry_date' => now()->addDays(3)->toDateString()]],
        ]);
        foreach (['/purchasing/purchases', '/purchasing/purchases/create', "/purchasing/purchases/{$po->id}",
            "/purchasing/purchases/{$po->id}/print", "/purchasing/purchases/{$po->id}/receipts/create",
            "/purchasing/purchases/{$po->id}/returns/create", '/purchasing/payables', '/inventory/expiring'] as $url) {
            $this->actingAs($this->staff)->get($url)->assertOk();
        }
        $this->actingAs($this->staff)->get('/purchasing/purchases')->assertSee($po->po_number);
        $this->actingAs($this->staff)->get('/purchasing/payables')->assertSee('CV Kopi Gayo')->assertSee('300.000');
        $this->actingAs($this->staff)->get('/inventory/expiring')->assertSee('Kopi Arabika');
    }
}
