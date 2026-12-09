@extends('layouts.app')
@section('title', 'Meja')
@section('subtitle', 'Daftar meja untuk pesanan dine-in. Pindah dan gabung meja tersedia di Phase 4.')
@section('content')
@include('partials.form-errors')
<div class="row g-3">
    <div class="col-lg-4"><div class="card"><div class="card-header">Tambah meja</div><div class="card-body">
        <form method="POST" action="{{ route('tables.store') }}">@csrf
            <div class="row g-2"><div class="col-6"><label class="form-label small">Nomor</label><input class="form-control" name="number" required maxlength="20"></div>
                <div class="col-6"><label class="form-label small">Kapasitas</label><input type="number" class="form-control" name="capacity" value="4" min="1" max="50" required></div>
                <div class="col-12"><label class="form-label small">Area</label><input class="form-control" name="area" placeholder="mis. Indoor, Teras" maxlength="50"></div>
                <div class="col-12"><button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg"></i> Tambah</button></div></div>
        </form>
    </div></div></div>
    <div class="col-lg-8"><div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Nomor</th><th>Area</th><th class="text-center">Kapasitas</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
        @forelse ($tables as $t)
            <tr><td class="fw-medium">{{ $t->number }} @unless($t->is_active)<span class="badge badge-soft-secondary">Nonaktif</span>@endunless</td><td>{{ $t->area ?? '—' }}</td><td class="text-center">{{ $t->capacity }}</td>
                <td><span class="badge {{ $t->status === 'available' ? 'badge-soft-success' : 'badge-soft-warning' }}">{{ $statuses[$t->status] ?? $t->status }}</span></td>
                <td class="text-end text-nowrap"><button class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#t{{ $t->id }}" type="button"><i class="bi bi-pencil"></i></button>
                    <form class="d-inline" method="POST" action="{{ route('tables.destroy', $t) }}" data-confirm="Hapus meja {{ $t->number }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button></form></td></tr>
            <tr class="collapse" id="t{{ $t->id }}"><td colspan="5" class="bg-light">
                <form class="row g-2 align-items-end" method="POST" action="{{ route('tables.update', $t) }}">@csrf @method('PUT')
                    <div class="col-3"><input class="form-control form-control-sm" name="number" value="{{ $t->number }}" required></div>
                    <div class="col-3"><input class="form-control form-control-sm" name="area" value="{{ $t->area }}"></div>
                    <div class="col-2"><input type="number" class="form-control form-control-sm" name="capacity" value="{{ $t->capacity }}" min="1" max="50"></div>
                    <div class="col-2"><input type="hidden" name="is_active" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($t->is_active)><label class="form-check-label small">Aktif</label></div></div>
                    <div class="col-2"><button class="btn btn-sm btn-primary w-100" type="submit">Simpan</button></div>
                </form></td></tr>
        @empty
            <tr><td colspan="5" class="text-center text-secondary py-5">Belum ada meja.</td></tr>
        @endforelse
        </tbody>
    </table></div></div></div>
</div>
@endsection
