@extends('layouts.app')
@section('title', $customer->exists ? 'Ubah Pelanggan' : 'Tambah Pelanggan')
@section('content')
<div class="mb-3"><a href="{{ $customer->exists ? route('customers.show', $customer) : route('customers.index') }}" class="text-decoration-none"><i class="bi bi-arrow-left"></i> Kembali</a></div>
@include('partials.form-errors')
<div class="card" style="max-width:640px"><div class="card-body">
    <form method="POST" action="{{ $customer->exists ? route('customers.update', $customer) : route('customers.store') }}" class="row g-3">
        @csrf @if ($customer->exists) @method('PUT') @endif
        <div class="col-md-7"><label class="form-label" for="name">Nama</label><input class="form-control" id="name" name="name" maxlength="100" required value="{{ old('name', $customer->name) }}"></div>
        <div class="col-md-5"><label class="form-label" for="phone">Telepon (opsional)</label><input class="form-control" id="phone" name="phone" maxlength="30" value="{{ old('phone', $customer->phone) }}" inputmode="tel"></div>
        <div class="col-12"><label class="form-label" for="notes">Catatan (mis. alergi atau preferensi)</label><textarea class="form-control" id="notes" name="notes" rows="3" maxlength="1000">{{ old('notes', $customer->notes) }}</textarea>
            <div class="form-text">Simpan hanya catatan yang diperlukan untuk melayani pelanggan.</div></div>
        <div class="col-12"><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Simpan</button></div>
    </form>
</div></div>
@endsection
