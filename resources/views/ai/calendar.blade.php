@extends('layouts.app')
@section('title', 'Hari Libur & Promo')
@section('subtitle', 'Informasi ini membantu model mengenali hari yang penjualannya tidak biasa. Isi tanggal yang sudah terjadi maupun yang akan datang.')
@section('content')
<div class="mb-3"><a href="{{ route('ai.index') }}" class="text-decoration-none"><i class="bi bi-arrow-left"></i> Prakiraan AI</a></div>
@include('partials.form-errors')
<div class="row g-3">
    <div class="col-xl-6"><div class="card"><div class="card-header">Hari libur / acara</div><div class="card-body border-bottom">
        <form method="POST" action="{{ route('ai.holidays.store') }}" class="row g-2">@csrf
            <div class="col-md-4"><input class="form-control" type="date" name="date" required aria-label="Tanggal"></div>
            <div class="col-md-5"><input class="form-control" name="name" maxlength="100" required placeholder="mis. Idul Fitri" aria-label="Nama"></div>
            <div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Tambah</button></div>
        </form></div>
        <ul class="list-group list-group-flush">
            @forelse ($holidays as $h)
                <li class="list-group-item d-flex align-items-center"><span>{{ $h->date->translatedFormat('D, d M Y') }} · {{ $h->name }}</span>
                    <form class="ms-auto" method="POST" action="{{ route('ai.holidays.destroy', $h) }}" data-confirm="Hapus {{ $h->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-light" type="submit" aria-label="Hapus"><i class="bi bi-trash"></i></button></form></li>
            @empty<li class="list-group-item small text-secondary">Belum ada.</li>@endforelse
        </ul>
    </div></div>
    <div class="col-xl-6"><div class="card"><div class="card-header">Periode promo</div><div class="card-body border-bottom">
        <form method="POST" action="{{ route('ai.promotions.store') }}" class="row g-2">@csrf
            <div class="col-12"><input class="form-control" name="name" maxlength="100" required placeholder="Nama promo, mis. Beli 2 gratis 1" aria-label="Nama promo"></div>
            <div class="col-md-4"><input class="form-control" type="date" name="start_date" required aria-label="Tanggal mulai"></div>
            <div class="col-md-4"><input class="form-control" type="date" name="end_date" required aria-label="Tanggal selesai"></div>
            <div class="col-md-4"><button class="btn btn-primary w-100" type="submit">Tambah</button></div>
        </form></div>
        <ul class="list-group list-group-flush">
            @forelse ($promotions as $p)
                <li class="list-group-item d-flex align-items-center"><span>{{ $p->name }}<div class="small text-secondary">{{ $p->start_date->translatedFormat('d M Y') }} – {{ $p->end_date->translatedFormat('d M Y') }}</div></span>
                    <form class="ms-auto" method="POST" action="{{ route('ai.promotions.destroy', $p) }}" data-confirm="Hapus promo {{ $p->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-light" type="submit" aria-label="Hapus"><i class="bi bi-trash"></i></button></form></li>
            @empty<li class="list-group-item small text-secondary">Belum ada.</li>@endforelse
        </ul>
    </div></div>
</div>
@endsection
