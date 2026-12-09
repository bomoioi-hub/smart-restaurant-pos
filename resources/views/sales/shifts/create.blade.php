@extends('layouts.app')
@section('title', 'Buka Shift')
@section('subtitle', 'Hitung uang di laci kasir sebelum mulai melayani.')
@section('content')
@include('partials.form-errors')
<div class="row"><div class="col-lg-5"><div class="card"><div class="card-body">
    <form method="POST" action="{{ route('shifts.store') }}">
        @csrf
        <label class="form-label" for="opening_cash">Modal awal (Rp)</label>
        <input class="form-control form-control-lg mb-3" id="opening_cash" name="opening_cash" inputmode="numeric" value="{{ old('opening_cash') }}" required autofocus placeholder="mis. 300000">
        <label class="form-label" for="opening_note">Catatan</label>
        <input class="form-control mb-3" id="opening_note" name="opening_note" maxlength="255" value="{{ old('opening_note') }}">
        <button class="btn btn-primary btn-lg w-100" type="submit"><i class="bi bi-unlock"></i> Buka shift &amp; mulai kasir</button>
    </form>
</div></div></div></div>
@endsection
