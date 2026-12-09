@extends('layouts.app')
@section('title', 'Insight Bisnis')
@section('subtitle', 'Ringkasan 7 hari terakhir dibanding minggu sebelumnya. Insight lokal selalu tersedia; interpretasi AI cloud bersifat opsional.')
@section('content')
@php($M = fn ($v) => \App\Support\Money::format((int) $v))
<div class="row g-3 mb-3">
    <div class="col-xl-8"><div class="card h-100"><div class="card-body d-flex flex-wrap gap-3 align-items-center">
        <div>
            <div class="small text-secondary">AI cloud</div>
            @if ($status['reason'] === null)
                <span class="badge badge-soft-success">Aktif</span> <span class="small text-secondary">{{ $provider }} · {{ $model }} · {{ $status['used_today'] }}/{{ $status['limit'] }} permintaan hari ini</span>
            @else
                <span class="badge badge-soft-secondary">Tidak dipakai</span> <span class="small text-secondary">{{ $status['reason'] }}</span>
            @endif
        </div>
        @can('ai.manage')
        <div class="ms-auto d-flex gap-2">
            <form method="POST" action="{{ route('ai.insights.generate') }}">@csrf<input type="hidden" name="cloud" value="0">
                <button class="btn btn-light" type="submit"><i class="bi bi-cpu"></i> Buat insight lokal</button></form>
            <form method="POST" action="{{ route('ai.insights.generate') }}" @if ($status['reason'] === null) data-confirm="Kirim ringkasan angka (tanpa data pelanggan) ke {{ $provider }} untuk dibuatkan penjelasan? Penyedia mengenakan biaya per pemakaian." @endif>@csrf<input type="hidden" name="cloud" value="1">
                <button class="btn btn-primary" type="submit" @disabled($status['reason'] !== null)><i class="bi bi-cloud"></i> Buat dengan AI cloud</button></form>
        </div>
        @endcan
    </div></div></div>
    @can('ai.manage')
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">Izin AI cloud</div><div class="card-body">
        <form method="POST" action="{{ route('ai.insights.settings') }}">@csrf @method('PUT')
            <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="ai_cloud_enabled" name="ai_cloud_enabled" value="1" @checked($status['enabled'])>
                <label class="form-check-label" for="ai_cloud_enabled">Izinkan mengirim ringkasan angka ke AI cloud</label></div>
            <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="ai_cloud_send_menu_names" name="ai_cloud_send_menu_names" value="1" @checked($sendNames)>
                <label class="form-check-label" for="ai_cloud_send_menu_names">Sertakan nama menu dan bahan</label></div>
            <p class="small text-secondary">Yang dikirim hanya angka agregat (penjualan, laba, porsi menu, stok). Data pelanggan, nama kasir, nomor transaksi, dan kredensial tidak pernah dikirim. <a href="{{ route('ai.insights.index', ['preview' => 1]) }}#preview">Lihat data yang akan dikirim</a>.</p>
            <button class="btn btn-sm btn-dark" type="submit">Simpan</button>
        </form>
    </div></div></div>
    @endcan
</div>

@if ($latest)
    <div class="d-flex align-items-center mb-2"><h2 class="h6 mb-0">Periode {{ $latest->period_start->translatedFormat('d M') }} – {{ $latest->period_end->translatedFormat('d M Y') }}</h2>
        <span class="ms-2 small text-secondary">dibuat {{ $latest->created_at->translatedFormat('d M Y H:i') }} · {{ \App\Models\AiInsight::ROUTE_LABELS[$latest->route] }}@if($latest->fallback_reason) · {{ $latest->fallback_reason }}@endif</span></div>
    @include('ai._insight-body', ['insight' => $latest])
@else
    <div class="card"><div class="card-body text-center text-secondary py-5">Belum ada insight. @can('ai.manage') Tekan <strong>Buat insight lokal</strong> untuk membuat ringkasan pertama.@endcan</div></div>
@endif

@if ($preview)
<div class="card mt-3" id="preview"><div class="card-header">Data yang akan dikirim ke AI cloud</div>
    <div class="card-body"><pre class="small mb-0" style="max-height:420px;overflow:auto">{{ json_encode($preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div></div>
@endif

@if ($history->count() > 1)
<div class="card mt-3"><div class="card-header">Riwayat insight</div><ul class="list-group list-group-flush">
    @foreach ($history as $h)
        <li class="list-group-item small d-flex gap-2"><a href="{{ route('ai.insights.show', $h) }}">{{ $h->period_start->translatedFormat('d M') }} – {{ $h->period_end->translatedFormat('d M Y') }}</a>
            <span class="text-secondary">{{ \App\Models\AiInsight::ROUTE_LABELS[$h->route] }} · {{ $h->created_at->translatedFormat('d M H:i') }} · {{ $h->creator?->name }}</span>
            @if ($h->input_tokens)<span class="ms-auto text-secondary">{{ number_format($h->input_tokens + $h->output_tokens, 0, ',', '.') }} token</span>@endif</li>
    @endforeach
</ul></div>
@endif
@endsection
