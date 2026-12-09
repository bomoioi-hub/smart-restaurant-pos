@extends('layouts.app')
@section('title', 'Stock Opname '.$opname->number)
@section('subtitle', 'Tanggal hitung '.$opname->count_date->translatedFormat('d M Y').' · '.\App\Models\StockOpname::STATUSES[$opname->status])
@section('content')
@php($Q = fn ($v) => \App\Support\Quantity::format($v))
@php($draft = $opname->status === 'draft')
@php($trim = fn ($v) => $v === null ? '' : (str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v))
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <a href="{{ route('inventory.opnames.index') }}" class="text-decoration-none me-2"><i class="bi bi-arrow-left"></i> Daftar opname</a>
    <a class="btn btn-light ms-auto" target="_blank" href="{{ route('inventory.opnames.print', $opname) }}"><i class="bi bi-printer"></i> Cetak lembar hitung</a>
    @if ($draft)
        <form method="POST" action="{{ route('inventory.opnames.cancel', $opname) }}" data-confirm="Batalkan stock opname ini? Stok tidak berubah.">@csrf<button class="btn btn-outline-danger" type="submit">Batalkan</button></form>
    @endif
</div>
@include('partials.form-errors')
<form method="POST" action="{{ route('inventory.opnames.update', $opname) }}" id="opnameForm">@csrf @method('PUT')
<div class="card">
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Bahan</th><th class="text-end">Stok sistem{{ $draft ? ' (saat dibuat)' : '' }}</th><th style="width:170px">Hitung fisik</th>
            @unless ($draft)<th class="text-end">Selisih</th><th class="text-end">Nilai selisih</th>@endunless<th style="width:220px">Catatan</th></tr></thead>
        <tbody>
        @foreach ($opname->items->sortBy(fn ($i) => $i->ingredient->name) as $item)
            @php($unit = $item->ingredient->baseUnit->code)
            <tr>
                <td>{{ $item->ingredient->name }}<div class="small text-secondary">{{ $item->ingredient->category?->name }}</div></td>
                <td class="text-end">{{ $Q($item->system_qty) }} {{ $unit }}</td>
                <td>@if ($draft)<div class="input-group input-group-sm"><input class="form-control" name="counts[{{ $item->id }}][counted_qty]" inputmode="decimal" value="{{ old("counts.{$item->id}.counted_qty", $trim($item->counted_qty)) }}"><span class="input-group-text">{{ $unit }}</span></div>
                    @else {{ $Q($item->counted_qty) }} {{ $unit }} @endif</td>
                @unless ($draft)
                    <td class="text-end @if((float) $item->difference < 0) text-danger @elseif((float) $item->difference > 0) text-success @endif">{{ (float) $item->difference > 0 ? '+' : '' }}{{ $Q($item->difference) }}</td>
                    <td class="text-end">{{ \App\Support\Money::format(\App\Support\Money::toRupiah((string) $item->value_difference)) }}</td>
                @endunless
                <td>@if ($draft)<input class="form-control form-control-sm" name="counts[{{ $item->id }}][notes]" maxlength="255" value="{{ old("counts.{$item->id}.notes", $item->notes) }}">@else<span class="small">{{ $item->notes }}</span>@endif</td>
            </tr>
        @endforeach
        </tbody>
        @unless ($draft)
            @php($totalValue = $opname->items->sum(fn ($i) => (float) $i->value_difference))
            <tfoot><tr><th colspan="4" class="text-end">Total nilai selisih</th><th class="text-end">{{ \App\Support\Money::format((int) round($totalValue)) }}</th><th></th></tr></tfoot>
        @endunless
    </table></div>
    @if ($draft)
        <div class="card-body border-top d-flex flex-wrap gap-2 align-items-center">
            <button class="btn btn-light" type="submit"><i class="bi bi-save me-1"></i>Simpan sementara</button>
            <button class="btn btn-primary" type="submit" name="finalize" value="1" data-confirm-click="Finalkan stock opname? Stok sistem akan disamakan dengan hasil hitung, dan tidak bisa dibatalkan."><i class="bi bi-check2-all me-1"></i>Simpan &amp; finalkan</button>
            <span class="small text-secondary ms-md-2">Saat difinalkan, selisih dihitung terhadap stok sistem pada saat itu (bukan saat lembar dibuat). Isi 0 bila barang habis.</span>
        </div>
    @else
        <div class="card-body border-top small text-secondary">Difinalkan oleh {{ $opname->finalizer?->name }} pada {{ $opname->finalized_at?->translatedFormat('d M Y H:i') }}.</div>
    @endif
</div>
</form>
@endsection
@push('scripts')
<script>
document.querySelectorAll('[data-confirm-click]').forEach(function (btn) {
    btn.addEventListener('click', function (e) { if (!window.confirm(btn.dataset.confirmClick)) { e.preventDefault(); } });
});
</script>
@endpush
