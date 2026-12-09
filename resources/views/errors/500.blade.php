@extends('layouts.guest')
@section('title', 'Terjadi kesalahan')
@section('content')
<div class="min-vh-100 d-grid" style="place-items:center">
    <div class="text-center p-4">
        <div class="display-4 fw-bold text-secondary">500</div>
        <h1 class="h4 fw-bold mt-2">Terjadi kesalahan</h1>
        <p class="text-secondary">Kesalahan tak terduga di server. Kejadian ini tercatat di log.</p>
        <a class="btn btn-primary" href="{{ url('/') }}"><i class="bi bi-house me-1"></i>Ke beranda</a>
    </div>
</div>
@endsection
