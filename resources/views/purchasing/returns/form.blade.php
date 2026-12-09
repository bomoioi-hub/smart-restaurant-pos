@extends('layouts.app')
@section('title', 'Retur ke Supplier · '.$purchase->po_number)
@section('subtitle', $purchase->supplier->name.'. Stok langsung berkurang dan utang ke supplier ikut berkurang senilai harga beli.')
@section('content')
<div class="mb-3"><a href="{{ route('purchasing.purchases.show', $purchase) }}" class="text-decoration-none"><i class="bi bi-arrow-left"></i> Kembali ke PO</a></div>
@include('partials.form-errors')
<form method="POST" action="{{ route('purchasing.returns.store', $purchase) }}" data-confirm="Simpan retur? Stok akan dikurangi dan tidak bisa dibatalkan.">@csrf
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-md-3"><label class="form-label" for="return_date">Tanggal retur</label><input class="form-control" type="date" id="return_date" name="return_date" required value="{{ old('return_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}"></div>
        <div class="col-md-9"><label class="form-label" for="reason">Alasan retur</label><input class="form-control" id="reason" name="reason" required maxlength="255" value="{{ old('reason') }}" placeholder="mis. Susu kemasan bocor"></div>
    </div></div>
    <div class="card">
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Bahan</th><th class="text-end">Diterima</th><th class="text-end">Sudah diretur</th><th class="text-end">Harga</th><th style="width:170px">Jumlah retur</th></tr></thead>
            <tbody>
            @foreach ($purchase->items as $idx => $i)
                @php($can = $i->returnableQuantity()->isPositive())
                <tr>
                    <td>{{ $i->ingredient->name }}<input type="hidden" name="items[{{ $idx }}][purchase_item_id]" value="{{ $i->id }}"></td>
                    <td class="text-end">{{ \App\Support\Quantity::format($i->received_quantity) }} {{ $i->unit->code }}</td>
                    <td class="text-end">{{ \App\Support\Quantity::format($i->returned_quantity) }}</td>
                    <td class="text-end small">{{ \App\Support\Money::format($i->unit_price) }}/{{ $i->unit->code }}</td>
                    <td><div class="input-group input-group-sm"><input class="form-control" name="items[{{ $idx }}][quantity]" inputmode="decimal" value="{{ old("items.$idx.quantity") }}" @disabled(! $can) placeholder="0"><span class="input-group-text">{{ $i->unit->code }}</span></div></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="card-body border-top">
            <p class="small text-secondary">Catatan akuntansi: stok yang keluar dinilai dengan biaya rata-rata bahan saat ini (metode HPP yang dipakai sistem), sedangkan potongan utang dihitung dari harga beli di PO.</p>
            <button class="btn btn-danger" type="submit"><i class="bi bi-arrow-return-left me-1"></i>Simpan retur</button>
        </div>
    </div>
</form>
@endsection
