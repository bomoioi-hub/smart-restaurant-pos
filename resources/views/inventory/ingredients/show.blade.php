@extends('layouts.app')
@section('title', $ingredient->name)
@section('subtitle', 'Kode '.$ingredient->code.' · satuan dasar '.$ingredient->baseUnit->label())
@section('content')
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card mb-3"><div class="card-body">
            <dl class="row srp-kv mb-0">
                <dt class="col-6">Stok saat ini</dt><dd class="col-6 fw-semibold">{{ \App\Support\Quantity::format($ingredient->current_stock) }} {{ $ingredient->baseUnit->code }} @if($ingredient->isBelowMinimum())<span class="badge badge-soft-danger">Menipis</span>@endif</dd>
                <dt class="col-6">Biaya rata-rata</dt><dd class="col-6">{{ \App\Support\Money::formatUnitCost($ingredient->average_cost) }}/{{ $ingredient->baseUnit->code }}</dd>
                <dt class="col-6">Nilai persediaan</dt><dd class="col-6">{{ \App\Support\Money::format($ingredient->stockValue()) }}</dd>
                <dt class="col-6">Minimum / maksimum</dt><dd class="col-6">{{ \App\Support\Quantity::format($ingredient->min_stock) }} / {{ $ingredient->max_stock !== null ? \App\Support\Quantity::format($ingredient->max_stock) : '—' }}</dd>
                <dt class="col-6">Kategori</dt><dd class="col-6">{{ $ingredient->category?->name ?? '—' }}</dd>
                <dt class="col-6">Supplier utama</dt><dd class="col-6">{{ $ingredient->defaultSupplier?->name ?? '—' }}</dd>
                <dt class="col-6">Lead time</dt><dd class="col-6">{{ $ingredient->lead_time_days ?? $ingredient->defaultSupplier?->lead_time_days ?? '—' }} hari</dd>
                <dt class="col-6">Status</dt><dd class="col-6">{{ $ingredient->is_active ? 'Aktif' : 'Nonaktif' }}</dd>
            </dl>
            @can('ingredients.manage')
            <div class="d-flex gap-2 mt-3">
                <a class="btn btn-sm btn-light" href="{{ route('inventory.ingredients.edit', $ingredient) }}"><i class="bi bi-pencil"></i> Ubah</a>
                <form method="POST" action="{{ route('inventory.ingredients.destroy', $ingredient) }}" data-confirm="Hapus bahan {{ $ingredient->name }}? Riwayat stoknya tetap tersimpan.">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i> Hapus</button></form>
            </div>
            @endcan
            @can('stock.adjust')
            <a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('inventory.adjustments.create', ['ingredient' => $ingredient->id]) }}"><i class="bi bi-sliders"></i> Sesuaikan stok</a>
            @endcan
        </div></div>

        <div class="card mb-3" id="conversions">
            <div class="card-header">Konversi satuan</div>
            <div class="card-body">
                <p class="small text-secondary">Satuan yang dapat dipakai: @foreach($usableUnits as $u)<code>{{ $u->code }}</code>@if(!$loop->last), @endif @endforeach</p>
                @include('partials.form-errors', ['bagName' => 'conversion'])
                <ul class="list-unstyled">
                    @forelse ($ingredient->conversions as $c)
                        <li class="d-flex align-items-center border-bottom py-1">
                            <span>1 {{ $c->unit->code }} = {{ \App\Support\Quantity::format($c->factor_to_base, 6) }} {{ $ingredient->baseUnit->code }}</span>
                            @can('ingredients.manage')<form class="ms-auto" method="POST" action="{{ route('inventory.ingredients.conversions.destroy', [$ingredient, $c->id]) }}" data-confirm="Hapus konversi {{ $c->unit->code }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0" type="submit"><i class="bi bi-x-circle"></i></button></form>@endcan
                        </li>
                    @empty
                        <li class="small text-secondary">Belum ada konversi khusus.</li>
                    @endforelse
                </ul>
                @can('ingredients.manage')
                <form class="row g-2 align-items-end" method="POST" action="{{ route('inventory.ingredients.conversions.store', $ingredient) }}">
                    @csrf
                    <div class="col-5"><label class="form-label small" for="unit_id">1 satuan</label>
                        <select class="form-select form-select-sm" id="unit_id" name="unit_id" required>@foreach ($units as $u)<option value="{{ $u->id }}">{{ $u->code }}</option>@endforeach</select></div>
                    <div class="col-5"><label class="form-label small" for="factor_to_base">= … {{ $ingredient->baseUnit->code }}</label><input class="form-control form-control-sm" id="factor_to_base" name="factor_to_base" inputmode="decimal" required placeholder="mis. 1000"></div>
                    <div class="col-2"><button class="btn btn-sm btn-dark w-100" type="submit"><i class="bi bi-plus-lg"></i></button></div>
                </form>
                <p class="small text-secondary mt-2 mb-0">Contoh: 1 karton susu = 12000 ml; 1 butir telur = 60 g.</p>
                @endcan
            </div>
        </div>

        <div class="card">
            <div class="card-header">Dipakai di resep aktif</div>
            <ul class="list-group list-group-flush">
                @forelse ($usedIn as $r)
                    <li class="list-group-item small">{{ app(\App\Services\Menu\RecipeService::class)->label($r->recipeable) }} <span class="text-secondary">v{{ $r->version }}</span></li>
                @empty
                    <li class="list-group-item small text-secondary">Belum dipakai resep mana pun.</li>
                @endforelse
            </ul>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">Riwayat pergerakan stok (ledger)</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Waktu</th><th>Jenis</th><th class="text-end">Jumlah</th><th class="text-end">Harga/sat.</th><th class="text-end">Saldo</th><th>Pengguna</th><th class="srp-col-reason">Alasan</th></tr></thead>
                    <tbody>
                    @forelse ($movements as $m)
                        <tr>
                            <td class="small text-nowrap">{{ $m->occurred_at->translatedFormat('d M Y H:i') }}</td>
                            <td><span class="badge badge-soft-secondary">{{ $m->label() }}</span></td>
                            <td class="text-end @if(str_starts_with($m->quantity, '-')) text-danger @else text-success @endif">{{ str_starts_with($m->quantity, '-') ? '' : '+' }}{{ \App\Support\Quantity::format($m->quantity) }}</td>
                            <td class="text-end small">{{ \App\Support\Money::formatUnitCost($m->unit_cost) }}</td>
                            <td class="text-end">{{ \App\Support\Quantity::format($m->balance_after) }}</td>
                            <td class="small">{{ $m->user?->name ?? 'Sistem' }}</td>
                            <td class="small">{{ $m->reason }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">Belum ada pergerakan stok.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($movements->hasPages())<div class="card-body border-top">{{ $movements->links() }}</div>@endif
        </div>
    </div>
</div>
@endsection
