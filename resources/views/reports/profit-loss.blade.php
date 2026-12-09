@extends('layouts.app')
@section('title', 'Laporan Laba Rugi')
@section('subtitle', $start->translatedFormat('d M Y').' – '.$end->translatedFormat('d M Y'))
@section('content')
@php($M = fn ($v) => $v < 0 ? '− '.\App\Support\Money::format(-$v) : \App\Support\Money::format($v))
@php($s = $pl['sales'])
@include('reports._period')
<div class="row g-3 mb-3">
    @foreach ([['Pendapatan bersih', $s['revenue'], null], ['Laba kotor', $pl['gross_profit'], $pl['gross_margin']], ['Laba bersih', $pl['net_profit'], $pl['net_margin']]] as [$label, $value, $margin])
        <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-secondary">{{ $label }}</div>
            <div class="fs-3 fw-semibold @if($value < 0) text-danger @endif">{{ $M($value) }}</div>
            @if ($margin !== null)<div class="small text-secondary">Margin {{ number_format($margin, 1, ',', '.') }}%</div>@endif</div></div></div>
    @endforeach
</div>
<div class="row g-3">
    <div class="col-xl-7"><div class="card"><div class="card-body">
        @include('reports._pl-table')
    </div></div></div>
    <div class="col-xl-5">
        <div class="card mb-3"><div class="card-header">Cara membaca laporan ini</div><div class="card-body small">
            <p><strong>Pendapatan</strong> diakui saat pesanan lunas, dan refund dikurangkan pada tanggal refund dilakukan. <strong>Pajak PBJT tidak dihitung sebagai pendapatan</strong> karena merupakan titipan yang harus disetor ke pemerintah daerah.</p>
            <p><strong>HPP</strong> adalah biaya bahan menurut resep yang tercatat saat pesanan dikirim ke dapur, dinilai dengan biaya rata-rata bergerak. Bahan yang dikembalikan ke stok karena refund mengurangi HPP.</p>
            <p><strong>Pembelian bahan dari supplier tidak muncul sebagai pengeluaran</strong>: bahan itu masuk persediaan dan baru menjadi biaya (HPP) ketika terpakai. Utang supplier ada di menu Utang Supplier.</p>
            <p class="mb-0"><strong>Selisih persediaan</strong> mencakup waste, barang kedaluwarsa, hasil stock opname, dan penyesuaian stok. Angka negatif berarti stok bertambah (mis. opname menemukan barang lebih).</p>
        </div></div>
        <div class="card"><div class="card-body small text-secondary">Pajak dipungut pada periode ini (setelah refund): <strong class="text-body">{{ \App\Support\Money::format($s['tax'] - $s['refund_tax']) }}</strong>. Angka ini membantu menyiapkan setoran PBJT; tetap cocokkan dengan ketentuan daerah Anda.</div></div>
    </div>
</div>
@endsection
