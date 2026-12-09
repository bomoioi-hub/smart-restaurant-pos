@extends('layouts.app')
@section('title', 'Supplier')
@section('subtitle', 'Pemasok bahan baku. Purchase order dan penerimaan barang tersedia di Phase 5.')
@section('content')
<div class="card">
    <div class="card-body border-bottom">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-5"><label class="form-label small text-secondary" for="q">Cari</label><input class="form-control" id="q" name="q" value="{{ $q }}" placeholder="Nama atau telepon"></div>
            <div class="col-md-7 d-flex gap-2"><button class="btn btn-dark" type="submit"><i class="bi bi-search"></i> Cari</button>
                <a class="btn btn-primary ms-auto" href="{{ route('purchasing.suppliers.create') }}"><i class="bi bi-plus-lg"></i> Supplier</a></div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Supplier</th><th>Kontak</th><th class="text-center">Lead time</th><th class="text-center">Bahan</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            @forelse ($suppliers as $s)
                <tr>
                    <td class="fw-medium">{{ $s->name }}<div class="small text-secondary">{{ $s->address }}</div></td>
                    <td class="small">{{ $s->contact_person ?? '—' }}<div class="text-secondary">{{ $s->phone }} {{ $s->email }}</div></td>
                    <td class="text-center">{{ $s->lead_time_days }} hari</td>
                    <td class="text-center">{{ $s->ingredients_count }}</td>
                    <td>@if ($s->is_active)<span class="badge badge-soft-success">Aktif</span>@else<span class="badge badge-soft-secondary">Nonaktif</span>@endif</td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-light" href="{{ route('purchasing.suppliers.edit', $s) }}"><i class="bi bi-pencil"></i> Ubah</a>
                        <form class="d-inline" method="POST" action="{{ route('purchasing.suppliers.destroy', $s) }}" data-confirm="Hapus supplier {{ $s->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-secondary py-5">Belum ada supplier.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($suppliers->hasPages())<div class="card-body border-top">{{ $suppliers->links() }}</div>@endif
</div>
@endsection
