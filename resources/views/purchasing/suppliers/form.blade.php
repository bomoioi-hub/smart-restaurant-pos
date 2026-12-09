@extends('layouts.app')
@section('title', $supplier->exists ? 'Ubah Supplier' : 'Tambah Supplier')
@section('content')
@include('partials.form-errors')
<div class="row"><div class="col-xl-8"><div class="card"><div class="card-body">
<form method="POST" action="{{ $supplier->exists ? route('purchasing.suppliers.update', $supplier) : route('purchasing.suppliers.store') }}" novalidate>
    @csrf @if ($supplier->exists) @method('PUT') @endif
    <div class="row g-3">
        <div class="col-md-8"><label class="form-label" for="name">Nama supplier</label><input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $supplier->name) }}" required maxlength="150"></div>
        <div class="col-md-4"><label class="form-label" for="lead_time_days">Lead time (hari)</label><input type="number" min="0" max="365" class="form-control @error('lead_time_days') is-invalid @enderror" id="lead_time_days" name="lead_time_days" value="{{ old('lead_time_days', $supplier->lead_time_days) }}" required></div>
        <div class="col-md-4"><label class="form-label" for="contact_person">Nama kontak</label><input class="form-control" id="contact_person" name="contact_person" value="{{ old('contact_person', $supplier->contact_person) }}" maxlength="100"></div>
        <div class="col-md-4"><label class="form-label" for="phone">Telepon</label><input class="form-control @error('phone') is-invalid @enderror" id="phone" name="phone" value="{{ old('phone', $supplier->phone) }}" maxlength="30"></div>
        <div class="col-md-4"><label class="form-label" for="email">Email</label><input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email', $supplier->email) }}"></div>
        <div class="col-12"><label class="form-label" for="address">Alamat</label><input class="form-control" id="address" name="address" value="{{ old('address', $supplier->address) }}" maxlength="255"></div>
        <div class="col-12"><label class="form-label" for="notes">Catatan</label><textarea class="form-control" id="notes" name="notes" rows="2" maxlength="2000">{{ old('notes', $supplier->notes) }}</textarea></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $supplier->is_active))><label class="form-check-label" for="is_active">Aktif</label></div></div>
    </div>
    <div class="d-flex gap-2 mt-4"><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Simpan</button><a class="btn btn-light" href="{{ route('purchasing.suppliers.index') }}">Batal</a></div>
</form>
</div></div></div></div>
@endsection
