@extends('layouts.app')
@section('title', 'Shift Kasir')
@section('content')
<div class="d-flex gap-2 mb-3">
    @if ($current)
        <a class="btn btn-primary" href="{{ route('shifts.show', $current) }}"><i class="bi bi-cash-stack"></i> Shift saya yang sedang berjalan</a>
    @elseif (auth()->user()->hasPermission('shifts.manage'))
        <a class="btn btn-primary" href="{{ route('shifts.create') }}"><i class="bi bi-unlock"></i> Buka shift</a>
    @endif
</div>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Kasir</th><th>Dibuka</th><th>Ditutup</th><th class="text-end">Modal</th><th class="text-end">Kas seharusnya</th><th class="text-end">Kas aktual</th><th class="text-end">Selisih</th><th></th></tr></thead>
    <tbody>
    @forelse ($shifts as $s)
        <tr><td>{{ $s->user?->name }}</td><td class="small">{{ $s->opened_at->translatedFormat('d M Y H:i') }}</td>
            <td class="small">@if($s->closed_at){{ $s->closed_at->translatedFormat('d M Y H:i') }}@else<span class="badge badge-soft-success">Berjalan</span>@endif</td>
            <td class="text-end">{{ \App\Support\Money::format($s->opening_cash) }}</td>
            <td class="text-end">{{ $s->expected_cash !== null ? \App\Support\Money::format($s->expected_cash) : '—' }}</td>
            <td class="text-end">{{ $s->actual_cash !== null ? \App\Support\Money::format($s->actual_cash) : '—' }}</td>
            <td class="text-end @if($s->cash_difference < 0) text-danger @elseif($s->cash_difference > 0) text-amber @endif">{{ $s->cash_difference !== null ? \App\Support\Money::format($s->cash_difference) : '—' }}</td>
            <td class="text-end"><a class="btn btn-sm btn-light" href="{{ route('shifts.show', $s) }}">Laporan</a></td></tr>
    @empty
        <tr><td colspan="8" class="text-center text-secondary py-5">Belum ada shift.</td></tr>
    @endforelse
    </tbody>
</table></div>@if ($shifts->hasPages())<div class="card-body border-top">{{ $shifts->links() }}</div>@endif</div>
@endsection
