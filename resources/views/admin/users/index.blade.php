@extends('layouts.app')
@section('title', 'Pengguna')
@section('subtitle', 'Akun yang dapat masuk ke aplikasi beserta perannya.')
@section('content')
<div class="card">
    <div class="card-body border-bottom">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-4">
                <label class="form-label small text-secondary" for="q">Cari</label>
                <input class="form-control" id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nama, username, atau email">
            </div>
            <div class="col-md-3">
                <label class="form-label small text-secondary" for="role">Peran</label>
                <select class="form-select" id="role" name="role">
                    <option value="">Semua peran</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" @selected(($filters['role'] ?? null) == $role->id)>{{ $role->display_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-secondary" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">Semua</option>
                    <option value="active" @selected(($filters['status'] ?? null) === 'active')>Aktif</option>
                    <option value="inactive" @selected(($filters['status'] ?? null) === 'inactive')>Nonaktif</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-dark" type="submit"><i class="bi bi-funnel"></i> Filter</button>
                <a class="btn btn-primary ms-auto" href="{{ route('admin.users.create') }}"><i class="bi bi-plus-lg"></i> Pengguna</a>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Nama</th><th>Username</th><th>Peran</th><th>Status</th><th>Login terakhir</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            @forelse ($users as $u)
                <tr>
                    <td class="fw-medium">{{ $u->name }}<div class="small text-secondary">{{ $u->email ?? '—' }}</div></td>
                    <td><code>{{ $u->username }}</code></td>
                    <td>{{ $u->role?->display_name }}</td>
                    <td>
                        @if ($u->is_active)<span class="badge badge-soft-success">Aktif</span>@else<span class="badge badge-soft-secondary">Nonaktif</span>@endif
                        @if ($u->must_change_password)<span class="badge badge-soft-warning">Wajib ganti password</span>@endif
                    </td>
                    <td class="small">{{ $u->last_login_at?->translatedFormat('d M Y H:i') ?? '—' }}</td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-light" href="{{ route('admin.users.edit', $u) }}"><i class="bi bi-pencil"></i> Ubah</a>
                        @unless ($u->is(auth()->user()))
                            <form class="d-inline" method="POST" action="{{ route('admin.users.destroy', $u) }}"
                                  data-confirm="Hapus pengguna {{ $u->name }}? Akun akan dinonaktifkan permanen, riwayatnya tetap tersimpan.">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button>
                            </form>
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-secondary py-5">Tidak ada pengguna yang cocok dengan filter.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($users->hasPages())<div class="card-body border-top">{{ $users->links() }}</div>@endif
</div>
@endsection
