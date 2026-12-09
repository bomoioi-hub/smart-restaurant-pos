@extends('layouts.app')
@section('title', 'Detail Audit #'.$log->id)
@section('content')
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card"><div class="card-body">
            <dl class="srp-kv mb-0">
                <dt>Waktu</dt><dd>{{ $log->created_at->translatedFormat('l, d F Y H:i:s') }}</dd>
                <dt>Pengguna</dt><dd>{{ $log->user?->name ?? 'Sistem/Tamu' }}</dd>
                <dt>Aktivitas</dt><dd><code>{{ $log->event }}</code></dd>
                <dt>Objek</dt><dd>{{ $log->auditableLabel() ?? '—' }} @if($log->auditable_id)#{{ $log->auditable_id }}@endif</dd>
                <dt>Keterangan</dt><dd>{{ $log->description ?? '—' }}</dd>
                <dt>Alamat IP</dt><dd>{{ $log->ip_address ?? '—' }}</dd>
                <dt>Perangkat</dt><dd class="small text-break">{{ $log->user_agent ?? '—' }}</dd>
            </dl>
        </div></div>
        <a class="btn btn-light mt-3" href="{{ url()->previous() === url()->current() ? route('admin.audit.index') : url()->previous() }}"><i class="bi bi-arrow-left"></i> Kembali</a>
    </div>
    <div class="col-lg-4">
        <div class="card h-100"><div class="card-header">Data sebelum</div><div class="card-body">
            <pre class="srp-json mb-0">{{ $log->old_values ? json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—' }}</pre>
        </div></div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100"><div class="card-header">Data sesudah</div><div class="card-body">
            <pre class="srp-json mb-0">{{ $log->new_values ? json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—' }}</pre>
        </div></div>
    </div>
</div>
@endsection
