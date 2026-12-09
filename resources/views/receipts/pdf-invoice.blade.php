<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8">
@php($m = fn ($v) => 'Rp '.number_format((int) $v, 0, ',', '.'))
<style>
    @page { margin: 36px 40px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #1f2329; }
    h1 { font-size: 18pt; margin: 0 0 4px; } .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; }
    .items th { text-align: left; border-bottom: 1.5px solid #16181d; padding: 6px 4px; font-size: 8.5pt; text-transform: uppercase; color: #6b7280; }
    .items td { border-bottom: 1px solid #e4e6ea; padding: 6px 4px; vertical-align: top; }
    .r { text-align: right; } .b { font-weight: bold; }
    .totals td { padding: 4px; } .grand td { border-top: 1.5px solid #16181d; font-size: 11pt; font-weight: bold; }
    .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; background: #d1fae5; color: #065f46; font-size: 8pt; }
    .logo { max-height: 60px; max-width: 160px; }
</style></head>
<body>
<table><tr>
    <td style="width:60%">
        @if ($business['logo_data'])<img src="{{ $business['logo_data'] }}" class="logo"><br>@endif
        <div class="b" style="font-size:12pt">{{ $business['name'] }}</div>
        <div class="muted">{{ $business['address'] }}@if($business['phone'])<br>Telp. {{ $business['phone'] }}@endif @if($business['tax_id'])<br>NPWPD {{ $business['tax_id'] }}@endif</div>
    </td>
    <td class="r">
        <h1>INVOICE</h1>
        <div>No. <span class="b">{{ $order->order_number }}</span></div>
        <div class="muted">Tanggal {{ ($order->paid_at ?? $order->created_at)->translatedFormat('d F Y H:i') }}</div>
        <div style="margin-top:6px"><span class="badge">{{ $order->statusLabel() }}</span></div>
    </td>
</tr></table>
<p style="margin:18px 0 8px">
    <span class="muted">Kepada:</span> <span class="b">{{ $order->customer?->name ?? $order->customer_name ?? 'Pelanggan umum' }}</span>
    @if ($order->customer?->phone) · {{ $order->customer->phone }}@endif
    · {{ \App\Models\Order::TYPES[$order->order_type] }}@if($order->table) meja {{ $order->table->number }}@endif
</p>
<table class="items">
    <thead><tr><th>Item</th><th class="r">Qty</th><th class="r">Harga</th><th class="r">Diskon</th><th class="r">Jumlah</th></tr></thead>
    <tbody>
    @foreach ($order->items as $item)
        <tr><td>{{ $item->displayName() }}@foreach($item->modifiers as $mod)<br><span class="muted">+ {{ $mod->name }}</span>@endforeach</td>
            <td class="r">{{ $item->quantity }}</td><td class="r">{{ $m($item->unit_price + $item->modifiers_price) }}</td>
            <td class="r">{{ $item->discount_amount ? '-'.$m($item->discount_amount) : '' }}</td><td class="r">{{ $m($item->line_total) }}</td></tr>
    @endforeach
    </tbody>
</table>
<table class="totals" style="width:45%; margin-left:55%; margin-top:10px">
    <tr><td>Subtotal</td><td class="r">{{ $m($order->subtotal) }}</td></tr>
    @if ($order->discount_amount)<tr><td>Diskon transaksi</td><td class="r">-{{ $m($order->discount_amount) }}</td></tr>@endif
    @if ($order->service_charge_amount)<tr><td>Service charge ({{ rtrim(rtrim($order->service_charge_rate, '0'), '.') }}%)</td><td class="r">{{ $m($order->service_charge_amount) }}</td></tr>@endif
    @if ($order->tax_amount)<tr><td>Pajak ({{ rtrim(rtrim($order->tax_rate, '0'), '.') }}%)</td><td class="r">{{ $m($order->tax_amount) }}</td></tr>@endif
    @if ($order->rounding_amount)<tr><td>Pembulatan</td><td class="r">{{ $order->rounding_amount > 0 ? '' : '-' }}{{ $m(abs($order->rounding_amount)) }}</td></tr>@endif
    <tr class="grand"><td>Total</td><td class="r">{{ $m($order->grand_total) }}</td></tr>
    <tr><td>Dibayar</td><td class="r">{{ $m($order->paid_total) }}</td></tr>
    @if ($order->refunded_total)<tr><td>Direfund</td><td class="r">-{{ $m($order->refunded_total) }}</td></tr>@endif
</table>
<p class="muted" style="margin-top:28px">{{ $business['footer'] }}</p>
</body></html>
