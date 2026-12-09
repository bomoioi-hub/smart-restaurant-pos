@extends('layouts.app')
@section('title', $customer->name)
@section('subtitle', $customer->phone ?: 'Tanpa nomor telepon')
@section('content')
@php($M = fn ($v) => \App\Support\Money::format($v))
@php($D = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->timezone(config('app.timezone'))->translatedFormat('d M Y') : '—')
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <a href="{{ route('customers.index') }}" class="text-decoration-none me-auto"><i class="bi bi-arrow-left"></i> Daftar pelanggan</a>
    @can('customers.manage')
        <a class="btn btn-light" href="{{ route('customers.edit', $customer) }}"><i class="bi bi-pencil"></i> Ubah</a>
        <form method="POST" action="{{ route('customers.destroy', $customer) }}" data-confirm="Hapus {{ $customer->name }} dari daftar pelanggan? Riwayat pesanan tetap tersimpan.">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit"><i class="bi bi-trash"></i> Hapus</button></form>
    @endcan
</div>
<div class="row g-3 mb-3">
    @foreach (['Kunjungan' => $stats['visits'], 'Total belanja' => $M($stats['spend']), 'Rata-rata per kunjungan' => $stats['visits'] ? $M(intdiv($stats['spend'], $stats['visits'])) : '—', 'Pertama / terakhir' => $D($stats['first']).' / '.$D($stats['last'])] as $label => $value)
        <div class="col-6 col-xl-3"><div class="card h-100"><div class="card-body"><div class="small text-secondary">{{ $label }}</div><div class="fs-5 fw-semibold">{{ $value }}</div></div></div></div>
    @endforeach
</div>
<div class="row g-3">
    <div class="col-xl-4">
        <div class="card mb-3"><div class="card-header">Menu favorit</div><ul class="list-group list-group-flush">
            @forelse ($favorites as $f)<li class="list-group-item d-flex justify-content-between"><span>{{ $f->product_name }}</span><span class="text-secondary">{{ (int) $f->qty }}×</span></li>
            @empty<li class="list-group-item small text-secondary">Belum ada pembelian.</li>@endforelse
        </ul></div>
        @if ($customer->notes)<div class="card"><div class="card-header">Catatan</div><div class="card-body small">{{ $customer->notes }}</div></div>@endif
    </div>
    <div class="col-xl-8"><div class="card"><div class="card-header">Riwayat pesanan</div>
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>No.</th><th>Waktu</th><th>Status</th><th class="text-end">Total</th></tr></thead>
            <tbody>
            @forelse ($orders as $o)
                <tr><td>@can('orders.view')<a href="{{ route('orders.show', $o) }}">{{ $o->order_number }}</a>@else{{ $o->order_number }}@endcan</td>
                    <td class="small">{{ ($o->paid_at ?? $o->created_at)->translatedFormat('d M Y H:i') }}</td>
                    <td class="small">{{ \App\Models\Order::STATUSES[$o->status] ?? $o->status }}</td>
                    <td class="text-end">{{ $M($o->grand_total) }}@if($o->refunded_total)<div class="small text-danger">refund {{ $M($o->refunded_total) }}</div>@endif</td></tr>
            @empty
                <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada pesanan.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if ($orders->hasPages())<div class="card-body border-top">{{ $orders->links() }}</div>@endif
    </div></div>
</div>
@endsection
