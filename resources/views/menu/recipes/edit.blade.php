@extends('layouts.app')
@section('title', 'Resep: '.$label)
@section('subtitle', 'Menyimpan resep membuat versi baru; versi lama tetap tersimpan untuk riwayat penjualan.')
@section('content')
@php
    // Angka input memakai titik desimal (format HTML); nol di belakang koma dibuang.
    $trim = fn ($v) => str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v;
    $rows = old('items') ?: ($active?->items->map(fn ($i) => [
        'ingredient_id' => $i->ingredient_id,
        'quantity' => $trim($i->quantity),
        'unit_id' => $i->unit_id,
        'waste_percentage' => (float) $i->waste_percentage > 0 ? $trim($i->waste_percentage) : '',
    ])->values()->all() ?? []);
    if ($rows === []) { $rows = [['ingredient_id' => '', 'quantity' => '', 'unit_id' => '', 'waste_percentage' => '']]; }
@endphp
<div class="mb-3"><a href="{{ route('menu.products.edit', $product) }}" class="text-decoration-none"><i class="bi bi-arrow-left"></i> Kembali ke {{ $product->name }}</a></div>
@include('partials.form-errors')
<div class="row g-3">
    <div class="col-xl-8">
        <div class="card">
            <div class="card-header">Bahan per 1 porsi</div>
            <div class="card-body">
                @if ($ingredients->isEmpty())
                    <div class="alert alert-warning">Belum ada bahan baku aktif. <a href="{{ route('inventory.ingredients.create') }}">Tambahkan bahan</a> terlebih dahulu.</div>
                @endif
                <form method="POST" action="{{ route('menu.recipes.update', [$type, $owner->id]) }}" id="recipeForm">
                    @csrf @method('PUT')
                    <div class="table-responsive">
                        <table class="table align-middle" id="recipeTable">
                            <thead><tr><th style="min-width:220px">Bahan</th><th style="width:140px">Jumlah</th><th style="width:130px">Satuan</th><th style="width:120px">Waste %</th><th style="width:48px"></th></tr></thead>
                            <tbody>
                            @foreach ($rows as $idx => $row)
                                <tr data-row>
                                    <td><select class="form-select" name="items[{{ $idx }}][ingredient_id]" data-ingredient required>
                                        <option value="">Pilih bahan</option>
                                        @foreach ($ingredients as $ing)<option value="{{ $ing->id }}" @selected((string) $row['ingredient_id'] === (string) $ing->id)>{{ $ing->name }} ({{ $ing->baseUnit->code }})</option>@endforeach
                                    </select></td>
                                    <td><input class="form-control" name="items[{{ $idx }}][quantity]" value="{{ $row['quantity'] }}" inputmode="decimal" required placeholder="0"></td>
                                    <td><select class="form-select" name="items[{{ $idx }}][unit_id]" data-unit data-selected="{{ $row['unit_id'] }}" required></select></td>
                                    <td><input class="form-control" name="items[{{ $idx }}][waste_percentage]" value="{{ $row['waste_percentage'] ?? '' }}" inputmode="decimal" placeholder="0"></td>
                                    <td><button class="btn btn-sm btn-outline-danger" type="button" data-remove title="Hapus baris"><i class="bi bi-x-lg"></i></button></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <button class="btn btn-light" type="button" id="addRow"><i class="bi bi-plus-lg"></i> Tambah bahan</button>
                    <div class="mt-3"><label class="form-label" for="notes">Catatan perubahan</label>
                        <input class="form-control" id="notes" name="notes" maxlength="255" value="{{ old('notes') }}" placeholder="mis. Gula dikurangi atas permintaan pelanggan"></div>
                    <div class="d-flex gap-2 mt-4">
                        <button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Simpan sebagai versi {{ ($history->max('version') ?? 0) + 1 }}</button>
                    </div>
                    <p class="small text-secondary mt-2 mb-0">Gunakan titik untuk desimal (mis. 0.15). Waste menambah kebutuhan bahan: jumlah × (1 + waste%).</p>
                </form>
                @if ($active && $type !== 'product')
                    <form class="mt-3" method="POST" action="{{ route('menu.recipes.destroy', [$type, $owner->id]) }}" data-confirm="Nonaktifkan resep ini? {{ $type === 'variant' ? 'Varian akan kembali memakai resep dasar menu.' : 'Topping/modifier tidak akan mengurangi bahan.' }}">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Nonaktifkan resep</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card mb-3">
            <div class="card-header">Recipe costing (versi aktif)</div>
            <div class="card-body">
                @if ($active)
                    <table class="table table-sm mb-2">
                        <thead><tr><th>Bahan</th><th class="text-end">Kebutuhan</th><th class="text-end">Biaya</th></tr></thead>
                        <tbody>
                        @foreach ($breakdown as $row)
                            <tr><td class="small">{{ $row['item']->ingredient->name }}<div class="text-secondary">@ {{ \App\Support\Money::formatUnitCost($row['unit_cost']) }}/{{ $row['item']->ingredient->baseUnit->code }}</div></td>
                                <td class="text-end small">{{ \App\Support\Quantity::format($row['required']) }} {{ $row['item']->ingredient->baseUnit->code }}</td>
                                <td class="text-end small">{{ \App\Support\Money::format($row['cost']) }}</td></tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th colspan="2">HPP per porsi</th><th class="text-end">{{ \App\Support\Money::format($cost) }}</th></tr></tfoot>
                    </table>
                    <p class="small text-secondary mb-0">Memakai biaya rata-rata bergerak bahan saat ini. Bahan yang belum pernah dibeli atau diberi stok awal berbiaya Rp 0.</p>
                @else
                    <p class="text-secondary mb-0">Belum ada resep aktif.</p>
                @endif
            </div>
        </div>
        <div class="card">
            <div class="card-header">Riwayat versi</div>
            <ul class="list-group list-group-flush">
                @forelse ($history as $r)
                    <li class="list-group-item d-flex justify-content-between align-items-start">
                        <div><a href="{{ route('menu.recipes.show', [$type, $owner->id, $r]) }}">Versi {{ $r->version }}</a> @if($r->is_active)<span class="badge badge-soft-success">Aktif</span>@endif
                            <div class="small text-secondary">{{ $r->created_at->translatedFormat('d M Y H:i') }} · {{ $r->creator?->name ?? '—' }} · {{ $r->items_count }} bahan</div>
                            @if($r->notes)<div class="small">{{ $r->notes }}</div>@endif</div>
                    </li>
                @empty
                    <li class="list-group-item text-secondary small">Belum ada versi.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script>
