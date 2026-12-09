@extends('layouts.app')
@section('title', 'Shift '.$shift->user?->name)
@section('subtitle', 'Dibuka '.$shift->opened_at->translatedFormat('d F Y H:i').($shift->closed_at ? ' · ditutup '.$shift->closed_at->translatedFormat('d F Y H:i') : ' · sedang berjalan'))
@section('content')
@include('partials.form-errors')
@php($m = fn ($v) => \App\Support\Money::format($v))
<div class="d-flex gap-2 mb-3 d-print-none">
    @if ($shift->isOpen() && $isOwner)<a class="btn btn-primary" href="{{ route('pos.index') }}"><i class="bi bi-display"></i> Ke kasir</a>@endif
    <button class="btn btn-light" onclick="window.print()" type="button"><i class="bi bi-printer"></i> Cetak laporan shift</button>
</div>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card"><div class="card-header">Rekap kas</div><div class="card-body">
            <dl class="row srp-kv mb-0">
                <dt class="col-7">Modal awal</dt><dd class="col-5 text-end">{{ $m($summary['opening_cash']) }}</dd>
                <dt class="col-7">Penjualan tunai</dt><dd class="col-5 text-end">+{{ $m($summary['cash_sales']) }}</dd>
                <dt class="col-7">Refund tunai</dt><dd class="col-5 text-end">−{{ $m($summary['cash_refunds']) }}</dd>
                <dt class="col-7">Kas masuk</dt><dd class="col-5 text-end">+{{ $m($summary['cash_in']) }}</dd>
                <dt class="col-7">Kas keluar</dt><dd class="col-5 text-end">−{{ $m($summary['cash_out']) }}</dd>
                <dt class="col-7">Pengeluaran kas</dt><dd class="col-5 text-end">−{{ $m($summary['expense']) }}</dd>
                <dt class="col-7 text-body fw-bold">Kas seharusnya</dt><dd class="col-5 text-end fw-bold">{{ $m($summary['expected_cash']) }}</dd>
                @if (! $shift->isOpen())
                    <dt class="col-7">Kas aktual</dt><dd class="col-5 text-end">{{ $m($shift->actual_cash) }}</dd>
                    <dt class="col-7">Selisih kas</dt><dd class="col-5 text-end fw-bold @if($shift->cash_difference < 0) text-danger @endif">{{ $m($shift->cash_difference) }}</dd>
                @endif
                <dt class="col-7 mt-2">Penjualan non-tunai</dt><dd class="col-5 text-end mt-2">{{ $m($summary['non_cash_sales']) }}</dd>
                <dt class="col-7">Refund non-tunai</dt><dd class="col-5 text-end">{{ $m($summary['non_cash_refunds']) }}</dd>
                <dt class="col-7">Pesanan lunas / masih terbuka</dt><dd class="col-5 text-end">{{ $summary['orders_paid'] }} / {{ $summary['orders_open'] }}</dd>
            </dl>
        </div></div>
        <div class="card mt-3"><div class="card-header">Per metode pembayaran</div><ul class="list-group list-group-flush">
            @forelse ($payments as $p)
                <li class="list-group-item d-flex justify-content-between"><span>{{ $p->method->name }} · {{ $p->type === 'refund' ? 'refund' : 'pembayaran' }} ({{ $p->cnt }})</span><span>{{ $m($p->total) }}</span></li>
            @empty
                <li class="list-group-item small text-secondary">Belum ada transaksi.</li>
            @endforelse
        </ul></div>
    </div>
    <div class="col-lg-6">
        @if ($shift->isOpen() && $isOwner)
        <div class="card mb-3 d-print-none"><div class="card-header">Kas masuk / keluar</div><div class="card-body">
            <form class="row g-2" method="POST" action="{{ route('shifts.transactions.store', $shift) }}">
                @csrf
                <div class="col-md-4"><select class="form-select" name="type" id="shiftTxType" aria-label="Jenis">@foreach ($types as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-4"><input class="form-control" name="amount" inputmode="numeric" placeholder="Nominal" required aria-label="Nominal"></div>
                <div class="col-md-4"><input class="form-control" name="description" placeholder="Keterangan" required maxlength="255" aria-label="Keterangan"></div>
                <div class="col-md-6 d-none" id="shiftTxCategory"><select class="form-select" name="expense_category_id" aria-label="Kategori pengeluaran">
                    @foreach ($expenseCategories as $c)<option value="{{ $c->id }}" @selected($c->name === \App\Models\ExpenseCategory::PETTY_CASH)>{{ $c->name }}</option>@endforeach</select>
                    <div class="form-text">Pengeluaran kas otomatis masuk ke daftar Pengeluaran dengan kategori ini.</div></div>
                <div class="col-12"><button class="btn btn-dark" type="submit">Catat</button></div>
            </form>
        </div></div>
        @endif
        <div class="card mb-3"><div class="card-header">Transaksi kas</div><ul class="list-group list-group-flush">
            @forelse ($shift->transactions as $t)
                <li class="list-group-item d-flex justify-content-between"><span>{{ $types[$t->type] }} · {{ $t->description }}<div class="small text-secondary">{{ $t->created_at->format('H:i') }} · {{ $t->user?->name }}</div></span><span>{{ $t->type === 'cash_in' ? '+' : '−' }}{{ $m($t->amount) }}</span></li>
            @empty
                <li class="list-group-item small text-secondary">Belum ada transaksi kas.</li>
            @endforelse
        </ul></div>
        @if ($shift->isOpen())
        <div class="card border-warning-subtle d-print-none"><div class="card-header">Tutup shift</div><div class="card-body">
            @if ($summary['orders_open'] > 0)<div class="alert alert-warning small">Masih ada {{ $summary['orders_open'] }} pesanan belum dibayar pada shift ini. Pesanan tersebut tetap bisa dibayar di shift berikutnya.</div>@endif
            <form method="POST" action="{{ route('shifts.close', $shift) }}" data-confirm="Tutup shift sekarang? Pastikan uang di laci sudah dihitung.">
                @csrf @method('PUT')
                <label class="form-label" for="actual_cash">Uang tunai aktual di laci (Rp)</label>
                <input class="form-control form-control-lg mb-2" id="actual_cash" name="actual_cash" inputmode="numeric" required>
                <input class="form-control mb-3" name="closing_note" placeholder="Catatan (opsional)" maxlength="255">
                <button class="btn btn-warning w-100" type="submit"><i class="bi bi-lock"></i> Tutup shift</button>
            </form>
        </div></div>
        @endif
    </div>
</div>
@endsection
@push('scripts')
<script>
(function () {
    var type = document.getElementById('shiftTxType'), box = document.getElementById('shiftTxCategory');
    if (!type || !box) { return; }
    function toggle() { box.classList.toggle('d-none', type.value !== 'expense'); }
    type.addEventListener('change', toggle); toggle();
})();
</script>
@endpush
