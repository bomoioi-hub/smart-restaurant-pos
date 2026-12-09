<?php

namespace App\Services\Ai;

use App\Exceptions\AiEngineException;
use App\Models\AiModel;
use App\Models\AiPredictionLog;
use App\Services\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Melatih ulang prakiraan: kirim data agregat ke layanan AI, lalu simpan model
 * terpilih, galat backtest setiap kandidat, dan hasil prakiraan ke registri.
 *
 * Bila layanan AI gagal, model aktif sebelumnya tetap dipakai dan tidak ada data
 * yang berubah.
 */
class ForecastService
{
    public function __construct(
        private readonly AiEngineClient $engine,
        private readonly ForecastDataService $data,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{run_id:string, models:int, statuses:array<string,int>} */
    public function train(?int $userId = null): array
    {
        $end = $this->data->lastCompleteDay();
        $horizon = (int) config('ai.horizon');
        $series = [];
        $revenue = $this->data->revenueSeries($end);
        if ($revenue !== []) {
            $series[] = ['key' => 'revenue', 'points' => $revenue];
        }
        foreach ($this->data->topProductIds($end) as $productId) {
            $points = $this->data->productSeries($productId, $end);
            if ($points !== []) {
                $series[] = ['key' => 'product:'.$productId, 'points' => $points];
            }
        }
        if ($series === []) {
            throw new AiEngineException('Belum ada penjualan lunas yang bisa dipakai untuk prakiraan.');
        }

        $start = Carbon::parse($series[0]['points'][0]['date']);
        $calendar = $this->data->calendar($start, $end->copy()->addDays($horizon));
        $started = microtime(true);
        try {
            $response = $this->engine->forecast(['horizon' => $horizon, 'series' => $series] + $calendar);
        } catch (AiEngineException $e) {
            $this->log('train', 'failed', $started, count($series), $e->getMessage(), $userId);
            throw $e;
        }

        $runId = (string) Str::uuid();
        $statuses = [];
        DB::transaction(function () use ($response, $series, $horizon, $runId, $userId, &$statuses) {
            foreach ($series as $s) {
                $result = $response['results'][$s['key']] ?? null;
                if (! is_array($result)) {
                    continue;
                }
                $statuses[$result['status']] = ($statuses[$result['status']] ?? 0) + 1;
                $this->store($s, $result, $horizon, $runId, (string) ($response['engine_version'] ?? ''), $userId);
            }
        });
        $this->log('train', 'success', $started, count($series), null, $userId);
        $this->audit->log('ai.trained', null, [], ['run_id' => $runId, 'series' => count($series), 'statuses' => $statuses], null, $userId);

        return ['run_id' => $runId, 'models' => array_sum($statuses), 'statuses' => $statuses];
    }

    private function store(array $series, array $result, int $horizon, string $runId, string $engineVersion, ?int $userId): void
    {
        $key = $series['key'];
        $chosen = $result['chosen_model'] ?? null;
        $chosenMetrics = $chosen ? ($result['metrics'][$chosen] ?? []) : [];

        AiModel::where('target', $key)->where('is_active', true)->update(['is_active' => false]);
        $model = AiModel::create([
            'run_id' => $runId,
            'target' => $key,
            'product_id' => str_starts_with($key, 'product:') ? (int) substr($key, 8) : null,
            'status' => $result['status'],
            'algorithm' => $chosen,
            'algorithm_kind' => $result['model_kind'] ?? null,
            'engine_version' => $engineVersion,
            'horizon' => $horizon,
            'data_start' => $series['points'][0]['date'],
            'data_end' => end($series['points'])['date'],
            'n_days' => (int) ($result['n_days'] ?? 0),
            'folds' => (int) ($result['folds'] ?? 0),
            'wape' => $chosenMetrics['wape'] ?? null,
            'mae' => $chosenMetrics['mae'] ?? null,
            'skill_vs_seasonal_naive' => $result['skill_vs_seasonal_naive'] ?? null,
            'interval' => $result['interval'] ?? null,
            'message' => Str::limit((string) ($result['message'] ?? ''), 250),
            'notes' => $result['notes'] ?? [],
            'is_active' => true,
            'trained_by' => $userId,
            'trained_at' => now(),
        ]);
        foreach ($result['metrics'] ?? [] as $candidate => $m) {
            $model->metrics()->create([
                'candidate' => $candidate, 'kind' => $m['kind'] ?? 'baseline',
                'mae' => $m['mae'] ?? null, 'rmse' => $m['rmse'] ?? null, 'wape' => $m['wape'] ?? null, 'bias' => $m['bias'] ?? null,
            ]);
        }
        foreach ($result['forecast'] ?? [] as $row) {
            $model->forecasts()->create([
                'forecast_date' => $row['date'], 'yhat' => $row['yhat'],
                'lower' => $row['lower'] ?? null, 'upper' => $row['upper'] ?? null,
            ]);
        }
    }

    private function log(string $action, string $status, float $started, int $count, ?string $error, ?int $userId): void
    {
        AiPredictionLog::create([
            'action' => $action, 'status' => $status, 'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            'series_count' => $count, 'error' => $error ? Str::limit($error, 490) : null, 'user_id' => $userId,
        ]);
    }
}
