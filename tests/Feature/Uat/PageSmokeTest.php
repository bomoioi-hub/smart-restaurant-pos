<?php

namespace Tests\Feature\Uat;

use App\Models\AuditLog;
use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Ingredient;
use App\Models\KitchenOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\StockOpname;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Pos\PosTestCase;

/**
 * Uji asap (smoke test) rilis: setiap halaman GET dibuka sebagai Super Admin dengan data
 * yang terisi, dan tidak boleh ada satu pun yang gagal (4xx/5xx); pengalihan (302) diperbolehkan.
 * Halaman baru otomatis ikut teruji karena daftar diambil dari router.
 */
class PageSmokeTest extends PosTestCase
{
    /** Rute yang sengaja dilewati beserta alasannya. */
    private const SKIP = [
        'storage/{path}' => 'berkas statis Laravel',
        'admin/backups/{backup}/download' => 'butuh berkas backup fisik; diuji di BackupTest',
        'ai/insights/{insight}' => 'butuh insight tersimpan; diuji di CloudInsightTest',
        'ai/models/{model}' => 'butuh model terlatih; diuji di ForecastTest',
        'up' => 'health check bawaan',
    ];

    public function test_every_page_renders_without_server_error(): void
    {
        // Layanan AI tidak berjalan saat pengujian: halaman AI harus tetap tampil.
        Http::fake(['*' => Http::response(['detail' => 'down'], 503)]);
        $this->fillSampleData();
        $admin = $this->superAdmin(['username' => 'uji_admin']);

        $checked = [];
        $failures = [];
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || isset(self::SKIP[$route->uri()])) {
                continue;
            }
            if (str_starts_with($route->uri(), '_') || $route->uri() === 'logout') {
                continue;
            }
            $url = $this->resolve($route->uri());
            $status = $this->actingAs($admin)->get('/'.ltrim($url, '/'))->getStatusCode();
            $checked[] = $url;
            if ($status >= 400) { // Super Admin tidak boleh mendapat 403/404, apalagi 5xx.
                $failures[] = "{$status} {$url}";
            }
        }

        $this->assertSame([], $failures, "Halaman yang gagal dibuka:\n".implode("\n", $failures));
        $this->assertGreaterThan(60, count($checked), 'Jumlah halaman yang diuji terlalu sedikit');
    }

    public function test_cashier_gets_forbidden_not_error_on_admin_pages(): void
    {
        $this->fillSampleData();
        foreach (['/admin/users', '/admin/roles', '/admin/settings', '/admin/backups', '/reports/profit-loss', '/purchasing/purchases', '/ai'] as $url) {
            $this->actingAs($this->cashier)->get($url)->assertForbidden();
        }
    }

    private function fillSampleData(): void
    {
        $order = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'order_type' => 'dine_in', 'dining_table_id' => $this->table->id,
            'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 60000]],
        ]))->assertCreated()->json('order');
        $this->assertNotNull($order);

        $owner = $this->superAdmin(['username' => 'pengisi_data']);
        $supplier = Supplier::create(['name' => 'Supplier Uji', 'lead_time_days' => 1, 'is_active' => true]);
        $this->actingAs($owner)->post('/purchasing/purchases', [
            'supplier_id' => $supplier->id, 'order_date' => now()->toDateString(),
            'items' => [['ingredient_id' => $this->beans->id, 'unit_id' => $this->beans->base_unit_id, 'quantity' => '500', 'unit_price' => 260]],
        ])->assertRedirect();
        $this->actingAs($owner)->post('/inventory/opnames', ['count_date' => now()->toDateString()])->assertRedirect();
        $this->actingAs($owner)->post('/customers', ['name' => 'Pelanggan Uji', 'phone' => '0812-0000-1111'])->assertRedirect();
        $this->actingAs($owner)->post('/finance/expenses', [
            'expense_date' => now()->toDateString(), 'expense_category_id' => ExpenseCategory::value('id'),
            'amount' => '50000', 'payment_method' => 'cash', 'description' => 'Listrik',
        ])->assertRedirect();
    }

    private function resolve(string $uri): string
    {
        $map = [
            '{auditLog}' => fn () => AuditLog::value('id'),
            '{role}' => fn () => Role::value('id'),
            '{user}' => fn () => User::value('id'),
            '{customer}' => fn () => Customer::value('id'),
            '{expense}' => fn () => Expense::value('id'),
            '{ingredient}' => fn () => Ingredient::value('id'),
            '{opname}' => fn () => StockOpname::value('id'),
            '{ticket}' => fn () => KitchenOrder::value('id'),
            '{product}' => fn () => Product::value('id'),
            '{type}' => fn () => 'product',
            '{id}' => fn () => $this->latte->id,
            '{recipe}' => fn () => Recipe::where('recipeable_type', 'product')->value('id'),
            '{order}' => fn () => Order::value('id'),
            '{purchase}' => fn () => Purchase::value('id'),
            '{supplier}' => fn () => Supplier::value('id'),
            '{shift}' => fn () => CashierShift::value('id'),
            '{table}' => fn () => DiningTable::value('id'),
        ];
        foreach ($map as $param => $value) {
            if (str_contains($uri, $param)) {
                $resolved = $value();
                $this->assertNotNull($resolved, "Data contoh untuk {$param} tidak tersedia ({$uri})");
                $uri = str_replace($param, (string) $resolved, $uri);
            }
        }
        $this->assertStringNotContainsString('{', $uri, "Parameter rute belum dipetakan: {$uri}");

        return $uri;
    }
}
