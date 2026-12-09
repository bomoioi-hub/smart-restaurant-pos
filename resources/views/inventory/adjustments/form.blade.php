@extends('layouts.app')
@section('title', 'Penyesuaian Stok')
@section('subtitle', 'Untuk stok masuk/keluar di luar pembelian dan penjualan: barang rusak, terbuang, kedaluwarsa, atau koreksi. Alasan wajib diisi.')
@section('content')
@include('partials.form-errors')
<div class="row g-3">
    <div class="col-xl-5">
        <div class="card"><div class="card-body">
            <form method="POST" action="{{ route('inventory.adjustments.store') }}" class="row g-3" id="adjForm" data-confirm="Simpan penyesuaian stok ini? Catatan pergerakan stok tidak bisa dihapus.">@csrf
                <div class="col-12"><label class="form-label" for="type">Jenis</label>
                    <select class="form-select" id="type" name="type" required>@foreach ($types as $k => $v)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label" for="ingredient_id">Bahan</label>
                    <select class="form-select" id="ingredient_id" name="ingredient_id" required><option value="">Pilih bahan</option>
                        @foreach ($ingredients as $ing)<option value="{{ $ing->id }}" data-stock="{{ \App\Support\Quantity::format($ing->current_stock) }} {{ $ing->baseUnit->code }}" @selected((int) old('ingredient_id', $selected) === $ing->id)>{{ $ing->name }}</option>@endforeach</select>
                    <div class="form-text" id="stockInfo"></div></div>
                <div class="col-7"><label class="form-label" for="quantity">Jumlah</label><input class="form-control" id="quantity" name="quantity" inputmode="decimal" required value="{{ old('quantity') }}"></div>
                <div class="col-5"><label class="form-label" for="unit_id">Satuan</label><select class="form-select" id="unit_id" name="unit_id" data-selected="{{ old('unit_id') }}" required></select></div>
                <div class="col-12" id="priceBox"><label class="form-label" for="unit_price">Harga per satuan (Rp) <span class="text-secondary small">— kosongkan untuk memakai biaya rata-rata</span></label><input class="form-control" id="unit_price" name="unit_price" inputmode="numeric" value="{{ old('unit_price') }}"></div>
                <div class="col-12"><label class="form-label" for="reason">Alasan</label><input class="form-control" id="reason" name="reason" required minlength="3" maxlength="255" value="{{ old('reason') }}" placeholder="mis. Susu basi, tumpah saat dipindahkan"></div>
                <div class="col-12"><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Simpan</button></div>
            </form>
        </div></div>
        <p class="small text-secondary mt-2">Untuk menyamakan stok dengan hasil hitung fisik gunakan <a href="{{ route('inventory.opnames.index') }}">Stock Opname</a>. Barang dari supplier dicatat lewat <a href="{{ route('purchasing.purchases.index') }}">Pembelian</a>.</p>
    </div>
    <div class="col-xl-7">
        <div class="card">
            <div class="card-header">Penyesuaian terakhir</div>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>Waktu</th><th>Bahan</th><th>Jenis</th><th class="text-end">Jumlah</th><th>Alasan</th></tr></thead>
                <tbody>
                @forelse ($recent as $m)
                    <tr><td class="small text-nowrap">{{ $m->occurred_at->format('d/m H:i') }}<div class="text-secondary">{{ $m->user?->name }}</div></td>
                        <td>{{ $m->ingredient->name }}</td><td class="small">{{ $m->label() }}</td>
                        <td class="text-end text-nowrap @if(str_starts_with($m->quantity, '-')) text-danger @else text-success @endif">{{ str_starts_with($m->quantity, '-') ? '' : '+' }}{{ \App\Support\Quantity::format($m->quantity) }} {{ $m->ingredient->baseUnit->code }}</td>
                        <td class="small">{{ $m->reason }}</td></tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada penyesuaian.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script>
(function () {
    'use strict';
    var unitOptions = @json($unitOptions);
    var ing = document.getElementById('ingredient_id'), unit = document.getElementById('unit_id'), type = document.getElementById('type');
    function fill() {
        var selected = unit.dataset.selected || unit.value;
        unit.innerHTML = '';
        (unitOptions[ing.value] || []).forEach(function (u) {
            var o = document.createElement('option'); o.value = u.id; o.textContent = u.code;
            if (String(u.id) === String(selected)) { o.selected = true; }
            unit.appendChild(o);
        });
        unit.dataset.selected = '';
        var opt = ing.options[ing.selectedIndex];
        document.getElementById('stockInfo').textContent = opt && opt.dataset.stock ? 'Stok sekarang: ' + opt.dataset.stock : '';
    }
    function togglePrice() { document.getElementById('priceBox').style.display = type.value === 'adjustment_in' ? '' : 'none'; }
    ing.addEventListener('change', fill); type.addEventListener('change', togglePrice);
    fill(); togglePrice();
})();
</script>
@endpush
