@extends('layouts.app')
@section('title', 'Daftar Menu')
@section('subtitle', 'Harga jual, HPP resep dasar, dan margin per porsi.')
@section('content')
<div class="card">
    <div class="card-body border-bottom">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-4"><label class="form-label small text-secondary" for="q">Cari</label><input class="form-control" id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nama, SKU, atau barcode"></div>
            <div class="col-md-3"><label class="form-label small text-secondary" for="category">Kategori</label>
                <select class="form-select" id="category" name="category"><option value="">Semua kategori</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(($filters['category'] ?? null) == $c->id)>{{ $c->name }}</option>@endforeach
                </select></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="status">Status</label>
                <select class="form-select" id="status" name="status"><option value="">Semua</option>
                    <option value="available" @selected(($filters['status'] ?? null) === 'available')>Tersedia</option>
                    <option value="unavailable" @selected(($filters['status'] ?? null) === 'unavailable')>Tidak tersedia</option>
                    <option value="no_recipe" @selected(($filters['status'] ?? null) === 'no_recipe')>Belum ada resep</option>
                </select></div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-dark" type="submit"><i class="bi bi-funnel"></i> Filter</button>
                @can('menu.manage')<a class="btn btn-primary ms-auto" href="{{ route('menu.products.create') }}"><i class="bi bi-plus-lg"></i> Menu</a>@endcan
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th style="width:64px"></th><th>Menu</th><th>Kategori</th><th class="text-end">Harga</th><th class="text-end">HPP</th><th class="text-end">Margin</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            @forelse ($products as $p)
                @php($margin = $p->price - \App\Support\Money::toRupiah($p->cost_price))
                <tr>
                    <td>@if ($p->photoUrl())<img src="{{ $p->photoUrl() }}" alt="" class="rounded" style="width:48px;height:48px;object-fit:cover">@else<div class="rounded bg-light d-grid text-secondary" style="width:48px;height:48px;place-items:center"><i class="bi bi-image"></i></div>@endif</td>
                    <td class="fw-medium">{{ $p->name }}<div class="small text-secondary"><code>{{ $p->sku }}</code> · {{ $p->variants_count }} varian · {{ $p->modifiers_count }} topping/modifier</div></td>
                    <td>{{ $p->category?->name }}</td>
                    <td class="text-end">{{ \App\Support\Money::format($p->price) }}</td>
                    <td class="text-end">@if ($p->activeRecipe){{ \App\Support\Money::format($p->cost_price) }}@else<span class="badge badge-soft-warning">Belum ada resep</span>@endif</td>
                    <td class="text-end">@if ($p->activeRecipe && $p->price > 0)<span @class(['text-danger' => $margin < 0])>{{ \App\Support\Money::format($margin) }}</span><div class="small text-secondary">{{ number_format($margin / $p->price * 100, 1, ',', '.') }}%</div>@else — @endif</td>
                    <td>@if ($p->is_available)<span class="badge badge-soft-success">Tersedia</span>@else<span class="badge badge-soft-secondary">Tidak tersedia</span>@endif</td>
                    <td class="text-end text-nowrap">
                        @can('menu.manage')<a class="btn btn-sm btn-light" href="{{ route('menu.products.edit', $p) }}"><i class="bi bi-pencil"></i> Kelola</a>@endcan
                        @can('recipes.manage')<a class="btn btn-sm btn-light" href="{{ route('menu.recipes.edit', ['product', $p->id]) }}"><i class="bi bi-journal-richtext"></i> Resep</a>@endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-secondary py-5">Belum ada menu yang cocok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($products->hasPages())<div class="card-body border-top">{{ $products->links() }}</div>@endif
</div>
<p class="small text-secondary mt-2 mb-0">HPP dihitung dari resep dasar aktif dengan biaya rata-rata bergerak bahan saat ini. Margin = harga jual − HPP (sebelum pajak dan service charge).</p>
@endsection
