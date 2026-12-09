@extends('layouts.app')
@section('title', 'Bahan Baku')
@section('subtitle', 'Saldo stok dihitung dari ledger pergerakan stok, dalam satuan dasar tiap bahan.')
@section('content')
@if ($lowCount > 0)
    <div class="alert alert-warning d-flex align-items-center"><i class="bi bi-exclamation-triangle me-2"></i>
        {{ $lowCount }} bahan berada di bawah atau sama dengan stok minimum.
        <a class="ms-auto" href="{{ route('inventory.ingredients.index', ['status' => 'low']) }}">Tampilkan</a></div>
@endif
<div class="card">
    <div class="card-body border-bottom">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-4"><label class="form-label small text-secondary" for="q">Cari</label><input class="form-control" id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nama atau kode"></div>
            <div class="col-md-3"><label class="form-label small text-secondary" for="category">Kategori</label>
                <select class="form-select" id="category" name="category"><option value="">Semua</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(($filters['category'] ?? null) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="status">Status</label>
                <select class="form-select" id="status" name="status"><option value="">Semua</option>
                    <option value="low" @selected(($filters['status'] ?? null) === 'low')>Stok menipis</option>
                    <option value="inactive" @selected(($filters['status'] ?? null) === 'inactive')>Nonaktif</option></select></div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-dark" type="submit"><i class="bi bi-funnel"></i> Filter</button>
                @can('ingredients.manage')<a class="btn btn-primary ms-auto" href="{{ route('inventory.ingredients.create') }}"><i class="bi bi-plus-lg"></i> Bahan</a>@endcan
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Bahan</th><th>Kategori</th><th class="text-end">Stok</th><th class="text-end">Minimum</th><th class="text-end">Biaya rata-rata</th><th class="text-end">Nilai stok</th><th>Supplier</th><th></th></tr></thead>
            <tbody>
            @forelse ($ingredients as $i)
                <tr>
                    <td class="fw-medium"><a href="{{ route('inventory.ingredients.show', $i) }}" class="text-decoration-none text-body">{{ $i->name }}</a>
                        <div class="small text-secondary"><code>{{ $i->code }}</code> @unless($i->is_active)<span class="badge badge-soft-secondary">Nonaktif</span>@endunless</div></td>
                    <td>{{ $i->category?->name ?? '—' }}</td>
                    <td class="text-end">@if ($i->isBelowMinimum())<span class="badge badge-soft-danger me-1">Menipis</span>@endif{{ \App\Support\Quantity::format($i->current_stock) }} {{ $i->baseUnit->code }}</td>
                    <td class="text-end text-secondary">{{ \App\Support\Quantity::format($i->min_stock) }}</td>
                    <td class="text-end">{{ \App\Support\Money::formatUnitCost($i->average_cost) }}/{{ $i->baseUnit->code }}</td>
                    <td class="text-end">{{ \App\Support\Money::format($i->stockValue()) }}</td>
                    <td class="small">{{ $i->defaultSupplier?->name ?? '—' }}</td>
                    <td class="text-end"><a class="btn btn-sm btn-light" href="{{ route('inventory.ingredients.show', $i) }}">Detail</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-secondary py-5">Belum ada bahan baku yang cocok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($ingredients->hasPages())<div class="card-body border-top">{{ $ingredients->links() }}</div>@endif
</div>
@endsection
