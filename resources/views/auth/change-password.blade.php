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
    @canany(['discounts.approve', 'orders.void', 'orders.refund'])
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">PIN persetujuan kasir</div>
            <div class="card-body">
                <p class="small text-secondary">PIN dipakai saat Anda menyetujui diskon, pembatalan, atau refund di perangkat kasir. Status: <b>{{ auth()->user()->pin_set_at ? 'sudah diatur '.auth()->user()->pin_set_at->translatedFormat('d M Y') : 'belum diatur' }}</b>.</p>
                @include('partials.form-errors', ['bagName' => 'pin'])
                <form method="POST" action="{{ route('password.pin.update') }}">
                    @csrf @method('PUT')
                    <div class="mb-3"><label class="form-label" for="pin_current_password">Password saat ini</label><input type="password" class="form-control" id="pin_current_password" name="current_password" required autocomplete="current-password"></div>
                    <div class="row g-2 mb-3">
                        <div class="col-6"><label class="form-label" for="pin">PIN baru (4–8 digit)</label><input type="password" inputmode="numeric" class="form-control" id="pin" name="pin" required autocomplete="off"></div>
                        <div class="col-6"><label class="form-label" for="pin_confirmation">Ulangi PIN</label><input type="password" inputmode="numeric" class="form-control" id="pin_confirmation" name="pin_confirmation" required autocomplete="off"></div>
                    </div>
                    <button class="btn btn-dark" type="submit"><i class="bi bi-shield-lock me-1"></i>Simpan PIN</button>
                </form>
            </div>
        </div>
    </div>
    @endcanany
</div>
@endsection
