@extends('layouts.app')
@section('title', 'Riwayat Meja '.$table->number)
@section('content')
<a class="btn btn-light mb-3" href="{{ route('tables.board') }}"><i class="bi bi-arrow-left"></i> Papan meja</a>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Mulai</th><th>Selesai</th><th class="text-end">Durasi</th><th>Pesanan</th><th>Status pesanan</th><th>Alasan selesai</th></tr></thead>
    <tbody>
    @php($reasons = ['paid' => 'Lunas', 'moved' => 'Pindah meja', 'merged' => 'Digabung', 'void' => 'Dibatalkan'])
    @forelse ($sessions as $s)
        <tr><td class="small">{{ $s->started_at->translatedFormat('d M Y H:i') }}</td><td class="small">{{ $s->ended_at?->translatedFormat('d M Y H:i') ?? 'Masih dipakai' }}</td>
            <td class="text-end">{{ (int) $s->started_at->diffInMinutes($s->ended_at ?? now()) }} menit</td>
            <td>@if($s->order)<a href="{{ route('orders.show', $s->order) }}">{{ $s->order->order_number }}</a> · {{ \App\Support\Money::format($s->order->grand_total) }}@endif</td>
            <td>{{ $s->order?->statusLabel() }}</td><td>{{ $reasons[$s->end_reason] ?? '—' }}</td></tr>
    @empty
        <tr><td colspan="6" class="text-center text-secondary py-5">Belum ada riwayat pemakaian.</td></tr>
    @endforelse
    </tbody>
</table></div>@if ($sessions->hasPages())<div class="card-body border-top">{{ $sessions->links() }}</div>@endif</div>
@endsection
