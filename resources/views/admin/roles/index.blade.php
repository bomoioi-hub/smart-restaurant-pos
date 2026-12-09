@extends('layouts.app')
@section('title', 'Peran & Hak Akses')
@section('subtitle', 'Setiap pengguna memiliki satu peran; hak akses diatur per permission.')
@section('content')
<div class="card">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Peran</th><th>Deskripsi</th><th class="text-center">Pengguna</th><th class="text-center">Permission</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            @foreach ($roles as $role)
                <tr>
                    <td class="fw-medium">{{ $role->display_name }}<div class="small text-secondary"><code>{{ $role->name }}</code></div></td>
                    <td class="text-secondary">{{ $role->description }}</td>
                    <td class="text-center">{{ $role->users_count }}</td>
                    <td class="text-center">{{ $role->isSuperAdmin() ? 'Semua' : $role->permissions_count }}</td>
                    <td class="text-end">
                        @if ($role->isSuperAdmin())
                            <span class="badge badge-soft-secondary">Terkunci</span>
                        @else
                            <a class="btn btn-sm btn-light" href="{{ route('admin.roles.edit', $role) }}"><i class="bi bi-ui-checks"></i> Atur hak akses</a>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
