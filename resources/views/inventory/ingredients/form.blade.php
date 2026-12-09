@extends('layouts.app')
@section('title', $ingredient->exists ? 'Ubah Bahan: '.$ingredient->name : 'Tambah Bahan Baku')
@section('content')
@include('partials.form-errors')
<div class="row"><div class="col-xl-9">
<form method="POST" action="{{ $ingredient->exists ? route('inventory.ingredients.update', $ingredient) : route('inventory.ingredients.store') }}" novalidate>
    @csrf @if ($ingredient->exists) @method('PUT') @endif
    <div class="card mb-3">
        <div class="card-header">Data bahan</div>
        <div class="card-body row g-3">
            <div class="col-md-3"><label class="form-label" for="code">Kode</label><input class="form-control text-uppercase @error('code') is-invalid @enderror" id="code" name="code" value="{{ old('code', $ingredient->code) }}" required maxlength="30"></div>
            <div class="col-md-5"><label class="form-label" for="name">Nama bahan</label><input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $ingredient->name) }}" required maxlength="150"></div>
            <div class="col-md-4"><label class="form-label" for="ingredient_category_id">Kategori</label>
                <select class="form-select" id="ingredient_category_id" name="ingredient_category_id"><option value="">Tanpa kategori</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('ingredient_category_id', $ingredient->ingredient_category_id) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label" for="base_unit_id">Satuan dasar</label>
                @if ($ingredient->exists)
                    <input class="form-control" value="{{ $ingredient->baseUnit->label() }}" disabled>
                    <div class="form-text">Tidak dapat diubah agar riwayat stok tetap bermakna.</div>
                @else
                    <select class="form-select @error('base_unit_id') is-invalid @enderror" id="base_unit_id" name="base_unit_id" required>
                        <option value="">Pilih</option>
                        @foreach ($baseUnits as $u)<option value="{{ $u->id }}" @selected(old('base_unit_id') == $u->id)>{{ $u->label() }}</option>@endforeach</select>
                    <div class="form-text">Stok, resep, dan biaya disimpan dalam satuan ini.</div>
                @endif
            </div>
            <div class="col-md-4"><label class="form-label" for="min_stock">Stok minimum</label><input class="form-control @error('min_stock') is-invalid @enderror" id="min_stock" name="min_stock" inputmode="decimal" value="{{ old('min_stock', $ingredient->exists ? rtrim(rtrim($ingredient->min_stock, '0'), '.') : 0) }}" required></div>
            <div class="col-md-4"><label class="form-label" for="max_stock">Stok maksimum <span class="small text-secondary">(opsional)</span></label><input class="form-control @error('max_stock') is-invalid @enderror" id="max_stock" name="max_stock" inputmode="decimal" value="{{ old('max_stock', $ingredient->max_stock !== null ? rtrim(rtrim($ingredient->max_stock, '0'), '.') : '') }}"></div>
            <div class="col-md-6"><label class="form-label" for="default_supplier_id">Supplier utama</label>
                <select class="form-select" id="default_supplier_id" name="default_supplier_id"><option value="">—</option>
                    @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('default_supplier_id', $ingredient->default_supplier_id) == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label" for="lead_time_days">Lead time (hari)</label><input type="number" min="0" max="365" class="form-control" id="lead_time_days" name="lead_time_days" value="{{ old('lead_time_days', $ingredient->lead_time_days) }}" placeholder="ikut supplier"></div>
            <div class="col-md-3 d-flex align-items-end"><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $ingredient->is_active))><label class="form-check-label" for="is_active">Aktif</label></div></div>
        </div>
    </div>
    @unless ($ingredient->exists)
    <div class="card mb-3">
        <div class="card-header">Stok awal <span class="small text-secondary fw-normal">(opsional)</span></div>
        <div class="card-body row g-3">
            <div class="col-md-4"><label class="form-label" for="opening_quantity">Jumlah</label><input class="form-control @error('opening_quantity') is-invalid @enderror" id="opening_quantity" name="opening_quantity" inputmode="decimal" value="{{ old('opening_quantity') }}" placeholder="mis. 2.5"></div>
            <div class="col-md-4"><label class="form-label" for="opening_unit_id">Satuan</label>
                <select class="form-select @error('opening_unit_id') is-invalid @enderror" id="opening_unit_id" name="opening_unit_id"><option value="">Pilih</option>
                    @foreach ($units as $u)<option value="{{ $u->id }}" @selected(old('opening_unit_id') == $u->id)>{{ $u->label() }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label" for="opening_price">Harga per satuan tsb. (Rp)</label><input class="form-control @error('opening_price') is-invalid @enderror" id="opening_price" name="opening_price" inputmode="numeric" value="{{ old('opening_price') }}" placeholder="mis. 250000"></div>
            <div class="col-12 form-text mt-0">Contoh: 2,5 kg kopi dengan harga Rp 250.000 per kg dicatat sebagai 2.500 g @ Rp 250/g dan menjadi biaya rata-rata awal. Stok berikutnya ditambah melalui menu Pembelian (PO) atau Penyesuaian Stok.</div>
        </div>
    </div>
    @endunless
    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Simpan</button>
        <a class="btn btn-light" href="{{ $ingredient->exists ? route('inventory.ingredients.show', $ingredient) : route('inventory.ingredients.index') }}">Batal</a>
    </div>
</form>
</div></div>
@endsection
