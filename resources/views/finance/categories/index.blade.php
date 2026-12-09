@extends('layouts.app')
@section('title', 'Kategori Pengeluaran')
@section('subtitle', 'Kategori yang tidak dipakai lagi cukup dinonaktifkan agar laporan lama tetap utuh.')
@section('content')
<div class="mb-3"><a href="{{ route('finance.expenses.index') }}" class="text-decoration-none"><i class="bi bi-arrow-left"></i> Pengeluaran</a></div>
@include('partials.form-errors')
<div class="row g-3">
    <div class="col-xl-4"><div class="card"><div class="card-header">Tambah kategori</div><div class="card-body">
        <form method="POST" action="{{ route('finance.categories.store') }}" class="row g-2">@csrf
            <div class="col-12"><label class="form-label" for="name">Nama</label><input class="form-control" id="name" name="name" maxlength="80" required></div>
            <div class="col-12"><label class="form-label" for="description">Keterangan</label><input class="form-control" id="description" name="description" maxlength="255"></div>
            <div class="col-12"><button class="btn btn-primary" type="submit">Tambah</button></div>
        </form>
    </div></div></div>
    <div class="col-xl-8"><div class="card"><ul class="list-group list-group-flush">
        @foreach ($categories as $c)
            <li class="list-group-item">
                <form method="POST" action="{{ route('finance.categories.update', $c) }}" class="row g-2 align-items-center">@csrf @method('PUT')
                    <div class="col-md-4"><input class="form-control form-control-sm" name="name" value="{{ $c->name }}" maxlength="80" required aria-label="Nama kategori" @readonly($c->name === \App\Models\ExpenseCategory::PETTY_CASH)></div>
                    <div class="col-md-4"><input class="form-control form-control-sm" name="description" value="{{ $c->description }}" maxlength="255" aria-label="Keterangan"></div>
                    <div class="col-md-2"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act{{ $c->id }}" @checked($c->is_active)><label class="form-check-label small" for="act{{ $c->id }}">Aktif</label></div></div>
                    <div class="col-md-2 text-end"><span class="small text-secondary me-2">{{ $c->expenses_count }}×</span><button class="btn btn-sm btn-light" type="submit">Simpan</button></div>
                </form>
            </li>
        @endforeach
    </ul></div></div>
</div>
@endsection
