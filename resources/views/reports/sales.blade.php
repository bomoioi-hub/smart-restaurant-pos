@extends('layouts.app')
@section('title', 'Laporan Penjualan')
@section('subtitle', $start->translatedFormat('d M Y').' – '.$end->translatedFormat('d M Y').' · dihitung dari pesanan yang sudah lunas')
@section('content')
@php($M = fn ($v) => \App\Support\Money::format($v))
@php($s = $summary)
@include('reports._period')
<div class="row g-3 mb-3">
    @foreach ([
        ['Pendapatan bersih', $M($s['revenue']), 'tanpa pajak, setelah refund'],
        ['Pesanan lunas', number_format($s['orders'], 0, ',', '.'), number_format($s['items'], 0, ',', '.').' item terjual'],
        ['Rata-rata per pesanan', $M($s['average_ticket']), 'dari total tagihan'],
        ['Refund', $M($s['refund_total']), $s['refund_count'].' transaksi'],
    ] as [$label, $value, $hint])
        <div class="col-6 col-xl-3"><div class="card h-100"><div class="card-body"><div class="small text-secondary">{{ $label }}</div><div class="fs-4 fw-semibold">{{ $value }}</div><div class="small text-secondary">{{ $hint }}</div></div></div></div>
    @endforeach
</div>
<div class="row g-3 mb-3">
    <div class="col-xl-8"><div class="card h-100"><div class="card-header">Penjualan harian (total tagihan)</div><div class="card-body"><canvas id="dailyChart" height="110" aria-label="Grafik penjualan harian" role="img"></canvas></div></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">Rincian tagihan</div><div class="card-body">
        <dl class="row small mb-0">
            <dt class="col-7 fw-normal">Penjualan kotor</dt><dd class="col-5 text-end">{{ $M($s['gross_sales']) }}</dd>
            <dt class="col-7 fw-normal">Diskon item</dt><dd class="col-5 text-end">− {{ $M($s['item_discount']) }}</dd>
            <dt class="col-7 fw-normal">Diskon transaksi</dt><dd class="col-5 text-end">− {{ $M($s['order_discount']) }}</dd>
            <dt class="col-7">Penjualan bersih</dt><dd class="col-5 text-end fw-semibold">{{ $M($s['net_sales']) }}</dd>
            <dt class="col-7 fw-normal">Service charge</dt><dd class="col-5 text-end">{{ $M($s['service_charge']) }}</dd>
            <dt class="col-7 fw-normal">Pajak (PBJT)</dt><dd class="col-5 text-end">{{ $M($s['tax']) }}</dd>
            <dt class="col-7 fw-normal">Pembulatan</dt><dd class="col-5 text-end">{{ $M($s['rounding']) }}</dd>
            <dt class="col-7">Total tagihan</dt><dd class="col-5 text-end fw-semibold">{{ $M($s['grand_total']) }}</dd>
            <dt class="col-7 fw-normal">Refund</dt><dd class="col-5 text-end">− {{ $M($s['refund_total']) }}</dd>
        </dl>
    </div></div></div>
</div>
<div class="row g-3 mb-3">
    <div class="col-xl-7"><div class="card h-100"><div class="card-header">Menu terjual</div>
        <div class="table-responsive" style="max-height:420px"><table class="table table-sm align-middle mb-0">
            <thead class="sticky-top"><tr><th>Menu</th><th>Kategori</th><th class="text-end">Terjual</th><th class="text-end">Penjualan</th>@can('reports.financial')<th class="text-end">HPP</th>@endcan</tr></thead>
            <tbody>
            @forelse ($products as $p)
                <tr><td>{{ $p['name'] }}@if($p['refunded_qty'])<span class="small text-danger"> ({{ $p['refunded_qty'] }} refund)</span>@endif</td><td class="small text-secondary">{{ $p['category'] }}</td>
                    <td class="text-end">{{ $p['qty'] }}</td><td class="text-end">{{ $M($p['sales']) }}</td>@can('reports.financial')<td class="text-end small">{{ $M($p['cost']) }}</td>@endcan</tr>
            @empty<tr><td colspan="5" class="text-center text-secondary py-4">Belum ada penjualan.</td></tr>@endforelse
            </tbody>
        </table></div>
        <div class="card-footer small text-secondary">Nilai penjualan per menu sudah dikurangi diskon item, tetapi belum dikurangi diskon transaksi.</div>
    </div></div>
    <div class="col-xl-5">
        <div class="card mb-3"><div class="card-header">Metode pembayaran (berdasarkan tanggal bayar)</div><div class="table-responsive"><table class="table table-sm mb-0">
            <thead><tr><th>Metode</th><th class="text-end">Transaksi</th><th class="text-end">Diterima</th><th class="text-end">Refund</th></tr></thead>
            <tbody>@forelse ($payments as $p)<tr><td>{{ $p['method'] }}</td><td class="text-end">{{ $p['count'] }}</td><td class="text-end">{{ $M($p['received']) }}</td><td class="text-end">{{ $p['refunded'] ? '− '.$M($p['refunded']) : '—' }}</td></tr>
            @empty<tr><td colspan="4" class="text-center text-secondary py-3">—</td></tr>@endforelse</tbody></table></div></div>
        <div class="card mb-3"><div class="card-header">Per kategori</div><div class="table-responsive"><table class="table table-sm mb-0">
            <tbody>@forelse ($categories as $c)<tr><td>{{ $c['category'] }}</td><td class="text-end">{{ $c['qty'] }}</td><td class="text-end">{{ $M($c['sales']) }}</td></tr>
            @empty<tr><td class="text-center text-secondary py-3">—</td></tr>@endforelse</tbody></table></div></div>
        <div class="card mb-3"><div class="card-header">Per kasir &amp; jenis pesanan</div><div class="table-responsive"><table class="table table-sm mb-0">
            <tbody>@foreach ($cashiers as $c)<tr><td>{{ $c['cashier'] }}</td><td class="text-end">{{ $c['orders'] }}×</td><td class="text-end">{{ $M($c['total']) }}</td></tr>@endforeach
            @foreach ($types as $t)<tr class="table-light"><td>{{ $t['type'] }}</td><td class="text-end">{{ $t['orders'] }}×</td><td class="text-end">{{ $M($t['total']) }}</td></tr>@endforeach</tbody></table></div></div>
    </div>
</div>
<div class="card"><div class="card-header">Jam ramai (jumlah pesanan lunas per jam)</div><div class="card-body"><canvas id="hourChart" height="70" aria-label="Grafik pesanan per jam" role="img"></canvas></div></div>
@endsection
@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script>
(function () {
    'use strict';
    if (!window.Chart) { return; }
    var rp = new Intl.NumberFormat('id-ID');
    var daily = @json($daily->values());
    new Chart(document.getElementById('dailyChart'), {
        type: 'bar',
        data: { labels: daily.map(function (d) { return d.date.slice(8, 10) + '/' + d.date.slice(5, 7); }),
            datasets: [{ label: 'Total tagihan', data: daily.map(function (d) { return d.grand_total; }), backgroundColor: '#0f9d76', borderRadius: 4 }] },
        options: { plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return 'Rp ' + rp.format(c.parsed.y); } } } },
            scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return rp.format(v); } } } } }
    });
    var hours = @json(array_values($hours));
    new Chart(document.getElementById('hourChart'), {
        type: 'bar',
        data: { labels: hours.map(function (_, i) { return (i < 10 ? '0' : '') + i; }),
            datasets: [{ label: 'Pesanan', data: hours.map(function (h) { return h.orders; }), backgroundColor: '#334155', borderRadius: 3 }] },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
})();
</script>
@endpush
