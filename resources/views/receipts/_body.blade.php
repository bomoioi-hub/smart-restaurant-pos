{{-- Isi struk bersama untuk tampilan thermal dan PDF. --}}
@php($m = fn ($v) => number_format((int) $v, 0, ',', '.'))
<div class="c">
    @if ($logo ?? null)<img src="{{ $logo }}" alt="" class="logo">@endif
    <div class="b big">{{ $business['name'] }}</div>
    @if ($business['address'])<div>{{ $business['address'] }}</div>@endif
    @if ($business['phone'])<div>Telp. {{ $business['phone'] }}</div>@endif
    @if ($business['tax_id'])<div>NPWPD {{ $business['tax_id'] }}</div>@endif
</div>
<div class="hr"></div>
<table>
    <tr><td>No</td><td class="r">{{ $order->order_number }}</td></tr>
    <tr><td>Tanggal</td><td class="r">{{ ($order->paid_at ?? $order->created_at)->format('d/m/Y H:i') }}</td></tr>
    <tr><td>Kasir</td><td class="r">{{ $order->cashier?->name }}</td></tr>
    <tr><td>Jenis</td><td class="r">{{ \App\Models\Order::TYPES[$order->order_type] }}@if($order->table) · Meja {{ $order->table->number }}@endif</td></tr>
    @if ($order->customer_name || $order->customer)<tr><td>Pelanggan</td><td class="r">{{ $order->customer_name ?? $order->customer?->name }}</td></tr>@endif
</table>
<div class="hr"></div>
<table>
    @foreach ($order->items as $item)
        <tr><td colspan="2" class="b">{{ $item->displayName() }}</td></tr>
        @foreach ($item->modifiers as $mod)<tr><td colspan="2" class="ind">+ {{ $mod->name }}@if($mod->price) ({{ $m($mod->price) }})@endif</td></tr>@endforeach
        <tr><td class="ind">{{ $item->quantity }} x {{ $m($item->unit_price + $item->modifiers_price) }}</td><td class="r">{{ $m($item->grossTotal()) }}</td></tr>
        @if ($item->discount_amount)<tr><td class="ind">Diskon</td><td class="r">-{{ $m($item->discount_amount) }}</td></tr>@endif
        @if ($item->notes)<tr><td colspan="2" class="ind i">Catatan: {{ $item->notes }}</td></tr>@endif
    @endforeach
</table>
<div class="hr"></div>
<table>
    <tr><td>Subtotal</td><td class="r">{{ $m($order->subtotal) }}</td></tr>
    @if ($order->discount_amount)<tr><td>Diskon @if($order->discount_type === 'percent'){{ rtrim(rtrim($order->discount_value, '0'), '.') }}%@endif</td><td class="r">-{{ $m($order->discount_amount) }}</td></tr>@endif
    @if ($order->service_charge_amount)<tr><td>Service {{ rtrim(rtrim($order->service_charge_rate, '0'), '.') }}%</td><td class="r">{{ $m($order->service_charge_amount) }}</td></tr>@endif
    @if ($order->tax_amount)<tr><td>Pajak {{ rtrim(rtrim($order->tax_rate, '0'), '.') }}%</td><td class="r">{{ $m($order->tax_amount) }}</td></tr>@endif
    @if ($order->rounding_amount)<tr><td>Pembulatan</td><td class="r">{{ $order->rounding_amount > 0 ? '' : '-' }}{{ $m(abs($order->rounding_amount)) }}</td></tr>@endif
    <tr class="b big"><td>TOTAL</td><td class="r">{{ $m($order->grand_total) }}</td></tr>
</table>
<div class="hr"></div>
<table>
    @foreach ($order->payments->where('type', 'payment') as $p)
        <tr><td>{{ $p->method->name }}@if($p->reference_no) ({{ $p->reference_no }})@endif</td><td class="r">{{ $m($p->tendered_amount ?? $p->amount) }}</td></tr>
    @endforeach
    @if ($order->change_total)<tr class="b"><td>Kembalian</td><td class="r">{{ $m($order->change_total) }}</td></tr>@endif
    @if ($order->balanceDue() > 0)<tr class="b"><td>Sisa tagihan</td><td class="r">{{ $m($order->balanceDue()) }}</td></tr>@endif
    @if ($order->refunded_total)<tr><td>Direfund</td><td class="r">-{{ $m($order->refunded_total) }}</td></tr>@endif
</table>
@if (! in_array($order->status, ['paid', 'refunded', 'partially_refunded']))
    <div class="hr"></div><div class="c b">*** {{ strtoupper($order->statusLabel()) }} ***</div>
@endif
<div class="hr"></div>
<div class="c">{{ $business['footer'] }}</div>
