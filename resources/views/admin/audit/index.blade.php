@extends('layouts.app')
@section('title', 'Audit Log')
@section('subtitle', 'Jejak aktivitas pengguna. Catatan tidak dapat diubah atau dihapus.')
@section('content')
<div class="card">
    <div class="card-body border-bottom">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-3">
                <label class="form-label small text-secondary" for="user_id">Pengguna</label>
                <select class="form-select" id="user_id" name="user_id">
                    <option value="">Semua</option>
                    @foreach ($users as $u)<option value="{{ $u->id }}" @selected(($filters['user_id'] ?? null) == $u->id)>{{ $u->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-secondary" for="event">Aktivitas</label>
                <select class="form-select" id="event" name="event">
                    <option value="">Semua</option>
                    @foreach ($events as $e)<option value="{{ $e }}" @selected(($filters['event'] ?? null) === $e)>{{ $e }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="from">Dari</label><input type="date" class="form-control @error('from') is-invalid @enderror" id="from" name="from" value="{{ $filters['from'] ?? '' }}"></div>
            <div class="col-md-2"><label class="form-label small text-secondary" for="to">Sampai</label><input type="date" class="form-control @error('to') is-invalid @enderror" id="to" name="to" value="{{ $filters['to'] ?? '' }}"></div>
            <div class="col-md-2"><button class="btn btn-dark w-100" type="submit"><i class="bi bi-funnel"></i> Filter</button></div>
            @error('to')<div class="col-12 text-danger small">{{ $message }}</div>@enderror
        </form>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Objek</th><th>Keterangan</th><th>IP</th><th></th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="small text-nowrap">{{ $log->created_at->translatedFormat('d M Y H:i:s') }}</td>
                    <td>{{ $log->user?->name ?? 'Sistem/Tamu' }}</td>
                    <td><span class="badge {{ str_contains($log->event, 'failed') || str_contains($log->event, 'deleted') || str_contains($log->event, 'blocked') ? 'badge-soft-danger' : 'badge-soft-secondary' }}">{{ $log->event }}</span></td>
                    <td class="small">{{ $log->auditableLabel() }}@if($log->auditable_id) #{{ $log->auditable_id }}@endif</td>
                    <td class="small">{{ $log->description }}</td>
                    <td class="small text-secondary">{{ $log->ip_address }}</td>
                    <td class="text-end"><a class="btn btn-sm btn-light" href="{{ route('admin.audit.show', $log) }}">Detail</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-secondary py-5">Belum ada catatan audit.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($logs->hasPages())<div class="card-body border-top">{{ $logs->links() }}</div>@endif
</div>
@endsection
