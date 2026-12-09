@extends('layouts.app')
@section('title', 'Pembelian (PO)')
@section('subtitle', 'Purchase order ke supplier. Stok baru bertambah setelah penerimaan barang divalidasi.')
@section('content')
<div class="card">
    <div class="card-body border-bottom">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-3"><label class="form-label small text-secondary" for="q">Cari</label><input class="form-control" id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="No. PO / faktur"></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="supplier_id">Supplier</label>
                <select class="form-select" id="supplier_id" name="supplier_id"><option value="">Semua</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(($filters['supplier_id'] ?? '') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="status">Status</label>
                <select class="form-select" id="status" name="status"><option value="">Semua</option>@foreach (\App\Models\Purchase::STATUSES as $k => $v)<option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="payment_status">Pembayaran</label>
                <select class="form-select" id="payment_status" name="payment_status"><option value="">Semua</option>@foreach (\App\Models\Purchase::PAYMENT_STATUSES as $k => $v)<option value="{{ $k }}" @selected(($filters['payment_status'] ?? '') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-3 d-flex gap-2"><button class="btn btn-dark" type="submit"><i class="bi bi-search"></i></button>
                @can('purchases.manage')<a class="btn btn-primary ms-auto" href="{{ route('purchasing.purchases.create') }}"><i class="bi bi-plus-lg"></i> Buat PO</a>@endcan</div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>No. PO</th><th>Supplier</th><th>Tanggal</th><th class="text-end">Total</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            @forelse ($purchases as $p)
                <tr>
                    <td class="fw-medium"><a href="{{ route('purchasing.purchases.show', $p) }}">{{ $p->po_number }}</a>@if($p->invoice_number)<div class="small text-secondary">Faktur {{ $p->invoice_number }}</div>@endif</td>
                    <td>{{ $p->supplier->name }}</td>
                    <td class="small">{{ $p->order_date->translatedFormat('d M Y') }}@if($p->expected_date)<div class="text-secondary">Estimasi {{ $p->expected_date->translatedFormat('d M') }}</div>@endif</td>
                    <td class="text-end">{{ \App\Support\Money::format($p->total_amount) }}</td>
                    <td>@include('purchasing.purchases._status', ['purchase' => $p])</td>
                    <td class="text-end"><a class="btn btn-sm btn-light" href="{{ route('purchasing.purchases.show', $p) }}">Detail</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-secondary py-5">Belum ada purchase order.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($purchases->hasPages())<div class="card-body border-top">{{ $purchases->links() }}</div>@endif
</div>
@endsection
