@extends('layouts.app')
@section('title', 'Satuan')
@section('subtitle', 'Satuan standar dikonversi otomatis dalam dimensinya; satuan kemasan memerlukan faktor per bahan.')
@section('content')
@include('partials.form-errors')
<div class="row g-3">
    <div class="col-lg-8"><div class="card"><div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Kode</th><th>Nama</th><th>Dimensi</th><th class="text-end">Faktor ke satuan dasar</th></tr></thead>
            <tbody>
            @foreach ($units as $u)
                <tr><td><code>{{ $u->code }}</code> @if($u->is_base)<span class="badge badge-soft-success">Dasar</span>@endif</td><td>{{ $u->name }}</td>
                    <td class="small">{{ $dimensions[$u->dimension] ?? $u->dimension }}</td>
                    <td class="text-end">{{ $u->factor_to_base !== null ? \App\Support\Quantity::format($u->factor_to_base, 6) : 'per bahan' }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div></div></div>
    @can('ingredients.manage')
    <div class="col-lg-4"><div class="card"><div class="card-header">Tambah satuan kemasan</div><div class="card-body">
        <form method="POST" action="{{ route('inventory.units.store') }}">@csrf
            <div class="mb-3"><label class="form-label" for="code">Kode</label><input class="form-control" id="code" name="code" required maxlength="20" placeholder="mis. jerigen"></div>
            <div class="mb-3"><label class="form-label" for="name">Nama</label><input class="form-control" id="name" name="name" required maxlength="50" placeholder="Jerigen"></div>
            <button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg"></i> Tambah</button>
        </form>
    </div></div></div>
    @endcan
</div>
@endsection
