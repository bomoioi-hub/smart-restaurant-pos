@extends('layouts.app')
@section('title', 'Dashboard')
@section('subtitle', now()->translatedFormat('l, d F Y').' · angka dihitung langsung dari transaksi')
@section('content')
@php($M = fn ($v) => \App\Support\Money::format($v))
@php($delta = function ($now, $before) { if ($before <= 0) { return null; } return round(($now - $before) / $before * 100, 1); })
@php($d = $delta($today['revenue'], $yesterday['revenue']))
<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3"><div class="card h-100"><div class="card-body">
        <div class="small text-secondary">Pendapatan hari ini</div><div class="fs-4 fw-semibold">{{ $M($today['revenue']) }}</div>
        <div class="small @if($d !== null && $d < 0) text-danger @elseif($d !== null) text-success @else text-secondary @endif">
            @if ($d === null) Kemarin {{ $M($yesterday['revenue']) }} @else {{ $d > 0 ? '▲' : ($d < 0 ? '▼' : '') }} {{ number_format(abs($d), 1, ',', '.') }}% dibanding kemarin @endif</div>
    </div></div></div>
    <div class="col-6 col-xl-3"><div class="card h-100"><div class="card-body">
        <div class="small text-secondary">Pesanan lunas</div><div class="fs-4 fw-semibold">{{ $today['orders'] }}</div><div class="small text-secondary">{{ $today['items'] }} item · rata-rata {{ $M($today['average_ticket']) }}</div>
    </div></div></div>
    <div class="col-6 col-xl-3"><div class="card h-100"><div class="card-body">
        <div class="small text-secondary">Pesanan berjalan</div><div class="fs-4 fw-semibold">{{ $activeOrders }}</div><div class="small text-secondary">belum dibayar / ditahan</div>
    </div></div></div>
    <div class="col-6 col-xl-3"><div class="card h-100"><div class="card-body">
        <div class="small text-secondary">Shift terbuka</div><div class="fs-4 fw-semibold">{{ $openShifts->count() }}</div>
        <div class="small text-secondary text-truncate">{{ $openShifts->pluck('user.name')->filter()->join(', ') ?: 'Tidak ada' }}</div>
    </div></div></div>
</div>

@if ($month)
<div class="card mb-3"><div class="card-body d-flex flex-wrap gap-4 align-items-center">
    <div class="small text-secondary">Bulan ini (s.d. hari ini)</div>
    <div><div class="small text-secondary">Pendapatan bersih</div><div class="fw-semibold">{{ $M($month['sales']['revenue']) }}</div></div>
    <div><div class="small text-secondary">Laba kotor</div><div class="fw-semibold">{{ $M($month['gross_profit']) }}@if($month['gross_margin'] !== null) <span class="small text-secondary">({{ number_format($month['gross_margin'], 1, ',', '.') }}%)</span>@endif</div></div>
    <div><div class="small text-secondary">Pengeluaran</div><div class="fw-semibold">{{ $M($month['expenses']['total']) }}</div></div>
    <div><div class="small text-secondary">Laba bersih</div><div class="fw-semibold @if($month['net_profit'] < 0) text-danger @endif">{{ $month['net_profit'] < 0 ? '− '.$M(-$month['net_profit']) : $M($month['net_profit']) }}</div></div>
    <a class="ms-auto small" href="{{ route('reports.profit-loss') }}">Laporan laba rugi →</a>
</div></div>
@endif

<div class="row g-3 mb-3">
    <div class="col-xl-8"><div class="card h-100"><div class="card-header d-flex"><span>Penjualan 30 hari terakhir</span>@can('reports.view')<a class="ms-auto small" href="{{ route('reports.sales') }}">Laporan penjualan →</a>@endcan</div>
        <div class="card-body"><canvas id="salesChart" height="105" aria-label="Grafik penjualan 30 hari" role="img"></canvas></div></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">Metode bayar hari ini</div><div class="card-body">
        @if ($payments->isEmpty())<p class="text-secondary small mb-0">Belum ada pembayaran hari ini.</p>
        @else<canvas id="payChart" height="180" aria-label="Komposisi metode bayar" role="img"></canvas>@endif
    </div></div></div>
</div>

<div class="row g-3">
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">Menu terlaris 7 hari</div><ul class="list-group list-group-flush">
        @forelse ($topProducts as $i => $p)<li class="list-group-item d-flex"><span class="text-secondary me-2">{{ $i + 1 }}.</span><span>{{ $p['name'] }}</span><span class="ms-auto">{{ $p['qty'] }}×</span></li>
        @empty<li class="list-group-item small text-secondary">Belum ada penjualan.</li>@endforelse
    </ul></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header d-flex"><span>Stok menipis</span>@can('ingredients.view')<a class="ms-auto small" href="{{ route('inventory.ingredients.index') }}">Bahan baku →</a>@endcan</div><ul class="list-group list-group-flush">
        @forelse ($lowStock as $ing)<li class="list-group-item d-flex"><span>{{ $ing->name }}</span><span class="ms-auto text-danger">{{ \App\Support\Quantity::format($ing->current_stock) }} / min {{ \App\Support\Quantity::format($ing->min_stock) }} {{ $ing->baseUnit->code }}</span></li>
        @empty<li class="list-group-item small text-secondary">Tidak ada bahan di bawah stok minimum.</li>@endforelse
    </ul></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">Utang supplier jatuh tempo ≤ 7 hari</div><ul class="list-group list-group-flush">
        @forelse ($payables as $p)<li class="list-group-item d-flex"><span>{{ $p->supplier->name }}<div class="small @if($p->due_date->isPast()) text-danger @else text-secondary @endif">{{ $p->po_number }} · {{ $p->due_date->translatedFormat('d M') }}</div></span><span class="ms-auto">{{ $M($p->amountDue()) }}</span></li>
        @empty<li class="list-group-item small text-secondary">Tidak ada tagihan yang segera jatuh tempo.</li>@endforelse
    </ul></div></div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script>
(function () {
    'use strict';
    if (!window.Chart) { return; }
    var rp = new Intl.NumberFormat('id-ID');
    var daily = @json($daily->values());
    new Chart(document.getElementById('salesChart'), {
        type: 'line',
        data: { labels: daily.map(function (d) { return d.date.slice(8, 10) + '/' + d.date.slice(5, 7); }),
            datasets: [{ label: 'Total tagihan', data: daily.map(function (d) { return d.grand_total; }), borderColor: '#0f9d76', backgroundColor: 'rgba(15,157,118,.12)', fill: true, tension: .3, pointRadius: 2 }] },
        options: { plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return 'Rp ' + rp.format(c.parsed.y); } } } },
            scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return rp.format(v); } } } } }
    });
    var pay = @json($payments->values());
    var el = document.getElementById('payChart');
    if (el && pay.length) {
        new Chart(el, { type: 'doughnut',
            data: { labels: pay.map(function (p) { return p.method; }), datasets: [{ data: pay.map(function (p) { return p.net; }), backgroundColor: ['#0f9d76', '#334155', '#f59e0b', '#6366f1', '#ef4444'] }] },
            options: { plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: function (c) { return c.label + ': Rp ' + rp.format(c.parsed); } } } } } });
    }
})();
</script>
@endpush
