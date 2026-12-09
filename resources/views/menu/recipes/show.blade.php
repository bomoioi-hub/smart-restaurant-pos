@extends('layouts.app')
@section('title', 'Resep '.$label.' — versi '.$recipe->version)
@section('subtitle', 'Dibuat '.$recipe->created_at->translatedFormat('d F Y H:i').' oleh '.($recipe->creator?->name ?? '—'))
@section('content')
<div class="mb-3"><a href="{{ route('menu.recipes.edit', [$type, $owner->id]) }}" class="text-decoration-none"><i class="bi bi-arrow-left"></i> Kembali ke editor resep</a></div>
<div class="card">
    <div class="card-body">
        @if ($recipe->is_active)<span class="badge badge-soft-success mb-2">Versi aktif</span>@else<span class="badge badge-soft-secondary mb-2">Versi lama (arsip)</span>@endif
        @if ($recipe->notes)<p>{{ $recipe->notes }}</p>@endif
        <table class="table align-middle mb-0">
            <thead><tr><th>Bahan</th><th class="text-end">Jumlah input</th><th class="text-end">Satuan dasar</th><th class="text-end">Waste</th><th class="text-end">Kebutuhan</th><th class="text-end">Biaya saat ini</th></tr></thead>
            <tbody>
            @foreach ($breakdown as $row)
                @php($i = $row['item'])
                <tr><td>{{ $i->ingredient->name }}</td>
                    <td class="text-end">{{ \App\Support\Quantity::format($i->quantity) }} {{ $i->unit->code }}</td>
                    <td class="text-end">{{ \App\Support\Quantity::format($i->quantity_base) }} {{ $i->ingredient->baseUnit->code }}</td>
                    <td class="text-end">{{ \App\Support\Quantity::format($i->waste_percentage, 2) }}%</td>
                    <td class="text-end">{{ \App\Support\Quantity::format($row['required']) }} {{ $i->ingredient->baseUnit->code }}</td>
                    <td class="text-end">{{ \App\Support\Money::format($row['cost']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
