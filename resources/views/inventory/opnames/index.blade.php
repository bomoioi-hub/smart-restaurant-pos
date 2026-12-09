@extends('layouts.app')
@section('title', 'Stock Opname')
@section('subtitle', 'Hitung fisik stok lalu samakan dengan sistem. Selisihnya dicatat sebagai pergerakan "opname".')
@section('content')
@include('partials.form-errors')
<div class="row g-3">
    <div class="col-xl-4">
        <div class="card"><div class="card-header">Mulai hitung</div><div class="card-body">
            @if ($hasDraft)
                <div class="alert alert-warning small mb-0">Masih ada lembar hitung draft. Selesaikan atau batalkan dulu sebelum membuat yang baru.</div>
            @else
            <form method="POST" action="{{ route('inventory.opnames.store') }}" class="row g-2">@csrf
                <div class="col-12"><label class="form-label" for="count_date">Tanggal hitung</label><input class="form-control" type="date" id="count_date" name="count_date" required value="{{ old('count_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}"></div>
                <div class="col-12"><label class="form-label" for="category_id">Cakupan</label><select class="form-select" id="category_id" name="category_id"><option value="">Semua bahan aktif</option>@foreach ($categories as $c)<option value="{{ $c->id }}">Kategori: {{ $c->name }}</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label" for="notes">Catatan</label><input class="form-control" id="notes" name="notes" maxlength="255" placeholder="mis. Opname akhir bulan"></div>
                <div class="col-12"><button class="btn btn-primary" type="submit"><i class="bi bi-clipboard-check me-1"></i>Buat lembar hitung</button></div>
            </form>
            @endif
        </div></div>
        <p class="small text-secondary mt-2">Sebaiknya opname dilakukan saat kasir tidak sedang melayani, karena penjualan di antara waktu hitung dan finalisasi akan memengaruhi selisih.</p>
    </div>
    <div class="col-xl-8">
        <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>No.</th><th>Tanggal</th><th class="text-center">Bahan</th><th>Status</th><th>Oleh</th></tr></thead>
            <tbody>
            @forelse ($opnames as $o)
                <tr><td><a href="{{ route('inventory.opnames.show', $o) }}">{{ $o->number }}</a>@if($o->notes)<div class="small text-secondary">{{ $o->notes }}</div>@endif</td>
                    <td>{{ $o->count_date->translatedFormat('d M Y') }}</td><td class="text-center">{{ $o->items_count }}</td>
                    <td><span class="badge badge-soft-{{ ['draft' => 'warning', 'finalized' => 'success', 'cancelled' => 'secondary'][$o->status] }}">{{ \App\Models\StockOpname::STATUSES[$o->status] }}</span></td>
                    <td class="small">{{ $o->creator?->name }}@if($o->finalizer)<div class="text-secondary">final: {{ $o->finalizer->name }}</div>@endif</td></tr>
            @empty
                <tr><td colspan="5" class="text-center text-secondary py-5">Belum ada stock opname.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if ($opnames->hasPages())<div class="card-body border-top">{{ $opnames->links() }}</div>@endif</div>
    </div>
</div>
@endsection
