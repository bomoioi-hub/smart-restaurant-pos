@extends('layouts.app')
@section('title', 'Riwayat Pesanan')
@section('subtitle', 'Semua pesanan beserta status pembayaran, pembatalan, dan refund.')
@section('content')
<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="card"><div class="card-body"><div class="small text-secondary">Pesanan lunas</div><div class="fs-4 fw-bold">{{ number_format($summary['count'], 0, ',', '.') }}</div></div></div></div>
    <div class="col-md-4"><div class="card"><div class="card-body"><div class="small text-secondary">Total tagihan pesanan lunas</div><div class="fs-4 fw-bold">{{ \App\Support\Money::format($summary['gross']) }}</div></div></div></div>
    <div class="col-md-4"><div class="card"><div class="card-body"><div class="small text-secondary">Total refund</div><div class="fs-4 fw-bold text-danger">{{ \App\Support\Money::format($summary['refunded']) }}</div></div></div></div>
</div>
<div class="card">
    <div class="card-body border-bottom">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-3"><label class="form-label small text-secondary" for="q">Cari</label><input class="form-control" id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="No. pesanan atau nama"></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="from">Dari</label><input type="date" class="form-control" id="from" name="from" value="{{ $filters['from'] }}"></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="to">Sampai</label><input type="date" class="form-control" id="to" name="to" value="{{ $filters['to'] }}"></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="status">Status</label>
                <select class="form-select" id="status" name="status"><option value="">Semua</option>@foreach (\App\Models\Order::STATUSES as $k => $v)<option value="{{ $k }}" @selected(($filters['status'] ?? null) === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="type">Jenis</label>
                <select class="form-select" id="type" name="type"><option value="">Semua</option>@foreach (\App\Models\Order::TYPES as $k => $v)<option value="{{ $k }}" @selected(($filters['type'] ?? null) === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-1"><button class="btn btn-dark w-100" type="submit"><i class="bi bi-funnel"></i></button></div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>No. pesanan</th><th>Waktu</th><th>Jenis</th><th>Kasir</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Dibayar</th><th></th></tr></thead>
            <tbody>
            @forelse ($orders as $o)
                <tr>
                    <td class="fw-medium">{{ $o->order_number }}@if($o->customer_name)<div class="small text-secondary">{{ $o->customer_name }}</div>@endif</td>
                    <td class="small">{{ $o->created_at->translatedFormat('d M Y H:i') }}</td>
                    <td class="small">{{ \App\Models\Order::TYPES[$o->order_type] }}@if($o->table) · Meja {{ $o->table->number }}@endif</td>
                    <td class="small">{{ $o->cashier?->name }}</td>
                    <td>@php($badge = ['paid' => 'success', 'open' => 'warning', 'held' => 'secondary', 'void' => 'danger', 'refunded' => 'danger', 'partially_refunded' => 'warning'][$o->status] ?? 'secondary')
                        <span class="badge badge-soft-{{ $badge }}">{{ $o->statusLabel() }}</span></td>
                    <td class="text-end">{{ \App\Support\Money::format($o->grand_total) }}</td>
                    <td class="text-end">{{ \App\Support\Money::format($o->paid_total) }}</td>
                    <td class="text-end"><a class="btn btn-sm btn-light" href="{{ route('orders.show', $o) }}">Detail</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-secondary py-5">Tidak ada pesanan pada periode ini.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($orders->hasPages())<div class="card-body border-top">{{ $orders->links() }}</div>@endif
</div>
@endsection
