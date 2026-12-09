@extends('reports.pdf._layout')
@section('title', 'Laporan Laba Rugi')
@section('content')
@php($M = fn ($v) => $v < 0 ? '- '.\App\Support\Money::format(-$v) : \App\Support\Money::format($v))
@include('reports._pl-table')
<p class="muted" style="margin-top:10px">Margin laba kotor: {{ $pl['gross_margin'] !== null ? number_format($pl['gross_margin'], 1, ',', '.').'%' : '-' }} · Margin laba bersih: {{ $pl['net_margin'] !== null ? number_format($pl['net_margin'], 1, ',', '.').'%' : '-' }}.
Pajak PBJT dipungut (setelah refund) {{ \App\Support\Money::format($pl['sales']['tax'] - $pl['sales']['refund_tax']) }} tidak termasuk pendapatan. Pembelian bahan tidak dicatat sebagai pengeluaran karena biayanya masuk HPP saat terpakai.</p>
@endsection
