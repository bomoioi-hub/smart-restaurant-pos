@extends('layouts.app')
@section('title', 'Kategori Menu')
@section('subtitle', 'Pengelompokan menu di halaman kasir. Urutan kecil tampil lebih dulu.')
@section('content')
@include('partials.form-errors')
<div class="row g-3">
    @can('menu.manage')
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">Tambah kategori</div>
            <div class="card-body">
                <form method="POST" action="{{ route('menu.categories.store') }}">
                    @csrf
                    <div class="mb-3"><label class="form-label" for="name">Nama</label><input class="form-control" id="name" name="name" value="{{ old('name') }}" required maxlength="100"></div>
                    <div class="mb-3"><label class="form-label" for="description">Deskripsi</label><input class="form-control" id="description" name="description" value="{{ old('description') }}" maxlength="255"></div>
                    <div class="mb-3"><label class="form-label" for="sort_order">Urutan</label><input type="number" min="0" class="form-control" id="sort_order" name="sort_order" value="{{ old('sort_order', 0) }}"></div>
                    <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" checked><label class="form-check-label" for="is_active">Aktif</label></div>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg"></i> Tambah</button>
                </form>
            </div>
        </div>
    </div>
    @endcan
    <div class="@can('menu.manage') col-lg-8 @else col-12 @endcan">
        <div class="card">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Nama</th><th class="text-center">Urutan</th><th class="text-center">Menu</th><th>Status</th>@can('menu.manage')<th class="text-end">Aksi</th>@endcan</tr></thead>
                    <tbody>
                    @forelse ($categories as $c)
                        <tr>
                            <td class="fw-medium">{{ $c->name }}<div class="small text-secondary">{{ $c->description }}</div></td>
                            <td class="text-center">{{ $c->sort_order }}</td>
                            <td class="text-center">{{ $c->products_count }}</td>
                            <td>@if ($c->is_active)<span class="badge badge-soft-success">Aktif</span>@else<span class="badge badge-soft-secondary">Nonaktif</span>@endif</td>
                            @can('menu.manage')
                            <td class="text-end text-nowrap">
                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#edit-cat-{{ $c->id }}"><i class="bi bi-pencil"></i> Ubah</button>
                                <form class="d-inline" method="POST" action="{{ route('menu.categories.destroy', $c) }}" data-confirm="Hapus kategori {{ $c->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button></form>
                            </td>
                            @endcan
                        </tr>
                        @can('menu.manage')
                        <tr class="collapse" id="edit-cat-{{ $c->id }}"><td colspan="5" class="bg-light">
                            <form class="row g-2 align-items-end" method="POST" action="{{ route('menu.categories.update', $c) }}">
                                @csrf @method('PUT')
                                <div class="col-md-4"><label class="form-label small">Nama</label><input class="form-control form-control-sm" name="name" value="{{ $c->name }}" required></div>
                                <div class="col-md-4"><label class="form-label small">Deskripsi</label><input class="form-control form-control-sm" name="description" value="{{ $c->description }}"></div>
                                <div class="col-md-1"><label class="form-label small">Urutan</label><input type="number" min="0" class="form-control form-control-sm" name="sort_order" value="{{ $c->sort_order }}"></div>
                                <div class="col-md-1"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($c->is_active)><label class="form-check-label small">Aktif</label></div></div>
                                <div class="col-md-2"><button class="btn btn-sm btn-primary w-100" type="submit">Simpan</button></div>
                            </form>
                        </td></tr>
                        @endcan
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-5">Belum ada kategori menu.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
