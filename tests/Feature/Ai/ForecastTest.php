<?php

namespace Tests\Feature\Ai;

use App\Models\AiModel;
use App\Models\AiPredictionLog;
use App\Models\Holiday;
use App\Models\Order;
use App\Models\Promotion;
use App\Services\Ai\ForecastDataService;
use App\Services\Ai\StockNeedsService;
use App\Services\SettingService;
use App\Support\PermissionCatalog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Pos\PosTestCase;

class ForecastTest extends PosTestCase
{
    private const URL = 'http://ai.test';

    /** Kunci acak per test agar tidak ada string mirip rahasia di repositori. */
    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = Str::random(40);
        config(['ai.enabled' => true, 'ai.url' => self::URL, 'ai.key' => $this->key]);
    }

    /** Http::fake menumpuk aturan; ganti dengan factory baru agar skenario berikutnya bersih. */
    private function resetHttp(): void
    {
        Http::swap(new Factory);
    }

    /** Buat pesanan lunas lalu geser tanggal lunasnya ke $daysAgo hari lalu. */
    private function paidOrderDaysAgo(int $daysAgo, int $qty = 1): Order
    {
        $res = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
            'items' => [['product_id' => $this->latte->id, 'quantity' => $qty]],
            'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 28000 * $qty * 2]],
        ]))->assertCreated();
        $order = Order::findOrFail($res->json('order.id'));
        $order->forceFill(['paid_at' => now()->subDays($daysAgo)->setTime(12, 0)])->save();

        return $order;
    }

    private function engineResult(string $status = 'ok', int $days = 7): array
    {
        $rows = [];
        for ($i = 1; $i <= $days; $i++) {
            $rows[] = ['date' => now()->addDays($i - 1)->toDateString(), 'yhat' => 2.0, 'lower' => 1.0, 'upper' => 3.0];
        }

        return [
            'status' => $status, 'message' => 'uji', 'n_days' => 30, 'chosen_model' => 'seasonal_naive_7', 'model_kind' => 'baseline',
            'forecast' => $status === 'insufficient' ? [] : $rows,
            'metrics' => ['naive' => ['mae' => 2.0, 'rmse' => 2.5, 'wape' => 0.3, 'bias' => 0.1, 'kind' => 'baseline'],
                'seasonal_naive_7' => ['mae' => 1.0, 'rmse' => 1.2, 'wape' => 0.15, 'bias' => -0.1, 'kind' => 'baseline']],
            'folds' => 2, 'skill_vs_seasonal_naive' => 0.0,
            'interval' => ['level' => 0.8, 'n_residuals' => 35, 'holdout_coverage' => 0.71, 'holdout_size' => 7],
            'notes' => ['Data 30 hari: hanya baseline yang diuji.'],
        ];
    }

    public function test_series_are_aggregated_without_tax_and_exclude_today(): void
    {
        app(SettingService::class)->update(['tax_enabled' => true, 'tax_rate' => '10']);
        $this->paidOrderDaysAgo(3, 2);      // 56.000 + pajak
        $this->paidOrderDaysAgo(1);         // 28.000 + pajak
        $this->paidOrderDaysAgo(0);         // hari ini: tidak boleh ikut

        $data = app(ForecastDataService::class);
        $revenue = $data->revenueSeries();
        $this->assertSame([
            ['date' => now()->subDays(3)->toDateString(), 'value' => 56000.0],
            ['date' => now()->subDays(2)->toDateString(), 'value' => 0.0],
            ['date' => now()->subDays(1)->toDateString(), 'value' => 28000.0],
        ], $revenue);
        $this->assertSame([$this->latte->id], $data->topProductIds());
        $this->assertSame([2.0, 0.0, 1.0], array_column($data->productSeries($this->latte->id), 'value'));
    }

    public function test_training_stores_registry_metrics_and_forecasts_and_sends_only_aggregates(): void
    {
        $this->paidOrderDaysAgo(2);
        Holiday::create(['date' => now()->addDays(2)->toDateString(), 'name' => 'Libur']);
        Promotion::create(['name' => 'Promo', 'start_date' => now()->subDays(1)->toDateString(), 'end_date' => now()->addDay()->toDateString()]);
        Http::fake([self::URL.'/v1/forecast' => Http::response([
            'engine_version' => '0.7.0', 'horizon' => 7,
            'results' => ['revenue' => $this->engineResult(), 'product:'.$this->latte->id => $this->engineResult('limited')],
        ])]);

        $owner = $this->userWithRole(PermissionCatalog::OWNER);
        $this->actingAs($owner)->post('/ai/train')->assertSessionHas('success');

        Http::assertSent(function (HttpRequest $req) {
            $body = $req->data();
            $this->assertSame($this->key, $req->header('X-API-Key')[0]);
            $this->assertSame(['horizon', 'series', 'holidays', 'promo_days'], array_keys($body));
            foreach ($body['series'] as $s) {
                $this->assertSame(['key', 'points'], array_keys($s));
                foreach ($s['points'] as $p) {
                    $this->assertSame(['date', 'value'], array_keys($p), 'Hanya tanggal dan angka yang dikirim');
                }
            }
            $this->assertContains(now()->addDays(2)->toDateString(), $body['holidays']);
            $this->assertCount(3, $body['promo_days']);

            return true;
        });

        $revenue = AiModel::where('target', 'revenue')->where('is_active', true)->firstOrFail();
        $this->assertSame('seasonal_naive_7', $revenue->algorithm);
        $this->assertSame('0.150000', (string) $revenue->wape);
        $this->assertCount(2, $revenue->metrics);
        $this->assertCount(7, $revenue->forecasts);
        $this->assertSame(0.71, $revenue->interval['holdout_coverage']);
        $this->assertSame($owner->id, $revenue->trained_by);
        $this->assertDatabaseHas('ai_prediction_logs', ['action' => 'train', 'status' => 'success', 'series_count' => 2]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'ai.trained']);

        // Pelatihan ulang menonaktifkan model lama tetapi menyimpannya di registri.
        $this->actingAs($owner)->post('/ai/train')->assertSessionHas('success');
        $this->assertSame(2, AiModel::where('target', 'revenue')->count());
        $this->assertSame(1, AiModel::where('target', 'revenue')->where('is_active', true)->count());

        $this->actingAs($owner)->get('/ai')->assertOk()->assertSee('15,0%')->assertSee('Seasonal naive')->assertSee('Cafe Latte');
        $this->actingAs($owner)->get('/ai/models/'.$revenue->id)->assertOk()->assertSee('Naive (nilai hari terakhir)');
    }

    public function test_engine_failures_keep_previous_model_and_are_logged(): void
    {
        $this->paidOrderDaysAgo(2);
        $owner = $this->userWithRole(PermissionCatalog::OWNER);
        Http::fake([self::URL.'/v1/forecast' => Http::response(['engine_version' => '0.7.0', 'results' => ['revenue' => $this->engineResult()]])]);
        $this->actingAs($owner)->post('/ai/train');
        $active = AiModel::where('is_active', true)->pluck('id');

        $this->resetHttp();
        Http::fake([self::URL.'/*' => fn () => throw new ConnectionException('down')]);
        $this->actingAs($owner)->post('/ai/train')->assertSessionHas('error', 'Layanan AI tidak dapat dihubungi. Pastikan ai-engine sudah dijalankan.');
        $this->assertEquals($active, AiModel::where('is_active', true)->pluck('id'));
        $this->assertSame(1, AiPredictionLog::where('status', 'failed')->count());
        $this->actingAs($owner)->get('/ai')->assertOk()->assertSee('Tidak terhubung');

        $this->resetHttp();
        Http::fake([self::URL.'/*' => Http::response(['detail' => 'API key tidak valid.'], 401)]);
        $this->actingAs($owner)->post('/ai/train')->assertSessionHas('error', 'Kunci API layanan AI tidak cocok. Samakan AI_ENGINE_KEY dengan AI_ENGINE_API_KEY.');

        config(['ai.key' => null]);
        $this->actingAs($owner)->post('/ai/train')->assertSessionHas('error');
        $this->actingAs($owner)->get('/ai')->assertSee('Belum dikonfigurasi');
    }

    public function test_insufficient_data_is_reported_honestly(): void
    {
        $this->paidOrderDaysAgo(2);
        Http::fake([self::URL.'/v1/forecast' => Http::response(['engine_version' => '0.7.0', 'results' => [
            'revenue' => ['status' => 'insufficient', 'message' => 'Data baru 2 hari; prakiraan membutuhkan minimal 28 hari.', 'n_days' => 2,
                'forecast' => [], 'metrics' => [], 'folds' => 0, 'notes' => []],
        ]])]);
        $owner = $this->userWithRole(PermissionCatalog::OWNER);
        $this->actingAs($owner)->post('/ai/train')->assertSessionHas('success');
        $this->actingAs($owner)->get('/ai')->assertOk()->assertSee('Data baru 2 hari')->assertSee('Akurasi belum dapat diukur')->assertDontSee('revChart');
    }

    public function test_no_sales_means_no_request(): void
    {
        Http::fake();
        $owner = $this->userWithRole(PermissionCatalog::OWNER);
        $this->actingAs($owner)->post('/ai/train')->assertSessionHas('error', 'Belum ada penjualan lunas yang bisa dipakai untuk prakiraan.');
        Http::assertNothingSent();
    }

    public function test_stock_needs_from_product_forecast_times_recipe(): void
    {
        $model = AiModel::create(['run_id' => 'x', 'target' => 'product:'.$this->latte->id, 'product_id' => $this->latte->id, 'status' => 'ok',
            'horizon' => 7, 'is_active' => true, 'trained_at' => now()]);
        foreach (range(0, 6) as $i) {
            $model->forecasts()->create(['forecast_date' => now()->addDays($i)->toDateString(), 'yhat' => '10']);
        }
        // 70 porsi × 18 g kopi = 1.260 g (stok 1.000 g); 70 × 150 ml susu = 10.500 ml (stok 1.000 ml).
        $rows = collect(app(StockNeedsService::class)->compute()['rows'])->keyBy(fn ($r) => $r['ingredient']->name);
        $this->assertSame('1260.0000', (string) $rows['Kopi']['needed']);
        $this->assertSame('260.0000', (string) $rows['Kopi']['shortfall']);
        $this->assertSame(5.5, $rows['Kopi']['days_of_cover']);
        $this->assertSame('10500.0000', (string) $rows['Susu']['needed']);
        $this->assertSame(0.6, $rows['Susu']['days_of_cover']);
        $this->assertSame('Susu', array_key_first($rows->all()), 'Bahan paling kritis tampil pertama');
    }

    public function test_access_control_and_pos_never_calls_ai(): void
    {
        Http::preventStrayRequests();
        $this->paidOrderDaysAgo(0); // transaksi kasir berjalan tanpa memanggil layanan AI

        $this->actingAs($this->cashier)->get('/ai')->assertForbidden();
        Http::fake([self::URL.'/health' => Http::response(['status' => 'ok', 'version' => '0.7.0', 'xgboost' => true])]);
        $this->actingAs($this->manager)->get('/ai')->assertOk()->assertDontSee('Latih ulang');
        $this->actingAs($this->manager)->post('/ai/train')->assertForbidden();
        $this->actingAs($this->manager)->get('/ai/calendar')->assertForbidden();
    }

    public function test_calendar_management(): void
    {
        $owner = $this->userWithRole(PermissionCatalog::OWNER);
        $this->actingAs($owner)->post('/ai/holidays', ['date' => '2026-12-25', 'name' => 'Natal'])->assertSessionHas('success');
        $this->actingAs($owner)->post('/ai/holidays', ['date' => '2026-12-25', 'name' => 'Dobel'])->assertSessionHasErrors('date');
        $this->actingAs($owner)->post('/ai/promotions', ['name' => 'Akhir tahun', 'start_date' => '2026-12-28', 'end_date' => '2026-12-27'])->assertSessionHasErrors('end_date');
        $this->actingAs($owner)->post('/ai/promotions', ['name' => 'Akhir tahun', 'start_date' => '2026-12-27', 'end_date' => '2026-12-31'])->assertSessionHas('success');
        $this->actingAs($owner)->get('/ai/calendar')->assertOk()->assertSee('Natal')->assertSee('Akhir tahun');
        $cal = app(ForecastDataService::class)->calendar(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-29'));
        $this->assertSame(['2026-12-25'], $cal['holidays']);
        $this->assertSame(['2026-12-27', '2026-12-28', '2026-12-29'], $cal['promo_days']);
        $this->actingAs($owner)->delete('/ai/holidays/'.Holiday::first()->id)->assertSessionHas('success');
        $this->assertSame(0, Holiday::count());
    }
}
