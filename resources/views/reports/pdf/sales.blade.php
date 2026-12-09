@extends('reports.pdf._layout')
@section('title', 'Laporan Penjualan')
@section('content')
@php($M = fn ($v) => \App\Support\Money::format($v))
@php($s = $summary)
<table>
    <tr><td>Pesanan lunas</td><td class="r">{{ number_format($s['orders'], 0, ',', '.') }}</td><td>Item terjual</td><td class="r">{{ number_format($s['items'], 0, ',', '.') }}</td></tr>
    <tr><td>Penjualan kotor</td><td class="r">{{ $M($s['gross_sales']) }}</td><td>Diskon (item + transaksi)</td><td class="r">- {{ $M($s['item_discount'] + $s['order_discount']) }}</td></tr>
    <tr><td>Penjualan bersih</td><td class="r">{{ $M($s['net_sales']) }}</td><td>Service charge</td><td class="r">{{ $M($s['service_charge']) }}</td></tr>
    <tr><td>Pajak (PBJT)</td><td class="r">{{ $M($s['tax']) }}</td><td>Pembulatan</td><td class="r">{{ $M($s['rounding']) }}</td></tr>
    <tr><td class="fw-bold">Total tagihan</td><td class="r fw-bold">{{ $M($s['grand_total']) }}</td><td>Refund ({{ $s['refund_count'] }})</td><td class="r">- {{ $M($s['refund_total']) }}</td></tr>
    <tr><td class="fw-bold">Pendapatan bersih (tanpa pajak)</td><td class="r fw-bold">{{ $M($s['revenue']) }}</td><td>Rata-rata per pesanan</td><td class="r">{{ $M($s['average_ticket']) }}</td></tr>
</table>
<h2>Penjualan harian</h2>
<table><thead><tr><th>Tanggal</th><th class="r">Pesanan</th><th class="r">Total tagihan</th><th class="r">Pajak</th><th class="r">Refund</th></tr></thead><tbody>
@foreach ($daily as $d)<tr><td>{{ \Illuminate\Support\Carbon::parse($d['date'])->translatedFormat('D, d M Y') }}</td><td class="r">{{ $d['orders'] }}</td><td class="r">{{ $M($d['grand_total']) }}</td><td class="r">{{ $M($d['tax']) }}</td><td class="r">{{ $d['refunds'] ? $M($d['refunds']) : '-' }}</td></tr>@endforeach
</tbody></table>
<h2>Menu terjual</h2>
<table><thead><tr><th>Menu</th><th>Kategori</th><th class="r">Terjual</th><th class="r">Penjualan</th></tr></thead><tbody>
@forelse ($products as $p)<tr><td>{{ $p['name'] }}</td><td>{{ $p['category'] }}</td><td class="r">{{ $p['qty'] }}@if($p['refunded_qty']) ({{ $p['refunded_qty'] }} refund)@endif</td><td class="r">{{ $M($p['sales']) }}</td></tr>
@empty<tr><td colspan="4">Belum ada penjualan.</td></tr>@endforelse
</tbody></table>
<h2>Metode pembayaran</h2>
<table><thead><tr><th>Metode</th><th class="r">Transaksi</th><th class="r">Diterima</th><th class="r">Refund</th><th class="r">Bersih</th></tr></thead><tbody>
@foreach ($payments as $p)<tr><td>{{ $p['method'] }}</td><td class="r">{{ $p['count'] }}</td><td class="r">{{ $M($p['received']) }}</td><td class="r">{{ $M($p['refunded']) }}</td><td class="r">{{ $M($p['net']) }}</td></tr>@endforeach
</tbody></table>
<h2>Per kasir</h2>
<table><tbody>@foreach ($cashiers as $c)<tr><td>{{ $c['cashier'] }}</td><td class="r">{{ $c['orders'] }} pesanan</td><td class="r">{{ $M($c['total']) }}</td></tr>@endforeach</tbody></table>
@endsection
