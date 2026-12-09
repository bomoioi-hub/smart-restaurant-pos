@extends('layouts.app')
@section('title', 'Terima Barang · '.$purchase->po_number)
@section('subtitle', $purchase->supplier->name.'. Isi jumlah yang benar-benar datang; kosongkan baris yang belum datang.')
@section('content')
<div class="mb-3"><a href="{{ route('purchasing.purchases.show', $purchase) }}" class="text-decoration-none"><i class="bi bi-arrow-left"></i> Kembali ke PO</a></div>
@include('partials.form-errors')
<form method="POST" action="{{ route('purchasing.receipts.store', $purchase) }}">@csrf
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-md-3"><label class="form-label" for="received_date">Tanggal terima</label><input class="form-control" type="date" id="received_date" name="received_date" required value="{{ old('received_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}"></div>
        <div class="col-md-3"><label class="form-label" for="delivery_note">No. surat jalan</label><input class="form-control" id="delivery_note" name="delivery_note" maxlength="60" value="{{ old('delivery_note') }}"></div>
        <div class="col-md-6"><label class="form-label" for="notes">Catatan (kondisi barang, dll.)</label><input class="form-control" id="notes" name="notes" maxlength="500" value="{{ old('notes') }}"></div>
    </div></div>
    <div class="card">
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Bahan</th><th class="text-end">Dipesan</th><th class="text-end">Sudah diterima</th><th style="width:160px">Diterima sekarang</th><th style="width:170px">Tgl kedaluwarsa</th></tr></thead>
            <tbody>
            @foreach ($purchase->items as $idx => $i)
                @php($rest = $i->remainingQuantity())
                <tr>
                    <td>{{ $i->ingredient->name }}<input type="hidden" name="items[{{ $idx }}][purchase_item_id]" value="{{ $i->id }}"></td>
                    <td class="text-end">{{ \App\Support\Quantity::format($i->quantity) }} {{ $i->unit->code }}</td>
                    <td class="text-end">{{ \App\Support\Quantity::format($i->received_quantity) }}</td>
                    <td><div class="input-group input-group-sm"><input class="form-control" name="items[{{ $idx }}][quantity]" inputmode="decimal" value="{{ old("items.$idx.quantity", $rest->isPositive() ? rtrim(rtrim((string) $rest, '0'), '.') : '') }}" @disabled(! $rest->isPositive())><span class="input-group-text">{{ $i->unit->code }}</span></div></td>
                    <td><input class="form-control form-control-sm" type="date" name="items[{{ $idx }}][expiry_date]" value="{{ old("items.$idx.expiry_date") }}" @disabled(! $rest->isPositive())></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="card-body border-top">
            @can('purchases.receive')
                <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="validate_now" name="validate_now" value="1" @checked(old('validate_now', true))>
                    <label class="form-check-label" for="validate_now">Langsung validasi (barang sudah dicek jumlah dan kondisinya). Stok bertambah saat itu juga.</label></div>
            @else
                <p class="small text-secondary">Penerimaan akan disimpan sebagai draft dan baru menambah stok setelah divalidasi oleh pengguna yang berwenang.</p>
            @endcan
            <button class="btn btn-success" type="submit"><i class="bi bi-box-seam me-1"></i>Simpan penerimaan</button>
        </div>
    </div>
</form>
@endsection
