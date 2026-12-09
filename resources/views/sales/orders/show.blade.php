@extends('layouts.app')
@section('title', 'Pesanan '.$order->order_number)
@section('subtitle', \App\Models\Order::TYPES[$order->order_type].($order->table ? ' · Meja '.$order->table->number : '').' · kasir '.($order->cashier?->name ?? '—'))
@section('content')
@include('partials.form-errors')
@php($m = fn ($v) => \App\Support\Money::format($v))
<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-light" href="{{ route('orders.index') }}"><i class="bi bi-arrow-left"></i> Riwayat</a>
    <a class="btn btn-dark" target="_blank" href="{{ route('orders.receipt', $order) }}"><i class="bi bi-printer"></i> Struk</a>
    <a class="btn btn-light" href="{{ route('orders.receipt.pdf', $order) }}"><i class="bi bi-filetype-pdf"></i> PDF struk</a>
    <a class="btn btn-light" href="{{ route('orders.invoice.pdf', $order) }}"><i class="bi bi-file-earmark-text"></i> PDF invoice</a>
</div>
<div class="row g-3">
    <div class="col-xl-8">
        <div class="card mb-3">
            <div class="card-header d-flex">Item <span class="badge badge-soft-secondary ms-auto">{{ $order->statusLabel() }}</span></div>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Harga</th><th class="text-end">Diskon</th><th class="text-end">Jumlah</th><th class="text-end">HPP</th></tr></thead>
                <tbody>
                @foreach ($order->items as $i)
                    <tr><td>{{ $i->displayName() }}@foreach($i->modifiers as $mod)<div class="small text-secondary">+ {{ $mod->name }} ({{ $m($mod->price) }})</div>@endforeach
                            @if($i->notes)<div class="small fst-italic">{{ $i->notes }}</div>@endif
                            @if($i->refunded_quantity)<span class="badge badge-soft-danger">{{ $i->refunded_quantity }} direfund</span>@endif</td>
                        <td class="text-end">{{ $i->quantity }}</td><td class="text-end">{{ $m($i->unit_price + $i->modifiers_price) }}</td>
                        <td class="text-end">{{ $i->discount_amount ? '−'.$m($i->discount_amount) : '' }}</td><td class="text-end">{{ $m($i->line_total) }}</td>
                        <td class="text-end small text-secondary">{{ $m($i->cost_total) }}</td></tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="card-body border-top">
                <dl class="row srp-kv mb-0 offset-md-6">
                    <dt class="col-7">Subtotal</dt><dd class="col-5 text-end">{{ $m($order->subtotal) }}</dd>
                    @if($order->discount_amount)<dt class="col-7">Diskon transaksi</dt><dd class="col-5 text-end">−{{ $m($order->discount_amount) }}</dd>@endif
                    @if($order->service_charge_amount)<dt class="col-7">Service charge ({{ rtrim(rtrim($order->service_charge_rate, '0'), '.') }}%)</dt><dd class="col-5 text-end">{{ $m($order->service_charge_amount) }}</dd>@endif
                    @if($order->tax_amount)<dt class="col-7">Pajak ({{ rtrim(rtrim($order->tax_rate, '0'), '.') }}%)</dt><dd class="col-5 text-end">{{ $m($order->tax_amount) }}</dd>@endif
                    @if($order->rounding_amount)<dt class="col-7">Pembulatan</dt><dd class="col-5 text-end">{{ $m($order->rounding_amount) }}</dd>@endif
                    <dt class="col-7 fs-5 text-body">Total</dt><dd class="col-5 text-end fs-5 fw-bold">{{ $m($order->grand_total) }}</dd>
                    <dt class="col-7">Dibayar</dt><dd class="col-5 text-end">{{ $m($order->paid_total) }}</dd>
                    @if($order->change_total)<dt class="col-7">Kembalian</dt><dd class="col-5 text-end">{{ $m($order->change_total) }}</dd>@endif
                    @if($order->refunded_total)<dt class="col-7">Direfund</dt><dd class="col-5 text-end text-danger">−{{ $m($order->refunded_total) }}</dd>@endif
                </dl>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Riwayat pembayaran</div>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>Waktu</th><th>Jenis</th><th>Metode</th><th class="text-end">Nominal</th><th class="text-end">Diterima</th><th class="text-end">Kembali</th><th>Ref.</th><th>Oleh</th></tr></thead>
                <tbody>
                @forelse ($order->payments as $p)
                    <tr><td class="small">{{ $p->created_at->format('d/m H:i') }}</td><td>{{ $p->type === 'refund' ? 'Refund' : 'Bayar' }}</td><td>{{ $p->method->name }}</td>
                        <td class="text-end @if($p->type === 'refund') text-danger @endif">{{ $p->type === 'refund' ? '−' : '' }}{{ $m($p->amount) }}</td>
                        <td class="text-end">{{ $p->tendered_amount ? $m($p->tendered_amount) : '' }}</td><td class="text-end">{{ $p->change_amount ? $m($p->change_amount) : '' }}</td>
                        <td class="small">{{ $p->reference_no }}</td><td class="small">{{ $p->receiver?->name }}</td></tr>
                @empty
                    <tr><td colspan="8" class="text-secondary small text-center py-3">Belum ada pembayaran.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>

        @if ($order->refunds->isNotEmpty())
        <div class="card"><div class="card-header">Refund</div><ul class="list-group list-group-flush">
            @foreach ($order->refunds as $r)
                <li class="list-group-item"><b>{{ $r->refund_number }}</b> · {{ $m($r->amount) }} via {{ $r->method->name }} · {{ $r->restock ? 'bahan dikembalikan ke stok' : 'bahan tidak dikembalikan' }}
                    <div class="small text-secondary">{{ $r->created_at->translatedFormat('d M Y H:i') }} · oleh {{ $r->user?->name }} · disetujui {{ $r->authorization?->approver?->name ?? '—' }} · alasan: {{ $r->reason }}</div></li>
            @endforeach
        </ul></div>
        @endif
    </div>

    <div class="col-xl-4">
        <div class="card mb-3"><div class="card-body">
            <dl class="srp-kv mb-0">
                <dt>Dibuat</dt><dd>{{ $order->created_at->translatedFormat('d F Y H:i') }}</dd>
                @if($order->submitted_at)<dt>Dikirim ke dapur</dt><dd>{{ $order->submitted_at->format('H:i') }}</dd>@endif
                @if($order->paid_at)<dt>Lunas</dt><dd>{{ $order->paid_at->translatedFormat('d F Y H:i') }}</dd>@endif
                <dt>Pelanggan</dt><dd>{{ $order->customer?->name ?? $order->customer_name ?? '—' }}</dd>
                @if($order->discountAuthorization)<dt>Diskon disetujui</dt><dd>{{ $order->discountAuthorization->approver?->name }}</dd>@endif
                @if($order->parent)<dt>Hasil split dari</dt><dd><a href="{{ route('orders.show', $order->parent) }}">{{ $order->parent->order_number }}</a></dd>@endif
                @if($children->isNotEmpty())<dt>Dipisah menjadi</dt><dd>@foreach($children as $c)<a href="{{ route('orders.show', $c) }}">{{ $c->order_number }}</a> @endforeach</dd>@endif
                @if($order->voided_at)<dt>Dibatalkan</dt><dd class="text-danger">{{ $order->voided_at->format('d/m H:i') }} oleh {{ $order->voider?->name }} (disetujui {{ $order->voidAuthorization?->approver?->name }})<br>{{ $order->void_reason }}</dd>@endif
                @if($order->notes)<dt>Catatan</dt><dd>{{ $order->notes }}</dd>@endif
            </dl>
        </div></div>

        @if (in_array($order->status, ['held', 'open']) && $order->paid_total === 0)
        <div class="card mb-3 border-danger-subtle"><div class="card-header text-danger">Batalkan pesanan (void)</div><div class="card-body">
            <form method="POST" action="{{ route('orders.void', $order) }}" data-confirm="Batalkan pesanan {{ $order->order_number }}?">
                @csrf
                <input class="form-control mb-2" name="reason" placeholder="Alasan pembatalan" required maxlength="255">
                <select class="form-select mb-2" name="restock"><option value="auto">Otomatis sesuai status dapur (disarankan)</option><option value="1">Semua bahan dikembalikan ke stok</option><option value="0">Semua bahan terbuang (waste)</option></select>
                @include('sales.orders._approver', ['permission' => 'orders.void'])
                <button class="btn btn-danger mt-2 w-100" type="submit">Batalkan pesanan</button>
            </form>
        </div></div>
        @endif

        @if (in_array($order->status, ['paid', 'partially_refunded']))
        <div class="card"><div class="card-header">Refund</div><div class="card-body">
            <form method="POST" action="{{ route('orders.refund', $order) }}" data-confirm="Proses refund untuk pesanan {{ $order->order_number }}?">
                @csrf
                @foreach ($order->items as $i)
                    @if ($i->refundableQuantity() > 0)
                        <div class="d-flex align-items-center justify-content-between mb-2"><span class="small">{{ $i->displayName() }} <span class="text-secondary">(maks. {{ $i->refundableQuantity() }})</span></span>
                            <input type="number" class="form-control form-control-sm" style="width:80px" name="quantities[{{ $i->id }}]" min="0" max="{{ $i->refundableQuantity() }}" value="0"></div>
                    @endif
                @endforeach
                <input class="form-control mb-2" name="reason" placeholder="Alasan refund" required maxlength="255">
                <select class="form-select mb-2" name="payment_method_id">@foreach ($methods as $pm)<option value="{{ $pm->id }}">Dikembalikan via {{ $pm->name }}</option>@endforeach</select>
                <select class="form-select mb-2" name="restock"><option value="0">Bahan tidak dikembalikan (sudah dikonsumsi)</option><option value="1">Bahan dikembalikan ke stok</option></select>
                @include('sales.orders._approver', ['permission' => 'orders.refund'])
                <p class="small text-secondary mt-2">Nilai refund dihitung proporsional termasuk diskon, service charge, dan pajak. Refund tunai memerlukan shift yang terbuka.</p>
                <button class="btn btn-outline-danger w-100" type="submit">Proses refund</button>
            </form>
        </div></div>
        @endif
    </div>
</div>
@endsection
