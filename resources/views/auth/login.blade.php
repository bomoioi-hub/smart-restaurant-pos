@extends('layouts.guest')
@section('title', 'Masuk')
@section('content')
<div class="srp-auth">
    <section class="srp-auth-hero">
        <div class="d-flex align-items-center gap-2 fw-bold">
            <span class="srp-avatar" style="background:var(--srp-emerald)"><i class="bi bi-cup-hot"></i></span>
            SMART RESTAURANT POS
        </div>
        <div>
            <h1>Kasir, dapur, dan stok<br>dalam satu sistem.</h1>
            <p class="text-white-50 mb-0">Point of Sale dan manajemen operasional kafe &amp; restoran.</p>
        </div>
        <small class="text-white-50">v{{ config('app.version') }}</small>
    </section>
    <section class="srp-auth-form">
        <div class="inner">
            <h2 class="h4 fw-bold mb-1">Masuk</h2>
            <p class="text-secondary mb-4">Gunakan username atau email akun Anda.</p>

            <form method="POST" action="{{ route('login.store') }}" novalidate>
                @csrf
                <div class="mb-3">
                    <label for="login" class="form-label">Username atau email</label>
                    <input id="login" name="login" type="text" value="{{ old('login') }}" autocomplete="username" autofocus required
                           class="form-control form-control-lg @error('login') is-invalid @enderror">
                    @error('login')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required
                           class="form-control form-control-lg @error('password') is-invalid @enderror">
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" name="remember" value="1" id="remember">
                    <label class="form-check-label" for="remember">Ingat saya di perangkat ini</label>
                </div>
                <button type="submit" class="btn btn-primary btn-lg w-100">Masuk</button>
            </form>
        </div>
    </section>
</div>
@endsection
