<?php

namespace App\Http\Controllers\Ai;

use App\Exceptions\AiEngineException;
use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Models\AiPredictionLog;
use App\Services\Ai\AiEngineClient;
use App\Services\Ai\ForecastDataService;
use App\Services\Ai\ForecastService;
use App\Services\Ai\StockNeedsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class AiController extends Controller
{
    public function index(AiEngineClient $engine, ForecastDataService $data, StockNeedsService $needs): View
    {
        $revenue = AiModel::with(['forecasts', 'metrics'])->where('target', 'revenue')->where('is_active', true)->first();
        $products = AiModel::with(['forecasts', 'product'])->where('is_active', true)->whereNotNull('product_id')->get()
            ->sortByDesc(fn (AiModel $m) => (float) $m->forecasts->sum('yhat'))->values();

        // 28 hari aktual terakhir sebagai pembanding visual di grafik.
        $actual = array_slice($data->revenueSeries(), -28);

        return view('ai.index', [
            'configured' => $engine->configured(),
            'health' => $engine->health(),
            'revenue' => $revenue,
            'products' => $products,
            'actual' => $actual,
            'forecastPoints' => $revenue ? $revenue->forecasts->map(fn ($f) => [
                'date' => $f->forecast_date->toDateString(),
                'yhat' => (float) $f->yhat,
                'lower' => $f->lower !== null ? (float) $f->lower : null,
                'upper' => $f->upper !== null ? (float) $f->upper : null,
            ])->values() : [],
            'needs' => $needs->compute(),
            'logs' => AiPredictionLog::latest('id')->limit(8)->get(),
        ]);
    }

    public function train(Request $request, ForecastService $forecasts): RedirectResponse
    {
        // Cegah pelatihan ganda bila tombol ditekan berulang.
        $lock = Cache::lock('ai-train', 300);
        if (! $lock->get()) {
            return back()->with('error', 'Pelatihan sedang berjalan. Tunggu sampai selesai.');
        }
        try {
            $result = $forecasts->train($request->user()->id);
        } catch (AiEngineException $e) {
            return back()->with('error', $e->getMessage());
        } finally {
            $lock->release();
        }
        $parts = collect($result['statuses'])->map(fn ($n, $s) => $n.' '.strtolower(AiModel::STATUS_LABELS[$s] ?? $s))->join(', ');

        return back()->with('success', "Prakiraan diperbarui: {$result['models']} target ({$parts}).");
    }

    public function show(AiModel $model): View
    {
        return view('ai.show', ['model' => $model->load(['metrics', 'forecasts', 'product', 'trainer'])]);
    }
}
