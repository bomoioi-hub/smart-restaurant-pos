@extends('layouts.app')
@section('title', 'Kategori Bahan')
@section('content')
@include('partials.form-errors')
<div class="row g-3">
    @can('ingredients.manage')
    <div class="col-lg-4"><div class="card"><div class="card-header">Tambah kategori</div><div class="card-body">
        <form method="POST" action="{{ route('inventory.categories.store') }}">@csrf
            <div class="mb-3"><label class="form-label" for="name">Nama</label><input class="form-control" id="name" name="name" required maxlength="100" placeholder="mis. Susu & olahan"></div>
            <button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg"></i> Tambah</button>
        </form>
    </div></div></div>
    @endcan
    <div class="col-lg-8"><div class="card"><div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Nama</th><th class="text-center">Jumlah bahan</th>@can('ingredients.manage')<th class="text-end">Aksi</th>@endcan</tr></thead>
            <tbody>
            @forelse ($categories as $c)
                <tr>
                    <td>@can('ingredients.manage')
                        <form class="d-flex gap-2" method="POST" action="{{ route('inventory.categories.update', $c) }}">@csrf @method('PUT')
                            <input class="form-control form-control-sm" name="name" value="{{ $c->name }}" required maxlength="100"><button class="btn btn-sm btn-light" type="submit">Simpan</button></form>
                        @else {{ $c->name }} @endcan</td>
                    <td class="text-center">{{ $c->ingredients_count }}</td>
                    @can('ingredients.manage')<td class="text-end"><form method="POST" action="{{ route('inventory.categories.destroy', $c) }}" data-confirm="Hapus kategori {{ $c->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button></form></td>@endcan
                </tr>
            @empty
                <tr><td colspan="3" class="text-center text-secondary py-5">Belum ada kategori bahan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div></div>
</div>
@endsection
