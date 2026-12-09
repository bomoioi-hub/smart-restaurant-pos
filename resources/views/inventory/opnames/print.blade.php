@extends('layouts.print')
@section('title', 'Lembar Hitung '.$opname->number)
@section('heading')
    <h1>LEMBAR STOCK OPNAME</h1>
    <div><strong>{{ $opname->number }}</strong></div>
    <div class="muted">Tanggal {{ $opname->count_date->translatedFormat('d F Y') }}</div>
@endsection
@section('content')
<p class="muted">Tulis jumlah fisik dalam satuan dasar yang tertera. Kolom stok sistem sengaja tidak dicetak agar penghitung tidak terpengaruh.</p>
<table>
    <thead><tr><th class="c" style="width:30px">No</th><th>Bahan</th><th>Kategori</th><th>Satuan</th><th style="width:110px">Hitung fisik</th><th style="width:160px">Catatan</th></tr></thead>
    <tbody>
    @foreach ($opname->items->sortBy(fn ($i) => ($i->ingredient->category?->name ?? '~').$i->ingredient->name) as $item)
        <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $item->ingredient->name }}</td><td>{{ $item->ingredient->category?->name }}</td><td>{{ $item->ingredient->baseUnit->code }}</td><td></td><td></td></tr>
    @endforeach
    </tbody>
</table>
<div class="sign"><div>Penghitung<div class="line"></div>&nbsp;</div><div>Pemeriksa<div class="line"></div>&nbsp;</div></div>
@endsection
