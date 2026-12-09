<?php

namespace Tests\Feature\Ai;

use App\Models\AiInsight;
use App\Models\AiPredictionLog;
use App\Models\Customer;
use App\Models\IngredientMovement;
use App\Models\Order;
use App\Models\User;
use App\Services\Ai\Cloud\NumberVerifier;
use App\Services\Inventory\StockService;
use App\Services\SettingService;
use App\Support\PermissionCatalog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Pos\PosTestCase;

class CloudInsightTest extends PosTestCase
{
    private const API = 'https://cloud.test';

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = Str::random(40);
        config(['ai.cloud.api_key' => $this->key, 'ai.cloud.base_url' => self::API, 'ai.cloud.model' => 'claude-haiku-5-5', 'ai.cloud.daily_limit' => 2]);
        $this->owner = $this->userWithRole(PermissionCatalog::OWNER);

        app(StockService::class)->record($this->milk, IngredientMovement::ADJUSTMENT_IN, '5000', '20', 'stok uji');

        // Pelanggan dengan data pribadi yang TIDAK boleh pernah terkirim.
        $customer = Customer::create(['name' => 'Rina Rahasia', 'phone' => '0812-9999-0000', 'notes' => 'alergi kacang']);
        foreach ([3, 2, 1, 9] as $daysAgo) {
            $res = $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload([
                'customer_id' => $customer->id, 'payments' => [['payment_method_id' => $this->cash(), 'tendered' => 56000]],
            ]))->assertCreated();
            Order::find($res->json('order.id'))->forceFill(['paid_at' => now()->subDays($daysAgo)->setTime(10, 0)])->save();
        }
    }

    private User $owner;

    private function enableCloud(bool $names = true): void
    {
        app(SettingService::class)->update(['ai_cloud_enabled' => true, 'ai_cloud_send_menu_names' => $names]);
    }

    private function fakeClaude(string $text = 'Pendapatan bersih minggu ini Rp 168.000 dari 3 pesanan, naik 200,0% dibanding minggu lalu. Penjualan Rp 9.999.999 perlu dicek.'): void
    {
        Http::fake([self::API.'/v1/messages' => Http::response([
            'id' => 'msg_x', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5', 'stop_reason' => 'end_turn',
            'content' => [['type' => 'thinking', 'thinking' => 'internal'], ['type' => 'text', 'text' => $text]],
            'usage' => ['input_tokens' => 900, 'output_tokens' => 250],
        ])]);
    }

    public function test_local_insight_is_default_and_needs_no_network(): void
    {
        Http::preventStrayRequests();
        $this->actingAs($this->owner)->post('/ai/insights', ['cloud' => '1'])->assertRedirect('/ai/insights');
        $insight = AiInsight::firstOrFail();
        $this->assertSame('local', $insight->route);
        $this->assertSame('Interpretasi cloud belum diizinkan pemilik.', $insight->fallback_reason);
        // 3 pesanan × 56.000 dalam 7 hari terakhir; 1 pesanan pada minggu sebelumnya.
        $this->assertStringContainsString('Rp 168.000 dari 3 pesanan', $insight->local_text);
        $this->assertStringContainsString('naik 200,0%', $insight->local_text);
        $this->assertSame(168000, $insight->facts['penjualan']['pendapatan_bersih']);
        $this->actingAs($this->owner)->get('/ai/insights')->assertOk()->assertSee('Insight lokal')->assertDontSee('Interpretasi AI (cloud)');
    }

    public function test_cloud_route_sends_only_aggregates_and_flags_unverified_numbers(): void
    {
        $this->enableCloud();
        $this->fakeClaude();
        $this->actingAs($this->owner)->post('/ai/insights', ['cloud' => '1'])->assertSessionHas('success');

        Http::assertSent(function (HttpRequest $req) {
            $this->assertSame($this->key, $req->header('x-api-key')[0]);
            $this->assertSame('2023-06-01', $req->header('anthropic-version')[0]);
            $this->assertSame('claude-haiku-5-5', $req['model']);
            $body = json_encode($req->data());
            foreach (['Rina Rahasia', '0812-9999-0000', 'alergi kacang', 'kasir', $this->cashier->name, 'ORD-'] as $secret) {
                $this->assertStringNotContainsString($secret, $body, "Data pribadi/operasional bocor: {$secret}");
            }
            $this->assertStringContainsString('Cafe Latte', $body);

            return true;
        });

        $insight = AiInsight::firstOrFail();
        $this->assertSame('cloud', $insight->route);
        $this->assertStringNotContainsString('internal', $insight->cloud_text, 'Blok penalaran tidak ditampilkan');
        $this->assertSame(['Rp 9.999.999'], array_map(fn ($n) => 'Rp '.$n, $insight->unverified_numbers));
        $this->assertSame([900, 250], [$insight->input_tokens, $insight->output_tokens]);
        $this->assertDatabaseHas('ai_prediction_logs', ['action' => 'cloud_insight', 'status' => 'success']);
        $this->actingAs($this->owner)->get('/ai/insights')->assertOk()->assertSee('Interpretasi AI (cloud)')->assertSee('Periksa angka ini');

        // Fakta yang sama di hari yang sama tidak dikirim ulang (hemat biaya).
        $this->actingAs($this->owner)->post('/ai/insights', ['cloud' => '1']);
        Http::assertSentCount(1);
        $this->assertSame(1, AiInsight::count());
    }

    public function test_menu_names_can_be_withheld(): void
    {
        $this->enableCloud(names: false);
        $this->fakeClaude('Ringkas.');
        $this->actingAs($this->owner)->post('/ai/insights', ['cloud' => '1']);
        Http::assertSent(fn (HttpRequest $req) => ! str_contains(json_encode($req->data()), 'Cafe Latte') && str_contains(json_encode($req->data()), 'Item 1'));
        $this->assertStringContainsString('Cafe Latte', AiInsight::first()->local_text, 'Insight lokal tetap memakai nama asli');
    }

    public function test_cloud_failures_fall_back_to_local(): void
    {
        $this->enableCloud();
        Http::fake([self::API.'/*' => fn () => throw new ConnectionException('offline')]);
        $this->actingAs($this->owner)->post('/ai/insights', ['cloud' => '1'])->assertSessionHas('error');
        $insight = AiInsight::firstOrFail();
        $this->assertSame('fallback', $insight->route);
        $this->assertNotEmpty($insight->local_text);
        $this->assertStringContainsString('tidak dapat dihubungi', $insight->fallback_reason);

        Http::swap(new Factory);
        Http::fake([self::API.'/*' => Http::response(['error' => ['type' => 'authentication_error']], 401)]);
        $this->actingAs($this->owner)->post('/ai/insights', ['cloud' => '1']);
        $this->assertStringContainsString('API key AI cloud ditolak', AiInsight::latest('id')->first()->fallback_reason);
        $this->assertSame(2, AiPredictionLog::where('action', 'cloud_insight')->where('status', 'failed')->count());
    }

    public function test_daily_limit_and_missing_key(): void
    {
        $this->enableCloud();
        AiInsight::create(['period_start' => now(), 'period_end' => now(), 'facts_hash' => 'a', 'facts' => [], 'local_text' => 'x', 'route' => 'cloud']);
        AiInsight::create(['period_start' => now(), 'period_end' => now(), 'facts_hash' => 'b', 'facts' => [], 'local_text' => 'x', 'route' => 'cloud']);
        Http::fake();
        $this->actingAs($this->owner)->post('/ai/insights', ['cloud' => '1']);
        Http::assertNothingSent();
        $this->assertSame('Batas harian 2 permintaan cloud sudah tercapai.', AiInsight::latest('id')->first()->fallback_reason);

        config(['ai.cloud.api_key' => null]);
        $this->actingAs($this->owner)->get('/ai/insights')->assertSee('API key AI cloud belum diisi di .env.');
    }

    public function test_settings_preview_and_access(): void
    {
        $this->actingAs($this->owner)->put('/ai/insights/settings', ['ai_cloud_enabled' => '1', 'ai_cloud_send_menu_names' => '1'])->assertSessionHas('success');
        $this->assertTrue(app(SettingService::class)->get('ai_cloud_enabled'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'settings.updated']);
        $this->actingAs($this->owner)->get('/ai/insights?preview=1')->assertOk()->assertSee('pendapatan_bersih')->assertDontSee('Rina Rahasia');

        // Manager boleh membaca insight, tetapi tidak membuat, mengubah izin, atau melihat pratinjau data.
        $this->actingAs($this->owner)->post('/ai/insights', ['cloud' => '0']);
        $this->actingAs($this->manager)->get('/ai/insights?preview=1')->assertOk()->assertDontSee('pendapatan_bersih')->assertDontSee('Buat dengan AI cloud');
        $this->actingAs($this->manager)->get('/ai/insights/'.AiInsight::first()->id)->assertOk();
        $this->actingAs($this->manager)->post('/ai/insights')->assertForbidden();
        $this->actingAs($this->manager)->put('/ai/insights/settings', ['ai_cloud_enabled' => '1'])->assertForbidden();
        $this->actingAs($this->cashier)->get('/ai/insights')->assertForbidden();
    }

    public function test_number_verifier(): void
    {
        $v = new NumberVerifier;
        $facts = ['a' => 1234567, 'b' => 12.5, 'c' => -3.2, 'd' => 45];
        $this->assertSame([], $v->unverified('Pendapatan Rp 1.234.567 (sekitar Rp 1,2 juta), naik 12,5%, margin turun 3,2%, 45 porsi, tanggal 7 dan tahun 2026.', $facts));
        $this->assertSame(['Rp 5.000.000' => true], array_fill_keys(array_map(fn ($n) => 'Rp '.$n, $v->unverified('Laba Rp 5.000.000.', $facts)), true));
        $this->assertSame(['40%'], $v->unverified('Naik 40%.', $facts));
    }
}
