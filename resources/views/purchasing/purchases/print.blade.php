@extends('layouts.print')
@section('title', 'PO '.$purchase->po_number)
@section('heading')
    <h1>PURCHASE ORDER</h1>
    <div><strong>{{ $purchase->po_number }}</strong></div>
    <div class="muted">Tanggal {{ $purchase->order_date->translatedFormat('d F Y') }}</div>
    @if ($purchase->expected_date)<div class="muted">Diharapkan tiba {{ $purchase->expected_date->translatedFormat('d F Y') }}</div>@endif
@endsection
@section('content')
<p><strong>Kepada:</strong> {{ $purchase->supplier->name }}<br>
    @if ($purchase->supplier->contact_person){{ $purchase->supplier->contact_person }}<br>@endif
    @if ($purchase->supplier->address){{ $purchase->supplier->address }}<br>@endif
    @if ($purchase->supplier->phone)Telp. {{ $purchase->supplier->phone }}@endif</p>
<table>
    <thead><tr><th class="c" style="width:30px">No</th><th>Barang</th><th class="r">Jumlah</th><th>Satuan</th><th class="r">Harga</th><th class="r">Subtotal</th></tr></thead>
    <tbody>
    @foreach ($purchase->items as $i)
        <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $i->ingredient->name }}</td><td class="r">{{ \App\Support\Quantity::format($i->quantity) }}</td><td>{{ $i->unit->code }}</td>
            <td class="r">{{ \App\Support\Money::format($i->unit_price) }}</td><td class="r">{{ \App\Support\Money::format($i->line_total) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><th colspan="5" class="r">TOTAL</th><th class="r">{{ \App\Support\Money::format($purchase->total_amount) }}</th></tr></tfoot>
</table>
@if ($purchase->notes)<p><strong>Catatan:</strong> {{ $purchase->notes }}</p>@endif
@if ($purchase->status === 'draft')<p class="muted"><em>DRAFT — belum dikonfirmasi.</em></p>@endif
<div class="sign"><div>Dibuat oleh<div class="line"></div>{{ $purchase->creator?->name }}</div><div>Disetujui supplier<div class="line"></div>&nbsp;</div></div>
@endsection
