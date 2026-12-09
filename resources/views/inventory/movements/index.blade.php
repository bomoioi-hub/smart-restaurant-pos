@extends('layouts.app')
@section('title', 'Kartu Stok (Ledger)')
@section('subtitle', 'Seluruh pergerakan stok bahan: pembelian, penjualan, penyesuaian, waste, opname, dan retur.')
@section('content')
@php($Q = fn ($v) => \App\Support\Quantity::format($v))
<div class="card mb-3">
    <div class="card-body">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-3"><label class="form-label small text-secondary" for="ingredient_id">Bahan</label>
                <select class="form-select" id="ingredient_id" name="ingredient_id"><option value="">Semua bahan</option>@foreach ($ingredients as $i)<option value="{{ $i->id }}" @selected(($filters['ingredient_id'] ?? '') == $i->id)>{{ $i->name }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small text-secondary" for="type">Jenis</label>
                <select class="form-select" id="type" name="type"><option value="">Semua jenis</option>@foreach ($types as $k => $v)<option value="{{ $k }}" @selected(($filters['type'] ?? '') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="from">Dari</label><input class="form-control" type="date" id="from" name="from" value="{{ $filters['from'] ?? '' }}"></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="to">Sampai</label><input class="form-control" type="date" id="to" name="to" value="{{ $filters['to'] ?? '' }}"></div>
            <div class="col-md-2"><button class="btn btn-dark w-100" type="submit"><i class="bi bi-funnel"></i> Filter</button></div>
        </form>
    </div>
    @if ($summary->isNotEmpty())
    <div class="card-body border-top d-flex flex-wrap gap-3 small">
        @foreach ($summary as $s)
            <span><span class="text-secondary">{{ $types[$s->type] ?? $s->type }}:</span> {{ $s->n }}× · {{ \App\Support\Money::format(\App\Support\Money::toRupiah((string) $s->value)) }}</span>
        @endforeach
    </div>
    @endif
</div>
<div class="card">
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Waktu</th><th>Bahan</th><th>Jenis</th><th class="text-end">Jumlah</th><th class="text-end">Biaya/satuan</th><th class="text-end">Nilai</th><th class="text-end">Saldo</th><th>Keterangan</th></tr></thead>
        <tbody>
        @forelse ($movements as $m)
            @php($unit = $m->ingredient->baseUnit->code)
            <tr>
                <td class="small text-nowrap">{{ $m->occurred_at->format('d/m/Y H:i') }}<div class="text-secondary">{{ $m->user?->name ?? 'Sistem' }}</div></td>
                <td><a href="{{ route('inventory.ingredients.show', $m->ingredient_id) }}">{{ $m->ingredient->name }}</a></td>
                <td class="small">{{ $m->label() }}</td>
                <td class="text-end text-nowrap @if(str_starts_with($m->quantity, '-')) text-danger @else text-success @endif">{{ str_starts_with($m->quantity, '-') ? '' : '+' }}{{ $Q($m->quantity) }} {{ $unit }}</td>
                <td class="text-end small">{{ \App\Support\Money::formatUnitCost($m->unit_cost) }}</td>
                <td class="text-end small">{{ \App\Support\Money::format(\App\Support\Money::toRupiah((string) $m->total_cost)) }}</td>
                <td class="text-end">{{ $Q($m->balance_after) }}</td>
                <td class="small">{{ $m->reason }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center text-secondary py-5">Tidak ada pergerakan untuk filter ini.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if ($movements->hasPages())<div class="card-body border-top">{{ $movements->links() }}</div>@endif
</div>
@endsection
