@extends('layouts.app')
@section('title', 'Prakiraan AI')
@section('subtitle', 'Prakiraan 7 hari ke depan dari data penjualan Anda sendiri, diproses di komputer ini. Semua angka galat berasal dari pengujian pada data masa lalu.')
@section('content')
@php($M = fn ($v) => \App\Support\Money::format((int) round((float) $v)))
@php($P = fn ($v) => $v === null ? '—' : number_format((float) $v * 100, 1, ',', '.').'%')
<div class="row g-3 mb-3">
    <div class="col-xl-8"><div class="card h-100"><div class="card-body d-flex flex-wrap gap-3 align-items-center">
        <div>
            <div class="small text-secondary">Layanan AI lokal</div>
            @if ($health)
                <span class="badge badge-soft-success">Terhubung</span> <span class="small text-secondary">versi {{ $health['version'] ?? '?' }} · XGBoost {{ ($health['xgboost'] ?? false) ? 'tersedia' : 'tidak terpasang' }}</span>
            @elseif (! $configured)
                <span class="badge badge-soft-secondary">Belum dikonfigurasi</span> <span class="small text-secondary">isi AI_ENGINE_KEY di .env</span>
            @else
                <span class="badge badge-soft-danger">Tidak terhubung</span> <span class="small text-secondary">jalankan scripts\start-ai.bat</span>
            @endif
        </div>
        <div class="vr d-none d-md-block"></div>
        <div><div class="small text-secondary">Pelatihan terakhir</div><div>{{ $revenue?->trained_at?->translatedFormat('d M Y H:i') ?? 'Belum pernah' }}</div></div>
        @can('ai.manage')
            <div class="ms-auto d-flex gap-2">
                <a class="btn btn-light" href="{{ route('ai.calendar') }}"><i class="bi bi-calendar-event"></i> Libur &amp; promo</a>
                <form method="POST" action="{{ route('ai.train') }}" data-confirm="Latih ulang prakiraan sekarang? Proses biasanya kurang dari satu menit dan tidak mengganggu kasir.">@csrf
                    <button class="btn btn-primary" type="submit" @disabled(! $configured)><i class="bi bi-cpu"></i> Latih ulang</button></form>
            </div>
        @endcan
    </div></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-body small">
        <strong>Cara kerja singkat.</strong> Sistem menguji beberapa cara menebak penjualan pada data masa lalu (tanpa mengintip data sesudahnya), lalu memakai cara yang tebakannya paling dekat dengan kenyataan. Model machine learning baru dipakai bila terbukti lebih baik daripada cara sederhana.
    </div></div></div>
</div>

@if (! $revenue)
    <div class="card"><div class="card-body text-center text-secondary py-5">
        Belum ada prakiraan. @can('ai.manage') Jalankan layanan AI lalu tekan <strong>Latih ulang</strong>.@endcan
        Prakiraan membutuhkan minimal 28 hari penjualan; model machine learning dipakai setelah 84 hari.
    </div></div>
