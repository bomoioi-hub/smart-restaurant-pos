@extends('layouts.app')
@section('title', 'Beranda')
@section('subtitle', 'Selamat datang, '.$user->name.'.')
@section('content')
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">Akun Anda</div>
            <div class="card-body">
                <dl class="row srp-kv mb-0">
                    <dt class="col-sm-4">Nama</dt><dd class="col-sm-8">{{ $user->name }}</dd>
                    <dt class="col-sm-4">Username</dt><dd class="col-sm-8">{{ $user->username }}</dd>
                    <dt class="col-sm-4">Peran</dt><dd class="col-sm-8"><span class="badge badge-soft-success">{{ $user->role?->display_name }}</span></dd>
                    <dt class="col-sm-4">Login terakhir</dt>
                    <dd class="col-sm-8">{{ $user->last_login_at?->translatedFormat('d F Y H:i') ?? '—' }} @if($user->last_login_ip)<span class="text-secondary">({{ $user->last_login_ip }})</span>@endif</dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">Status sistem</div>
            <div class="card-body">
                <dl class="row srp-kv mb-0">
                    @foreach ($system as $label => $value)
                        <dt class="col-6">{{ $label }}</dt><dd class="col-6">{{ $value }}</dd>
                    @endforeach
                </dl>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="alert alert-light border mb-0">
            <i class="bi bi-info-circle me-2 text-secondary"></i>
            Dashboard penjualan, kasir, dapur, dan inventori akan muncul di menu samping sesuai hak akses Anda ketika modulnya selesai dibangun.
            Saat ini aplikasi berada di versi {{ config('app.version') }} (fondasi sistem).
        </div>
    </div>
</div>
@endsection
