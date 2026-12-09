@extends('layouts.app')
@section('title', $purchase->po_number)
@section('subtitle', $purchase->supplier->name.' · '.$purchase->order_date->translatedFormat('d M Y'))
@section('content')
@php($Q = fn ($v) => \App\Support\Quantity::format($v))
@php($M = fn ($v) => \App\Support\Money::format($v))
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <a href="{{ route('purchasing.purchases.index') }}" class="text-decoration-none me-2"><i class="bi bi-arrow-left"></i> Daftar PO</a>
    @include('purchasing.purchases._status')
    <div class="ms-auto d-flex flex-wrap gap-2">
        <a class="btn btn-light" href="{{ route('purchasing.purchases.print', $purchase) }}" target="_blank"><i class="bi bi-printer"></i> Cetak PO</a>
        @can('purchases.manage')
            @if ($purchase->status === 'draft')
                <a class="btn btn-light" href="{{ route('purchasing.purchases.edit', $purchase) }}"><i class="bi bi-pencil"></i> Ubah</a>
                <form method="POST" action="{{ route('purchasing.purchases.order', $purchase) }}" data-confirm="Tandai PO ini sudah dikirim ke supplier? Setelah itu isi PO tidak bisa diubah.">@csrf<button class="btn btn-primary" type="submit"><i class="bi bi-send"></i> Tandai sudah dipesan</button></form>
            @endif
        @endcan
        @if (in_array($purchase->status, ['ordered', 'partially_received']))
            <a class="btn btn-success" href="{{ route('purchasing.receipts.create', $purchase) }}"><i class="bi bi-box-seam"></i> Terima barang</a>
        @endif
        @can('purchases.manage')
            @if (in_array($purchase->status, ['partially_received', 'received']))
                <a class="btn btn-outline-danger" href="{{ route('purchasing.returns.create', $purchase) }}"><i class="bi bi-arrow-return-left"></i> Retur</a>
            @endif
            @if (in_array($purchase->status, ['draft', 'ordered', 'partially_received']) && ! $purchase->receipts->contains('status', 'validated'))
                <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#cancelBox"><i class="bi bi-x-circle"></i> Batalkan</button>
            @endif
        @endcan
    </div>
</div>
<div class="collapse mb-3" id="cancelBox"><div class="card card-body">
    <form class="row g-2 align-items-end" method="POST" action="{{ route('purchasing.purchases.cancel', $purchase) }}" data-confirm="Batalkan PO {{ $purchase->po_number }}?">@csrf
        <div class="col-md-9"><label class="form-label" for="reason">Alasan pembatalan</label><input class="form-control" id="reason" name="reason" required maxlength="255"></div>
        <div class="col-md-3"><button class="btn btn-danger w-100" type="submit">Batalkan PO</button></div>
    </form>
</div></div>

