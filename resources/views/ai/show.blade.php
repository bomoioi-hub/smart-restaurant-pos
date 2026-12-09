@extends('layouts.app')
@section('title', $model->product?->name ?? 'Penjualan harian')
@section('subtitle', 'Detail model prakiraan · dilatih '.$model->trained_at->translatedFormat('d M Y H:i'))
@section('content')
@php($P = fn ($v) => $v === null ? '—' : number_format((float) $v * 100, 1, ',', '.').'%')
@php($isRevenue = $model->target === 'revenue')
@php($V = fn ($v) => $v === null ? '—' : ($isRevenue ? \App\Support\Money::format((int) round((float) $v)) : number_format((float) $v, 1, ',', '.')))
<div class="mb-3"><a href="{{ route('ai.index') }}" class="text-decoration-none"><i class="bi bi-arrow-left"></i> Prakiraan AI</a></div>
<div class="row g-3">
    <div class="col-xl-5">
        <div class="card mb-3"><div class="card-body">
            <dl class="row small mb-0">
                <dt class="col-5">Status</dt><dd class="col-7">@include('ai._status')</dd>
                <dt class="col-5">Model terpilih</dt><dd class="col-7">{{ $model->algorithm ? $model->algorithmLabel() : '—' }}</dd>
                <dt class="col-5">Data dipakai</dt><dd class="col-7">{{ $model->data_start?->translatedFormat('d M Y') }} – {{ $model->data_end?->translatedFormat('d M Y') }} ({{ $model->n_days }} hari)</dd>
                <dt class="col-5">Pengujian</dt><dd class="col-7">{{ $model->folds }} periode × {{ $model->horizon }} hari (rolling origin)</dd>
                <dt class="col-5">Rentang</dt><dd class="col-7">@if ($model->interval) {{ (int) round($model->interval['level'] * 100) }}% dari {{ $model->interval['n_residuals'] }} galat; cakupan uji akhir {{ number_format($model->interval['holdout_coverage'] * 100, 0) }}% ({{ $model->interval['holdout_size'] }} hari) @else Tidak ditampilkan (data uji kurang) @endif</dd>
                <dt class="col-5">Dilatih oleh</dt><dd class="col-7">{{ $model->trainer?->name ?? 'Sistem (terminal)' }} · mesin v{{ $model->engine_version }}</dd>
            </dl>
            <p class="small mt-2 mb-0">{{ $model->message }}</p>
            @foreach ($model->notes ?? [] as $note)<p class="small text-secondary mb-0"><i class="bi bi-info-circle"></i> {{ $note }}</p>@endforeach
        </div></div>
        <div class="card"><div class="card-header">Perbandingan kandidat (galat pada data uji)</div>
            <div class="table-responsive"><table class="table table-sm mb-0">
                <thead><tr><th>Kandidat</th><th class="text-end">WAPE</th><th class="text-end">MAE</th><th class="text-end">Bias</th></tr></thead>
                <tbody>
                @forelse ($model->metrics->sortBy(fn ($m) => $m->wape ?? INF) as $m)
                    <tr @class(['fw-semibold table-success' => $m->candidate === $model->algorithm])>
                        <td>{{ \App\Models\AiModel::ALGORITHM_LABELS[$m->candidate] ?? $m->candidate }} <span class="small text-secondary">{{ $m->kind === 'ml' ? 'ML' : 'baseline' }}</span></td>
                        <td class="text-end">{{ $P($m->wape) }}</td><td class="text-end">{{ $V($m->mae) }}</td><td class="text-end">{{ $V($m->bias) }}</td></tr>
                @empty<tr><td colspan="4" class="text-secondary">Tidak ada pengujian.</td></tr>@endforelse
                </tbody>
            </table></div>
            <div class="card-footer small text-secondary">WAPE = total selisih ÷ total aktual. MAE = rata-rata selisih per hari. Bias positif berarti cenderung menebak terlalu tinggi.</div>
        </div>
    </div>
    <div class="col-xl-7"><div class="card"><div class="card-header">Prakiraan {{ $isRevenue ? '(Rp, tanpa pajak)' : '(porsi)' }}</div>
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Tanggal</th><th class="text-end">Prakiraan</th><th class="text-end">Rentang</th></tr></thead>
            <tbody>
            @forelse ($model->forecasts as $f)
                <tr><td>{{ $f->forecast_date->translatedFormat('l, d M Y') }}</td><td class="text-end fw-medium">{{ $V($f->yhat) }}</td>
                    <td class="text-end small text-secondary">{{ $f->lower !== null ? $V($f->lower).' – '.$V($f->upper) : '—' }}</td></tr>
            @empty<tr><td colspan="3" class="text-center text-secondary py-4">Tidak ada prakiraan karena data belum cukup.</td></tr>@endforelse
            </tbody>
        </table></div>
    </div></div>
</div>
@endsection
