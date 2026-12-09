@extends('layouts.app')
@section('title', 'Barang Mendekati Kedaluwarsa')
@section('subtitle', 'Berdasarkan tanggal kedaluwarsa yang dicatat saat penerimaan barang.')
@section('content')
<div class="alert alert-info small">Sistem mencatat tanggal kedaluwarsa per penerimaan, tetapi belum melacak sisa per batch. Gunakan daftar ini sebagai pengingat untuk dicek fisik; jika barang memang sudah rusak/kedaluwarsa, catat lewat <a href="{{ route('inventory.adjustments.create') }}">Penyesuaian Stok</a> jenis "Kedaluwarsa".</div>
<div class="card">
    <div class="card-body border-bottom">
        <form class="d-flex gap-2 align-items-end" method="GET">
            <div><label class="form-label small text-secondary" for="days">Tampilkan yang kedaluwarsa dalam</label>
                <select class="form-select" id="days" name="days">@foreach ([3, 7, 14, 30, 60] as $d)<option value="{{ $d }}" @selected($days === $d)>{{ $d }} hari ke depan</option>@endforeach</select></div>
            <button class="btn btn-dark" type="submit">Tampilkan</button>
        </form>
    </div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Bahan</th><th>Kedaluwarsa</th><th class="text-end">Jumlah diterima</th><th>Penerimaan</th><th class="text-end">Stok sekarang</th></tr></thead>
        <tbody>
        @forelse ($rows as $r)
            @php($ing = $r->purchaseItem->ingredient)
            @php($past = $r->expiry_date->isPast())
            <tr>
                <td>{{ $ing->name }}</td>
                <td><span @class(['text-danger fw-semibold' => $past])>{{ $r->expiry_date->translatedFormat('d M Y') }}</span>
                    @if ($past)<span class="badge badge-soft-danger">Lewat</span>@else<span class="small text-secondary">({{ (int) now()->startOfDay()->diffInDays($r->expiry_date) }} hari lagi)</span>@endif</td>
                <td class="text-end">{{ \App\Support\Quantity::format($r->quantity_base) }} {{ $ing->baseUnit->code }}</td>
                <td class="small"><a href="{{ route('purchasing.purchases.show', $r->receipt->purchase_id) }}">{{ $r->receipt->receipt_number }}</a><div class="text-secondary">{{ $r->receipt->purchase->supplier->name }} · {{ $r->receipt->received_date->translatedFormat('d M Y') }}</div></td>
                <td class="text-end">{{ \App\Support\Quantity::format($ing->current_stock) }} {{ $ing->baseUnit->code }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-secondary py-5">Tidak ada barang yang mendekati kedaluwarsa dalam {{ $days }} hari.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
@endsection
