<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiInsight;
use App\Services\Ai\Cloud\CloudInsightService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class InsightController extends Controller
{
    public function index(Request $request, CloudInsightService $insights, SettingService $settings): View
    {
        return view('ai.insights', [
            'latest' => AiInsight::with('creator')->latest('id')->first(),
            'history' => AiInsight::with('creator')->latest('id')->limit(10)->get(),
            'status' => $insights->status(),
            'sendNames' => (bool) $settings->get('ai_cloud_send_menu_names', true),
            'model' => config('ai.cloud.model'),
            'provider' => config('ai.cloud.provider'),
            // Pratinjau data hanya untuk pemegang ai.manage (yang berwenang memberi izin kirim).
            'preview' => $request->user()->can('ai.manage') && $request->boolean('preview') ? $insights->previewPayload() : null,
        ]);
    }

    public function show(AiInsight $insight): View
    {
        return view('ai.insight-show', ['insight' => $insight->load('creator')]);
    }

    public function generate(Request $request, CloudInsightService $insights): RedirectResponse
    {
        $lock = Cache::lock('ai-insight', 120);
        if (! $lock->get()) {
            return back()->with('error', 'Insight sedang dibuat. Tunggu sebentar.');
        }
        try {
            $insight = $insights->generate($request->user()->id, $request->boolean('cloud', true));
        } finally {
            $lock->release();
        }
        $message = match ($insight->route) {
            'cloud' => 'Insight dibuat, termasuk interpretasi AI cloud.',
            'fallback' => 'Insight lokal dibuat. Interpretasi cloud gagal: '.$insight->fallback_reason,
            default => 'Insight lokal dibuat.'.($insight->fallback_reason ? ' ('.$insight->fallback_reason.')' : ''),
        };

        return redirect()->route('ai.insights.index')->with($insight->route === 'fallback' ? 'error' : 'success', $message);
    }

    public function settings(Request $request, SettingService $settings): RedirectResponse
    {
        $settings->update([
            'ai_cloud_enabled' => $request->boolean('ai_cloud_enabled'),
            'ai_cloud_send_menu_names' => $request->boolean('ai_cloud_send_menu_names'),
        ], $request->user()->id);

        return back()->with('success', 'Pengaturan AI cloud disimpan.');
    }
}