@else
<div class="row g-3 mb-3">
    <div class="col-xl-8"><div class="card h-100">
        <div class="card-header d-flex align-items-center gap-2"><span>Penjualan harian tanpa pajak</span> @include('ai._status', ['model' => $revenue])
            <a class="ms-auto small" href="{{ route('ai.show', $revenue) }}">Detail model →</a></div>
        <div class="card-body">
            @if ($revenue->status === 'insufficient')
                <p class="text-secondary mb-0">{{ $revenue->message }}</p>
            @else
                <canvas id="revChart" height="110" aria-label="Grafik penjualan aktual dan prakiraan" role="img"></canvas>
                <p class="small text-secondary mt-2 mb-0">Garis abu-abu: penjualan 28 hari terakhir. Garis hijau: prakiraan.
                    @if ($revenue->interval) Area hijau muda: rentang {{ (int) round($revenue->interval['level'] * 100) }}% dari sebaran galat masa lalu (pada data uji terakhir, {{ number_format($revenue->interval['holdout_coverage'] * 100, 0) }}% hari aktual jatuh di dalam rentang).
                    @else Rentang ketidakpastian belum ditampilkan karena data uji masih terlalu sedikit untuk menghitungnya dengan jujur. @endif</p>
            @endif
        </div>
    </div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">Seberapa akurat?</div><div class="card-body">
        @if ($revenue->status === 'insufficient')
            <p class="small text-secondary mb-0">Akurasi belum dapat diukur.</p>
        @else
            <div class="small text-secondary">Model terpilih</div><div class="fw-semibold mb-2">{{ $revenue->algorithmLabel() }}</div>
            <div class="small text-secondary">Rata-rata meleset (WAPE)</div><div class="fs-4 fw-semibold">{{ $P($revenue->wape) }}</div>
            <div class="small text-secondary mb-2">≈ {{ $M($revenue->mae) }} per hari, diuji pada {{ $revenue->folds }} × {{ $revenue->horizon }} hari terakhir.</div>
            @if ($revenue->skill_vs_seasonal_naive !== null)
                @php($skill = (float) $revenue->skill_vs_seasonal_naive)
                <div class="small">{{ $skill > 0 ? number_format($skill * 100, 1, ',', '.').'% lebih akurat' : ($skill < 0 ? number_format(-$skill * 100, 1, ',', '.').'% kurang akurat' : 'sama akuratnya') }} dibanding tebakan sederhana "sama dengan minggu lalu".</div>
            @endif
            @foreach ($revenue->notes ?? [] as $note)<div class="small text-secondary mt-2"><i class="bi bi-info-circle"></i> {{ $note }}</div>@endforeach
        @endif
    </div></div></div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-6"><div class="card h-100"><div class="card-header">Prakiraan porsi menu ({{ $revenue->horizon }} hari)</div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Menu</th><th>Status</th><th class="text-end">Porsi</th><th class="text-end">Meleset (WAPE)</th></tr></thead>
            <tbody>
            @forelse ($products as $m)
                <tr><td><a href="{{ route('ai.show', $m) }}">{{ $m->product?->name ?? $m->target }}</a></td><td>@include('ai._status', ['model' => $m])</td>
                    <td class="text-end">{{ $m->forecasts->isNotEmpty() ? number_format((float) $m->forecasts->sum('yhat'), 0, ',', '.') : '—' }}</td>
                    <td class="text-end small">{{ $P($m->wape) }}</td></tr>
            @empty<tr><td colspan="4" class="text-center text-secondary py-3">Belum ada.</td></tr>@endforelse
            </tbody>
        </table></div>
    </div></div>
    <div class="col-xl-6"><div class="card h-100"><div class="card-header">Perkiraan kebutuhan bahan ({{ $needs['horizon_days'] }} hari)</div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Bahan</th><th class="text-end">Butuh</th><th class="text-end">Stok</th><th class="text-end">Cukup untuk</th></tr></thead>
            <tbody>
            @forelse ($needs['rows'] as $r)
                @php($unit = $r['ingredient']->baseUnit->code)
                <tr @class(['table-warning' => $r['shortfall']->isPositive()])>
                    <td>{{ $r['ingredient']->name }}</td>
                    <td class="text-end">{{ \App\Support\Quantity::format($r['needed']->toScale(0, \Brick\Math\RoundingMode::Up)) }} {{ $unit }}</td>
                    <td class="text-end">{{ \App\Support\Quantity::format($r['stock']) }} {{ $unit }}</td>
                    <td class="text-end">{{ $r['days_of_cover'] === null ? '—' : number_format($r['days_of_cover'], 1, ',', '.').' hari' }}</td>
                </tr>
            @empty<tr><td colspan="4" class="text-center text-secondary py-3">Belum ada prakiraan menu yang bisa dihitung.</td></tr>@endforelse
            </tbody>
        </table></div>
        <div class="card-footer small text-secondary">Dihitung dari {{ $needs['products'] }} menu terlaris × resep dasar (tanpa varian/topping). Menu lain dan topping tidak termasuk, jadi tambahkan cadangan. Ini saran, bukan perintah pembelian otomatis.</div>
    </div></div>
</div>
@endif

<div class="card"><div class="card-header">Riwayat proses AI</div><ul class="list-group list-group-flush">
    @forelse ($logs as $log)
        <li class="list-group-item small d-flex gap-2"><span class="badge badge-soft-{{ $log->status === 'success' ? 'success' : 'danger' }}">{{ $log->status === 'success' ? 'Berhasil' : 'Gagal' }}</span>
            <span>{{ $log->created_at->translatedFormat('d M Y H:i') }} · {{ $log->series_count }} deret · {{ number_format(($log->duration_ms ?? 0) / 1000, 1, ',', '.') }} dtk</span>
            @if ($log->error)<span class="text-danger">{{ $log->error }}</span>@endif</li>
    @empty<li class="list-group-item small text-secondary">Belum ada.</li>@endforelse
</ul></div>
@endsection
@if ($revenue && $revenue->status !== 'insufficient')
@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script>
(function () {
    'use strict';
    if (!window.Chart) { return; }
    var rp = new Intl.NumberFormat('id-ID');
    var actual = @json($actual);
    var fc = @json($forecastPoints);
    var labels = actual.map(function (p) { return p.date; }).concat(fc.map(function (p) { return p.date; }));
    var pad = function (arr, before) { return new Array(before).fill(null).concat(arr); };
    var fmt = function (d) { return d.slice(8, 10) + '/' + d.slice(5, 7); };
    var datasets = [
        { label: 'Aktual', data: actual.map(function (p) { return p.value; }), borderColor: '#94a3b8', pointRadius: 2, tension: .2 },
        { label: 'Prakiraan', data: pad(fc.map(function (p) { return p.yhat; }), actual.length), borderColor: '#0f9d76', pointRadius: 3, tension: .2 }
    ];
    if (fc.length && fc[0].lower !== null) {
        datasets.push({ label: 'Batas atas', data: pad(fc.map(function (p) { return p.upper; }), actual.length), borderColor: 'transparent', backgroundColor: 'rgba(15,157,118,.15)', pointRadius: 0, fill: '+1' });
        datasets.push({ label: 'Batas bawah', data: pad(fc.map(function (p) { return p.lower; }), actual.length), borderColor: 'transparent', pointRadius: 0, fill: false });
    }
    new Chart(document.getElementById('revChart'), {
        type: 'line', data: { labels: labels.map(fmt), datasets: datasets },
        options: { plugins: { legend: { labels: { filter: function (i) { return i.text === 'Aktual' || i.text === 'Prakiraan'; } } },
            tooltip: { callbacks: { label: function (c) { return c.parsed.y === null ? '' : c.dataset.label + ': Rp ' + rp.format(Math.round(c.parsed.y)); } } } },
            scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return rp.format(v); } } } } }
    });
})();
</script>
@endpush
@endif
