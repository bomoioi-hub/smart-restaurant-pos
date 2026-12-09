@extends('layouts.app')
@section('title', 'Backup & Keamanan')
@section('subtitle', 'Backup disimpan di komputer ini (tidak pernah dikirim ke GitHub). Salin berkala ke flashdisk atau hard disk eksternal.')
@section('content')
@php($S = ['pass' => ['success', 'OK', 'check-circle'], 'warn' => ['warning', 'Perhatian', 'exclamation-triangle'], 'fail' => ['danger', 'Gagal', 'x-octagon']])
<div class="row g-3 mb-3">
    <div class="col-xl-7"><div class="card h-100">
        <div class="card-header d-flex align-items-center gap-2">Pemeriksaan keamanan
            <span class="ms-auto small"><span class="text-success">{{ $summary['pass'] }} OK</span> · <span class="text-warning">{{ $summary['warn'] }} perhatian</span> · <span class="text-danger">{{ $summary['fail'] }} gagal</span></span></div>
        <ul class="list-group list-group-flush">
            @foreach ($checks as $c)
                @php([$cls, $label, $icon] = $S[$c['status']])
                <li class="list-group-item d-flex gap-2 align-items-start"><i class="bi bi-{{ $icon }} text-{{ $cls }} mt-1"></i>
                    <div><div class="fw-medium">{{ $c['label'] }} <span class="badge badge-soft-{{ $cls }}">{{ $label }}</span></div><div class="small text-secondary">{{ $c['message'] }}</div></div></li>
            @endforeach
        </ul>
        <div class="card-footer small text-secondary">Pemeriksaan yang sama dapat dijalankan dari terminal: <code>php artisan pos:security-check</code></div>
    </div></div>
    <div class="col-xl-5">
        <div class="card mb-3"><div class="card-body">
            <form method="POST" action="{{ route('admin.backups.store') }}" data-confirm="Buat backup database sekarang? Proses biasanya hanya beberapa detik.">@csrf
                <button class="btn btn-primary" type="submit"><i class="bi bi-database-down"></i> Backup sekarang</button></form>
            <p class="small text-secondary mt-3 mb-1">Lokasi file: <code class="text-break">{{ $path }}</code></p>
            <p class="small text-secondary mb-0">Backup berisi data pelanggan dan transaksi. Simpan salinannya di tempat aman dan jangan diunggah ke internet.</p>
        </div></div>
        <div class="card"><div class="card-header">Memulihkan (restore)</div><div class="card-body small">
            <p>Restore mengganti <strong>seluruh</strong> data dengan isi backup, sehingga sengaja hanya bisa dilakukan dari terminal oleh admin:</p>
            <pre class="bg-light p-2 rounded mb-2"><code>php artisan pos:restore NAMA-FILE.ndjson.gz</code></pre>
            <p class="mb-0">Sistem memeriksa keutuhan file, meminta konfirmasi, membuat backup pengaman otomatis, lalu memulihkan data dalam mode pemeliharaan. Panduan lengkap ada di <code>docs/BACKUP.md</code>.</p>
        </div></div>
    </div>
</div>
<div class="card">
    <div class="card-header">Riwayat backup</div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Waktu</th><th>Jenis</th><th>Isi</th><th class="text-end">Ukuran</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
        @forelse ($backups as $b)
            <tr>
                <td class="small">{{ $b->created_at->translatedFormat('d M Y H:i') }}<div class="text-secondary text-break">{{ $b->filename }}</div></td>
                <td class="small">{{ \App\Models\BackupHistory::TYPES[$b->type] ?? $b->type }}<div class="text-secondary">{{ $b->creator?->name ?? 'Terjadwal / terminal' }}</div></td>
                <td class="small">@if ($b->status === 'success'){{ $b->tables_count }} tabel · {{ number_format($b->rows_count, 0, ',', '.') }} baris @else — @endif</td>
                <td class="text-end small">{{ $b->size_bytes ? number_format($b->size_bytes / 1024, 1, ',', '.').' KB' : '—' }}</td>
                <td class="small">
                    @if ($b->status !== 'success')<span class="badge badge-soft-danger">Gagal</span><div class="text-danger">{{ $b->error }}</div>
                    @elseif (! $b->fileExists())<span class="badge badge-soft-secondary">File tidak ada</span>
                    @elseif ($b->verified_at)<span class="badge badge-soft-success">Terverifikasi</span><div class="text-secondary">{{ $b->verified_at->diffForHumans() }}</div>
                    @else<span class="badge badge-soft-warning">Belum diverifikasi</span>@endif
                    @if ($b->restored_at)<div class="text-secondary">Dipulihkan {{ $b->restored_at->translatedFormat('d M Y H:i') }}</div>@endif
                </td>
                <td class="text-end text-nowrap">
                    @if ($b->status === 'success' && $b->fileExists())
                        <form class="d-inline" method="POST" action="{{ route('admin.backups.verify', $b) }}">@csrf<button class="btn btn-sm btn-light" type="submit">Verifikasi</button></form>
                        <a class="btn btn-sm btn-light" href="{{ route('admin.backups.download', $b) }}" title="Unduh (dicatat di audit log)"><i class="bi bi-download"></i></a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center text-secondary py-5">Belum ada backup.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if ($backups->hasPages())<div class="card-body border-top">{{ $backups->links() }}</div>@endif
</div>
@endsection
