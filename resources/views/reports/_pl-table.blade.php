{{-- Tabel laba rugi, dipakai di layar dan PDF. Butuh $pl, $M, $lossLabels. --}}
@php($s = $pl['sales'])
<table class="table table-sm pl-table mb-0" style="width:100%">
    <tbody>
        <tr><td>Penjualan bersih (setelah diskon)</td><td class="text-end">{{ $M($s['net_sales']) }}</td></tr>
        <tr><td>Service charge</td><td class="text-end">{{ $M($s['service_charge']) }}</td></tr>
        <tr><td>Pembulatan</td><td class="text-end">{{ $M($s['rounding']) }}</td></tr>
        <tr><td>Refund (tanpa porsi pajak)</td><td class="text-end">{{ $M(-$s['refund_excl_tax']) }}</td></tr>
        <tr class="fw-semibold table-light"><td>Pendapatan bersih</td><td class="text-end">{{ $M($s['revenue']) }}</td></tr>
        <tr><td>HPP bahan terjual</td><td class="text-end">{{ $M(-$pl['cogs']['sold']) }}</td></tr>
        <tr><td>Bahan kembali ke stok (refund)</td><td class="text-end">{{ $M($pl['cogs']['returned']) }}</td></tr>
        <tr class="fw-semibold table-light"><td>Laba kotor</td><td class="text-end">{{ $M($pl['gross_profit']) }}</td></tr>
        @foreach ($pl['inventory_loss']['by_type'] as $type => $value)
            @if ($value !== 0)<tr><td>Selisih persediaan: {{ $lossLabels[$type] ?? $type }}</td><td class="text-end">{{ $M(-$value) }}</td></tr>@endif
        @endforeach
        @if ($pl['inventory_loss']['total'] === 0)<tr><td class="text-secondary">Selisih persediaan</td><td class="text-end">{{ $M(0) }}</td></tr>@endif
        @forelse ($pl['expenses']['by_category'] as $cat => $value)
            <tr><td>Pengeluaran: {{ $cat }}</td><td class="text-end">{{ $M(-$value) }}</td></tr>
        @empty
            <tr><td class="text-secondary">Pengeluaran operasional</td><td class="text-end">{{ $M(0) }}</td></tr>
        @endforelse
        <tr class="fw-bold table-light"><td>Laba bersih</td><td class="text-end @if($pl['net_profit'] < 0) text-danger @endif">{{ $M($pl['net_profit']) }}</td></tr>
    </tbody>
</table>