(function () {
    'use strict';
    var unitOptions = @json($unitOptions);
    var table = document.querySelector('#recipeTable tbody');

    function fillUnits(row) {
        var ing = row.querySelector('[data-ingredient]').value;
        var select = row.querySelector('[data-unit]');
        var selected = select.dataset.selected || select.value;
        select.innerHTML = '';
        (unitOptions[ing] || []).forEach(function (u) {
            var opt = document.createElement('option');
            opt.value = u.id; opt.textContent = u.code;
            if (String(u.id) === String(selected)) { opt.selected = true; }
            select.appendChild(opt);
        });
        select.dataset.selected = '';
    }

    function renumber() {
        table.querySelectorAll('[data-row]').forEach(function (row, i) {
            row.querySelectorAll('[name]').forEach(function (el) {
                el.name = el.name.replace(/items\[\d+\]/, 'items[' + i + ']');
            });
        });
    }

    table.addEventListener('change', function (e) {
        if (e.target.matches('[data-ingredient]')) { fillUnits(e.target.closest('[data-row]')); }
    });
    table.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-remove]');
        if (!btn) { return; }
        if (table.querySelectorAll('[data-row]').length > 1) { btn.closest('[data-row]').remove(); renumber(); }
    });
    document.getElementById('addRow').addEventListener('click', function () {
        var clone = table.querySelector('[data-row]').cloneNode(true);
        clone.querySelectorAll('input').forEach(function (el) { el.value = ''; });
        clone.querySelector('[data-ingredient]').value = '';
        clone.querySelector('[data-unit]').innerHTML = '';
        table.appendChild(clone);
        renumber();
    });
    table.querySelectorAll('[data-row]').forEach(fillUnits);
})();
</script>
@endpush
