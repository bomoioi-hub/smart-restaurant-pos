@extends('layouts.app')
@section('title', 'Utang Supplier')
@section('subtitle', 'PO yang barangnya sudah diterima tetapi belum lunas, diurutkan dari jatuh tempo terdekat.')
@section('content')
<div class="card">
    <div class="card-body border-bottom d-flex justify-content-between"><span>Total sisa utang</span><strong class="fs-5">{{ \App\Support\Money::format($total) }}</strong></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>No. PO</th><th>Supplier</th><th>Faktur</th><th>Jatuh tempo</th><th class="text-end">Sisa utang</th></tr></thead>
        <tbody>
        @forelse ($purchases as $p)
            <tr>
                <td><a href="{{ route('purchasing.purchases.show', $p) }}">{{ $p->po_number }}</a></td>
                <td>{{ $p->supplier->name }}</td>
                <td class="small">{{ $p->invoice_number ?? '—' }}</td>
                <td>@if ($p->due_date)<span @class(['text-danger fw-semibold' => $p->due_date->isPast()])>{{ $p->due_date->translatedFormat('d M Y') }}</span>@if($p->due_date->isPast()) <span class="badge badge-soft-danger">Lewat</span>@endif @else<span class="text-secondary">—</span>@endif</td>
                <td class="text-end fw-medium">{{ \App\Support\Money::format($p->amountDue()) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-secondary py-5">Tidak ada utang supplier.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
@endsection
