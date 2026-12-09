@extends('layouts.app')
@section('title', 'Pelanggan')
@section('subtitle', 'Data pelanggan hanya dipakai untuk operasional toko dan tidak dikirim ke layanan cloud.')
@section('content')
@php($M = fn ($v) => \App\Support\Money::format($v))
<div class="card">
    <div class="card-body border-bottom">
        <form class="row g-2 align-items-end" method="GET">
            <div class="col-md-5"><label class="form-label small text-secondary" for="q">Cari</label><input class="form-control" id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nama atau nomor telepon"></div>
            <div class="col-md-3"><label class="form-label small text-secondary" for="sort">Urutkan</label>
                <select class="form-select" id="sort" name="sort">@foreach (['recent' => 'Kunjungan terakhir', 'spend' => 'Belanja terbesar', 'visits' => 'Kunjungan terbanyak', 'name' => 'Nama'] as $k => $v)<option value="{{ $k }}" @selected($filters['sort'] === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-4 d-flex gap-2"><button class="btn btn-dark" type="submit"><i class="bi bi-search"></i></button>
                @can('customers.manage')<a class="btn btn-primary ms-auto" href="{{ route('customers.create') }}"><i class="bi bi-plus-lg"></i> Tambah</a>@endcan</div>
        </form>
    </div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Nama</th><th>Telepon</th><th class="text-center">Kunjungan</th><th class="text-end">Total belanja</th><th>Terakhir datang</th></tr></thead>
        <tbody>
        @forelse ($customers as $c)
            <tr>
                <td><a href="{{ route('customers.show', $c) }}">{{ $c->name }}</a></td>
                <td>{{ $c->phone ?? '—' }}</td>
                <td class="text-center">{{ $c->visits }}</td>
                <td class="text-end">{{ $M((int) $c->gross_spend - (int) $c->refunded) }}</td>
                <td class="small">{{ $c->last_visit ? \Illuminate\Support\Carbon::parse($c->last_visit)->timezone(config('app.timezone'))->translatedFormat('d M Y') : '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-secondary py-5">Belum ada pelanggan.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if ($customers->hasPages())<div class="card-body border-top">{{ $customers->links() }}</div>@endif
</div>
@endsection
