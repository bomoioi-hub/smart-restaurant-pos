@extends('layouts.app')
@section('title', $expense->exists ? 'Ubah Pengeluaran '.$expense->expense_number : 'Catat Pengeluaran')
@section('subtitle', $expense->exists && $expense->fromShift() ? 'Pengeluaran ini berasal dari kas shift: nominal, tanggal, dan metode terkunci.' : 'Isi sesuai bukti pembayaran (nota, kuitansi, atau bukti transfer).')
@section('content')
@php($locked = $expense->exists && $expense->fromShift())
<div class="mb-3"><a href="{{ route('finance.expenses.index') }}" class="text-decoration-none"><i class="bi bi-arrow-left"></i> Kembali</a></div>
@include('partials.form-errors')
<div class="card" style="max-width:720px"><div class="card-body">
    <form method="POST" action="{{ $expense->exists ? route('finance.expenses.update', $expense) : route('finance.expenses.store') }}" class="row g-3">
        @csrf @if ($expense->exists) @method('PUT') @endif
        <div class="col-md-4"><label class="form-label" for="expense_date">Tanggal</label><input class="form-control" type="date" id="expense_date" name="expense_date" max="{{ now()->toDateString() }}" value="{{ old('expense_date', $expense->expense_date?->toDateString()) }}" @disabled($locked) required></div>
        <div class="col-md-8"><label class="form-label" for="expense_category_id">Kategori</label>
            <select class="form-select" id="expense_category_id" name="expense_category_id" required><option value="">Pilih kategori</option>
                @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('expense_category_id', $expense->expense_category_id) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="col-md-6"><label class="form-label" for="amount">Nominal (Rp)</label><input class="form-control" id="amount" name="amount" inputmode="numeric" value="{{ old('amount', $expense->amount) }}" @disabled($locked) required></div>
        <div class="col-md-6"><label class="form-label" for="payment_method">Metode bayar</label>
            <select class="form-select" id="payment_method" name="payment_method" @disabled($locked)>@foreach (\App\Models\Expense::METHODS as $k => $v)<option value="{{ $k }}" @selected(old('payment_method', $expense->payment_method) === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="description">Keterangan</label><input class="form-control" id="description" name="description" maxlength="255" value="{{ old('description', $expense->description) }}" required placeholder="mis. Token listrik Desember"></div>
        <div class="col-md-6"><label class="form-label" for="reference_no">No. nota / bukti (opsional)</label><input class="form-control" id="reference_no" name="reference_no" maxlength="60" value="{{ old('reference_no', $expense->reference_no) }}"></div>
        <div class="col-12"><button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Simpan</button></div>
    </form>
</div></div>
@endsection
