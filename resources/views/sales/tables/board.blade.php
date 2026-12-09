@extends('layouts.app')
@section('title', 'Papan Meja')
@section('subtitle', 'Status meja diperbarui otomatis oleh pesanan. Meja yang sudah lunas menunggu dibersihkan.')
@section('content')
@include('partials.form-errors')
@php
    $colors = ['available' => 'success', 'occupied' => 'danger', 'reserved' => 'warning', 'cleaning' => 'secondary'];
    $counts = $tables->countBy('status');
@endphp
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    @foreach ($statuses as $k => $label)<span class="badge badge-soft-{{ $colors[$k] }} fs-6 fw-normal">{{ $label }}: {{ $counts[$k] ?? 0 }}</span>@endforeach
    <a class="btn btn-sm btn-light ms-auto" href="{{ route('tables.index') }}"><i class="bi bi-gear"></i> Kelola daftar meja</a>
</div>
<div class="row g-3">
    @forelse ($tables as $t)
        @php($orders = $t->activeSessions->pluck('order')->filter())
        <div class="col-sm-6 col-lg-4 col-xxl-3">
            <div class="card h-100 border-{{ $colors[$t->status] ?? 'secondary' }}" style="border-width:2px">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><div class="fs-4 fw-bold">{{ $t->number }}</div><div class="small text-secondary">{{ $t->area ?? 'Tanpa area' }} · {{ $t->capacity }} kursi</div></div>
                        <span class="badge badge-soft-{{ $colors[$t->status] ?? 'secondary' }}">{{ $statuses[$t->status] ?? $t->status }}</span>
                    </div>
                    @foreach ($orders as $o)
                        @php($ks = app(\App\Services\Pos\KitchenService::class)->orderStatus($o->kitchenOrders))
                        <div class="border rounded p-2 mt-2 small">
                            <a href="{{ route('orders.show', $o) }}" class="fw-semibold">{{ $o->order_number }}</a> · {{ \App\Support\Money::format($o->grand_total) }}
                            <div class="text-secondary">Sejak {{ $o->submitted_at?->format('H:i') }}@if($ks) · dapur: {{ \App\Models\KitchenOrder::STATUSES[$ks] }}@endif</div>
                            @if ($o->dining_table_id === $t->id)
                            <form class="d-flex gap-1 mt-2" method="POST" action="{{ route('orders.move-table', $o) }}">@csrf
                                <select class="form-select form-select-sm" name="dining_table_id" required><option value="">Pindah ke…</option>
                                    @foreach ($tables->whereIn('status', ['available', 'reserved'])->where('id', '!=', $t->id) as $free)<option value="{{ $free->id }}">Meja {{ $free->number }}</option>@endforeach</select>
                                <button class="btn btn-sm btn-dark" type="submit">Pindah</button></form>
                            @php($targets = $openOrders->where('status', 'open')->where('id', '!=', $o->id))
                            @if ($o->status === 'open' && $targets->isNotEmpty())
                            <form class="d-flex gap-1 mt-1" method="POST" action="{{ route('orders.merge', $o) }}" data-confirm="Gabungkan {{ $o->order_number }} ke tagihan meja lain? Item akan dipindah ke tagihan tujuan.">@csrf
                                <select class="form-select form-select-sm" name="target_order_id" required><option value="">Gabung ke…</option>
                                    @foreach ($targets as $to)<option value="{{ $to->id }}">{{ $to->order_number }}@if($to->table) (Meja {{ $to->table->number }})@endif</option>@endforeach</select>
                                <button class="btn btn-sm btn-outline-dark" type="submit">Gabung</button></form>
                            @endif
                            @else
                                <div class="text-secondary">Digabung ke tagihan meja {{ $o->table?->number }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="card-footer bg-white d-flex gap-1 flex-wrap">
                    @if ($t->status === 'cleaning')
                        <form method="POST" action="{{ route('tables.status', $t) }}">@csrf @method('PUT')<input type="hidden" name="status" value="available"><button class="btn btn-sm btn-success" type="submit"><i class="bi bi-check2"></i> Selesai dibersihkan</button></form>
                    @elseif ($t->status === 'available')
                        <form method="POST" action="{{ route('tables.status', $t) }}">@csrf @method('PUT')<input type="hidden" name="status" value="reserved"><button class="btn btn-sm btn-outline-warning" type="submit"><i class="bi bi-bookmark"></i> Reservasi</button></form>
                        <form method="POST" action="{{ route('tables.status', $t) }}">@csrf @method('PUT')<input type="hidden" name="status" value="cleaning"><button class="btn btn-sm btn-outline-secondary" type="submit">Bersihkan</button></form>
                    @elseif ($t->status === 'reserved')
                        <form method="POST" action="{{ route('tables.status', $t) }}">@csrf @method('PUT')<input type="hidden" name="status" value="available"><button class="btn btn-sm btn-outline-success" type="submit">Batalkan reservasi</button></form>
                    @endif
                    <a class="btn btn-sm btn-light ms-auto" href="{{ route('tables.history', $t) }}"><i class="bi bi-clock-history"></i> Riwayat</a>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12"><div class="alert alert-light border">Belum ada meja aktif. <a href="{{ route('tables.index') }}">Tambahkan meja</a>.</div></div>
    @endforelse
</div>
<script>setTimeout(function () { if (!document.querySelector('form:focus-within')) { location.reload(); } }, 30000);</script>
@endsection
