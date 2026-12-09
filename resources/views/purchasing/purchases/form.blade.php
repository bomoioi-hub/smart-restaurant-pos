@extends('layouts.app')
@section('title', $purchase->exists ? 'Ubah '.$purchase->po_number : 'Buat Purchase Order')
@section('subtitle', 'PO disimpan sebagai draft dan masih bisa diubah sampai ditandai "sudah dipesan".')
@section('content')
@php
    $trim = fn ($v) => str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v;
    $rows = old('items') ?: $purchase->items->map(fn ($i) => [
        'ingredient_id' => $i->ingredient_id, 'unit_id' => $i->unit_id,
        'quantity' => $trim($i->quantity), 'unit_price' => $i->unit_price,
    ])->values()->all();
    if ($rows === []) { $rows = [['ingredient_id' => '', 'unit_id' => '', 'quantity' => '', 'unit_price' => '']]; }
@endphp
<div class="mb-3"><a href="{{ $purchase->exists ? route('purchasing.purchases.show', $purchase) : route('purchasing.purchases.index') }}" class="text-decoration-none"><i class="bi bi-arrow-left"></i> Kembali</a></div>
@include('partials.form-errors')
@if ($suppliers->isEmpty())<div class="alert alert-warning">Belum ada supplier aktif. <a href="{{ route('purchasing.suppliers.create') }}">Tambahkan supplier</a> dulu.</div>@endif
<form method="POST" action="{{ $purchase->exists ? route('purchasing.purchases.update', $purchase) : route('purchasing.purchases.store') }}">
    @csrf @if ($purchase->exists) @method('PUT') @endif
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-md-4"><label class="form-label" for="supplier_id">Supplier</label>
            <select class="form-select" id="supplier_id" name="supplier_id" required><option value="">Pilih supplier</option>
                @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id', $purchase->supplier_id) == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label" for="order_date">Tanggal PO</label><input class="form-control" type="date" id="order_date" name="order_date" value="{{ old('order_date', $purchase->order_date?->toDateString()) }}" required></div>
        <div class="col-md-2"><label class="form-label" for="expected_date">Estimasi datang</label><input class="form-control" type="date" id="expected_date" name="expected_date" value="{{ old('expected_date', $purchase->expected_date?->toDateString()) }}"></div>
        <div class="col-md-4"><label class="form-label" for="notes">Catatan</label><input class="form-control" id="notes" name="notes" maxlength="500" value="{{ old('notes', $purchase->notes) }}"></div>
    </div></div>
    <div class="card">
        <div class="card-header">Barang yang dipesan</div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table align-middle" id="poTable">
                    <thead><tr><th style="min-width:220px">Bahan</th><th style="width:130px">Jumlah</th><th style="width:120px">Satuan</th><th style="width:170px">Harga / satuan (Rp)</th><th class="text-end" style="width:150px">Subtotal</th><th style="width:48px"></th></tr></thead>
                    <tbody>
                    @foreach ($rows as $idx => $row)
                        <tr data-row>
                            <td><select class="form-select" name="items[{{ $idx }}][ingredient_id]" data-ingredient required><option value="">Pilih bahan</option>
                                @foreach ($ingredients as $ing)<option value="{{ $ing->id }}" @selected((string) $row['ingredient_id'] === (string) $ing->id)>{{ $ing->name }}</option>@endforeach</select></td>
                            <td><input class="form-control" name="items[{{ $idx }}][quantity]" value="{{ $row['quantity'] }}" inputmode="decimal" required data-qty></td>
                            <td><select class="form-select" name="items[{{ $idx }}][unit_id]" data-unit data-selected="{{ $row['unit_id'] }}" required></select></td>
                            <td><input class="form-control" name="items[{{ $idx }}][unit_price]" value="{{ $row['unit_price'] }}" inputmode="numeric" required data-price></td>
                            <td class="text-end" data-subtotal>—</td>
                            <td><button class="btn btn-sm btn-outline-danger" type="button" data-remove title="Hapus baris"><i class="bi bi-x-lg"></i></button></td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><th colspan="4" class="text-end">Total</th><th class="text-end" id="poTotal">—</th><th></th></tr></tfoot>
                </table>
            </div>
            <button class="btn btn-light" type="button" id="addRow"><i class="bi bi-plus-lg"></i> Tambah bahan</button>
            <p class="small text-secondary mt-2 mb-0">Harga diisi per satuan yang dipilih (mis. per kg). Desimal jumlah memakai titik (mis. 2.5).</p>
            <div class="mt-4"><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Simpan draft</button></div>
        </div>
    </div>
</form>
@endsection
@push('scripts')
<script>
(function () {
    'use strict';
    var unitOptions = @json($unitOptions);
    var table = document.querySelector('#poTable tbody');
    var fmt = new Intl.NumberFormat('id-ID');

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
    function totals() {
        var total = 0;
        table.querySelectorAll('[data-row]').forEach(function (row) {
            var q = parseFloat(row.querySelector('[data-qty]').value) || 0;
            var p = parseInt(row.querySelector('[data-price]').value, 10) || 0;
            var sub = Math.round(q * p); total += sub;
            row.querySelector('[data-subtotal]').textContent = 'Rp ' + fmt.format(sub);
        });
        document.getElementById('poTotal').textContent = 'Rp ' + fmt.format(total);
    }
    function renumber() {
        table.querySelectorAll('[data-row]').forEach(function (row, i) {
            row.querySelectorAll('[name]').forEach(function (el) { el.name = el.name.replace(/items\[\d+\]/, 'items[' + i + ']'); });
        });
    }
    table.addEventListener('change', function (e) { if (e.target.matches('[data-ingredient]')) { fillUnits(e.target.closest('[data-row]')); } });
    table.addEventListener('input', totals);
    table.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-remove]');
        if (btn && table.querySelectorAll('[data-row]').length > 1) { btn.closest('[data-row]').remove(); renumber(); totals(); }
    });
    document.getElementById('addRow').addEventListener('click', function () {
        var clone = table.querySelector('[data-row]').cloneNode(true);
        clone.querySelectorAll('input').forEach(function (el) { el.value = ''; });
        clone.querySelector('[data-ingredient]').value = '';
        clone.querySelector('[data-unit]').innerHTML = '';
        table.appendChild(clone); renumber(); totals();
    });
    table.querySelectorAll('[data-row]').forEach(fillUnits);
    totals();
})();
</script>
@endpush
