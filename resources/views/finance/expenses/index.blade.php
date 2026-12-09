@extends('layouts.app')
@section('title', 'Pengeluaran')
@section('subtitle', 'Biaya operasional seperti gaji, sewa, dan listrik. Pembelian bahan baku tidak dicatat di sini karena biayanya masuk HPP saat bahan terjual.')
@section('content')
@php($M = fn ($v) => \App\Support\Money::format($v))
<div class="card mb-3">
    <div class="card-body">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-2"><label class="form-label small text-secondary" for="from">Dari</label><input class="form-control" type="date" id="from" name="from" value="{{ $filters['from'] }}"></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="to">Sampai</label><input class="form-control" type="date" id="to" name="to" value="{{ $filters['to'] }}"></div>
            <div class="col-md-3"><label class="form-label small text-secondary" for="category_id">Kategori</label>
                <select class="form-select" id="category_id" name="category_id"><option value="">Semua</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(($filters['category_id'] ?? '') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="status">Status</label>
                <select class="form-select" id="status" name="status"><option value="">Semua</option><option value="recorded" @selected(($filters['status'] ?? '') === 'recorded')>Berlaku</option><option value="cancelled" @selected(($filters['status'] ?? '') === 'cancelled')>Dibatalkan</option></select></div>
            <div class="col-md-3 d-flex gap-2"><button class="btn btn-dark" type="submit"><i class="bi bi-funnel"></i> Filter</button>
                <a class="btn btn-primary ms-auto" href="{{ route('finance.expenses.create') }}"><i class="bi bi-plus-lg"></i> Catat</a></div>
        </form>
    </div>
    <div class="card-body border-top d-flex flex-wrap gap-3 align-items-center">
        <div><span class="text-secondary">Total berlaku</span> <strong class="fs-5 ms-1">{{ $M($total) }}</strong></div>
        @foreach ($byCategory->take(6) as $row)<span class="small"><span class="text-secondary">{{ $row->category->name }}:</span> {{ $M((int) $row->total) }}</span>@endforeach
        <a class="small ms-auto" href="{{ route('finance.categories.index') }}">Kelola kategori</a>
    </div>
</div>
<div class="card">
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Tanggal</th><th>No.</th><th>Kategori</th><th>Keterangan</th><th>Metode</th><th class="text-end">Nominal</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
        @forelse ($expenses as $e)
            <tr @class(['text-secondary' => $e->status === 'cancelled'])>
                <td class="text-nowrap">{{ $e->expense_date->translatedFormat('d M Y') }}</td>
                <td class="small">{{ $e->expense_number }}@if($e->fromShift())<div><span class="badge badge-soft-secondary">dari shift</span></div>@endif</td>
                <td>{{ $e->category->name }}</td>
                <td>{{ $e->description }}@if($e->reference_no)<div class="small text-secondary">Bukti: {{ $e->reference_no }}</div>@endif
                    @if ($e->status === 'cancelled')<div class="small"><span class="badge badge-soft-danger">Dibatalkan</span> {{ $e->cancel_reason }}</div>@endif
                    <div class="small text-secondary">{{ $e->creator?->name }}</div></td>
                <td class="small">{{ \App\Models\Expense::METHODS[$e->payment_method] ?? $e->payment_method }}</td>
                <td class="text-end text-nowrap @if($e->status === 'cancelled') text-decoration-line-through @endif">{{ $M($e->amount) }}</td>
                <td class="text-end text-nowrap">
                    @if ($e->status === 'recorded')
                        <a class="btn btn-sm btn-light" href="{{ route('finance.expenses.edit', $e) }}">Ubah</a>
                        @unless ($e->fromShift())
                            <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#cancel{{ $e->id }}">Batalkan</button>
                        @endunless
                    @endif
                </td>
            </tr>
            @if ($e->status === 'recorded' && ! $e->fromShift())
            <tr class="collapse" id="cancel{{ $e->id }}"><td colspan="7" class="bg-light">
                <form class="row g-2" method="POST" action="{{ route('finance.expenses.cancel', $e) }}" data-confirm="Batalkan pengeluaran {{ $e->expense_number }}? Catatan tetap tersimpan sebagai dibatalkan.">@csrf
                    <div class="col-md-9"><input class="form-control form-control-sm" name="reason" required minlength="3" maxlength="255" placeholder="Alasan pembatalan" aria-label="Alasan pembatalan"></div>
                    <div class="col-md-3"><button class="btn btn-sm btn-danger w-100" type="submit">Batalkan pengeluaran</button></div>
                </form>
            </td></tr>
            @endif
        @empty
            <tr><td colspan="7" class="text-center text-secondary py-5">Belum ada pengeluaran pada periode ini.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if ($expenses->hasPages())<div class="card-body border-top">{{ $expenses->links() }}</div>@endif
</div>
@endsection
