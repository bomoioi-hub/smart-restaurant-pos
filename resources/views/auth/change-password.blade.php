@extends('layouts.app')
@section('title', 'Ganti Password')
@section('subtitle', 'Minimal 8 karakter dan mengandung huruf serta angka.')
@section('content')
<div class="row">
    <div class="col-lg-6">
        @if (auth()->user()->must_change_password)
            <div class="alert alert-warning"><i class="bi bi-shield-exclamation me-2"></i>Akun Anda wajib mengganti password sebelum dapat memakai aplikasi.</div>
        @endif
        <div class="card">
            <div class="card-body">
                <form method="POST" action="{{ route('password.change.update') }}">
                    @csrf @method('PUT')
                    @foreach (['current_password' => 'Password saat ini', 'password' => 'Password baru', 'password_confirmation' => 'Ulangi password baru'] as $field => $label)
                        <div class="mb-3">
                            <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                            <input type="password" id="{{ $field }}" name="{{ $field }}" required
                                   autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}"
                                   class="form-control @error($field) is-invalid @enderror">
                            @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Simpan password</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