<div class="row g-3">
    <div class="col-xl-8">
        <div class="card mb-3">
            <div class="card-header">Barang</div>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Bahan</th><th class="text-end">Dipesan</th><th class="text-end">Diterima</th><th class="text-end">Diretur</th><th class="text-end">Harga</th><th class="text-end">Subtotal</th></tr></thead>
                <tbody>
                @foreach ($purchase->items as $i)
                    <tr>
                        <td>{{ $i->ingredient->name }}<div class="small text-secondary">1 {{ $i->unit->code }} = {{ \App\Support\Quantity::format($i->factor_to_base, 6) }} {{ $i->ingredient->baseUnit->code }}</div></td>
                        <td class="text-end">{{ $Q($i->quantity) }} {{ $i->unit->code }}</td>
                        <td class="text-end @if($i->remainingQuantity()->isPositive() && $purchase->status !== 'draft') text-warning @endif">{{ $Q($i->received_quantity) }}</td>
                        <td class="text-end">{{ (float) $i->returned_quantity > 0 ? $Q($i->returned_quantity) : '—' }}</td>
                        <td class="text-end small">{{ $M($i->unit_price) }}/{{ $i->unit->code }}</td>
                        <td class="text-end">{{ $M($i->line_total) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><th colspan="5" class="text-end">Total PO</th><th class="text-end">{{ $M($purchase->total_amount) }}</th></tr></tfoot>
            </table></div>
            @if ($purchase->notes)<div class="card-body border-top small"><strong>Catatan:</strong> {{ $purchase->notes }}</div>@endif
        </div>

        <div class="card mb-3">
            <div class="card-header">Penerimaan barang</div>
            <ul class="list-group list-group-flush">
            @forelse ($purchase->receipts as $r)
                <li class="list-group-item">
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <strong>{{ $r->receipt_number }}</strong>
                        <span class="badge badge-soft-{{ ['draft' => 'warning', 'validated' => 'success', 'cancelled' => 'secondary'][$r->status] }}">{{ ['draft' => 'Menunggu validasi', 'validated' => 'Divalidasi', 'cancelled' => 'Dibatalkan'][$r->status] }}</span>
                        <span class="small text-secondary">{{ $r->received_date->translatedFormat('d M Y') }} · diterima {{ $r->receiver?->name }}@if($r->validator) · divalidasi {{ $r->validator->name }}@endif @if($r->delivery_note) · SJ {{ $r->delivery_note }}@endif</span>
                        @if ($r->status === 'draft')
                            <div class="ms-auto d-flex gap-2">
                                @can('purchases.receive')<form method="POST" action="{{ route('purchasing.receipts.validate', $r) }}" data-confirm="Validasi penerimaan {{ $r->receipt_number }}? Stok akan bertambah dan tidak bisa dibatalkan (gunakan retur bila ada kesalahan).">@csrf<button class="btn btn-sm btn-success" type="submit"><i class="bi bi-check2-circle"></i> Validasi</button></form>@endcan
                                @can('purchases.manage')<form method="POST" action="{{ route('purchasing.receipts.cancel', $r) }}" data-confirm="Batalkan draft penerimaan ini?">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Batalkan</button></form>@endcan
                            </div>
                        @endif
                    </div>
                    <div class="small mt-1">@foreach ($r->items as $ri){{ $ri->purchaseItem->ingredient->name }} {{ $Q($ri->quantity) }}@if($ri->expiry_date) (ED {{ $ri->expiry_date->format('d/m/Y') }})@endif{{ $loop->last ? '' : ' · ' }}@endforeach</div>
                </li>
            @empty
                <li class="list-group-item text-secondary small">Belum ada penerimaan.</li>
            @endforelse
            </ul>
        </div>

        @if ($purchase->returns->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header">Retur ke supplier</div>
            <ul class="list-group list-group-flush">
            @foreach ($purchase->returns as $rt)
                <li class="list-group-item"><strong>{{ $rt->return_number }}</strong> <span class="small text-secondary">{{ $rt->return_date->translatedFormat('d M Y') }} · {{ $rt->creator?->name }}</span> <span class="float-end">{{ $M($rt->amount) }}</span>
                    <div class="small">{{ $rt->reason }}</div>
                    <div class="small text-secondary">@foreach ($rt->items as $ri){{ $ri->purchaseItem->ingredient->name }} {{ $Q($ri->quantity) }}{{ $loop->last ? '' : ' · ' }}@endforeach</div></li>
            @endforeach
            </ul>
        </div>
        @endif
    </div>

    <div class="col-xl-4">
        <div class="card mb-3">
            <div class="card-header">Ringkasan utang</div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-7">Nilai barang diterima</dt><dd class="col-5 text-end">{{ $M($purchase->receivedValue()) }}</dd>
                    <dt class="col-7">Retur</dt><dd class="col-5 text-end">− {{ $M($purchase->returned_amount) }}</dd>
                    <dt class="col-7">Sudah dibayar</dt><dd class="col-5 text-end">− {{ $M($purchase->paid_amount) }}</dd>
                    <dt class="col-7 fs-6">Sisa utang</dt><dd class="col-5 text-end fs-6 fw-semibold">{{ $M($purchase->amountDue()) }}</dd>
                </dl>
                <p class="small text-secondary mt-2 mb-0">Utang dihitung dari barang yang sudah diterima, bukan dari total PO.</p>
            </div>
        </div>

        @can('purchases.manage')
        @if ($purchase->status !== 'cancelled')
        <div class="card mb-3">
            <div class="card-header">Faktur supplier</div>
            <div class="card-body">
                <form method="POST" action="{{ route('purchasing.purchases.invoice', $purchase) }}" class="row g-2">@csrf @method('PUT')
                    <div class="col-12"><label class="form-label small" for="invoice_number">No. faktur</label><input class="form-control form-control-sm" id="invoice_number" name="invoice_number" maxlength="60" value="{{ old('invoice_number', $purchase->invoice_number) }}"></div>
                    <div class="col-6"><label class="form-label small" for="invoice_date">Tgl faktur</label><input class="form-control form-control-sm" type="date" id="invoice_date" name="invoice_date" value="{{ old('invoice_date', $purchase->invoice_date?->toDateString()) }}"></div>
                    <div class="col-6"><label class="form-label small" for="due_date">Jatuh tempo</label><input class="form-control form-control-sm" type="date" id="due_date" name="due_date" value="{{ old('due_date', $purchase->due_date?->toDateString()) }}"></div>
                    <div class="col-12"><button class="btn btn-sm btn-light" type="submit">Simpan faktur</button></div>
                </form>
            </div>
        </div>
        @if ($purchase->amountDue() > 0)
        <div class="card mb-3">
            <div class="card-header">Catat pembayaran</div>
            <div class="card-body">
                @include('partials.form-errors')
                <form method="POST" action="{{ route('purchasing.payments.store', $purchase) }}" class="row g-2" data-confirm="Catat pembayaran ke {{ $purchase->supplier->name }}? Pembayaran tidak bisa dihapus.">@csrf
                    <div class="col-12"><label class="form-label small" for="amount">Nominal (Rp)</label><input class="form-control" id="amount" name="amount" inputmode="numeric" required value="{{ old('amount', $purchase->amountDue()) }}"></div>
                    <div class="col-6"><label class="form-label small" for="method">Metode</label><select class="form-select form-select-sm" id="method" name="method">@foreach ($methods as $k => $v)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="col-6"><label class="form-label small" for="paid_date">Tanggal</label><input class="form-control form-control-sm" type="date" id="paid_date" name="paid_date" required value="{{ old('paid_date', now()->toDateString()) }}"></div>
                    <div class="col-12"><label class="form-label small" for="reference_no">No. referensi / bukti transfer</label><input class="form-control form-control-sm" id="reference_no" name="reference_no" maxlength="60" value="{{ old('reference_no') }}"></div>
                    <div class="col-12"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-cash-coin"></i> Simpan pembayaran</button></div>
                </form>
            </div>
        </div>
        @endif
        @endif
        @endcan

        <div class="card mb-3">
            <div class="card-header">Riwayat pembayaran</div>
            <ul class="list-group list-group-flush">
            @forelse ($purchase->payments as $pay)
                <li class="list-group-item small d-flex justify-content-between"><span>{{ $pay->payment_number }}<div class="text-secondary">{{ $pay->paid_date->translatedFormat('d M Y') }} · {{ $methods[$pay->method] }}@if($pay->reference_no) · {{ $pay->reference_no }}@endif · {{ $pay->payer?->name }}</div></span><span class="fw-medium text-nowrap ms-2">{{ $M($pay->amount) }}</span></li>
            @empty
                <li class="list-group-item text-secondary small">Belum ada pembayaran.</li>
            @endforelse
            </ul>
        </div>
        <div class="small text-secondary">Dibuat oleh {{ $purchase->creator?->name }} · {{ $purchase->created_at->translatedFormat('d M Y H:i') }}@if($purchase->ordered_at) · dipesan {{ $purchase->ordered_at->translatedFormat('d M Y H:i') }}@endif</div>
    </div>
</div>
@endsection
