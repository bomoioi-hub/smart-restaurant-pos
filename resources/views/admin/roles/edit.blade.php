@extends('layouts.app')
@section('title', 'Hak Akses: '.$role->display_name)
@section('subtitle', $role->description)
@section('content')
@php($granted = $role->permissions->pluck('id')->all())
<form method="POST" action="{{ route('admin.roles.update', $role) }}">
    @csrf @method('PUT')
    <div class="row g-3">
        @foreach ($groups as $group => $permissions)
            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header">{{ $group }}</div>
                    <div class="card-body">
                        @foreach ($permissions as $permission)
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission->id }}" id="perm{{ $permission->id }}" @checked(in_array($permission->id, old('permissions', $granted)))>
                                <label class="form-check-label" for="perm{{ $permission->id }}">
                                    {{ $permission->display_name }}<br><code class="small">{{ $permission->name }}</code>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="d-flex gap-2 mt-4">
        <button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Simpan hak akses</button>
        <a class="btn btn-light" href="{{ route('admin.roles.index') }}">Batal</a>
    </div>
</form>
@endsection
