<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>Tiket {{ $ticket->ticket_number }}</title>
<style>
    @page { size: {{ $width }}mm auto; margin: 0; }
    body { margin: 0; font-family: "Courier New", monospace; color: #000; }
    .paper { width: {{ $width === 58 ? 48 : 72 }}mm; margin: 0 auto; padding: 3mm 0; font-size: {{ $width === 58 ? '12px' : '14px' }}; }
    .c { text-align: center; } .b { font-weight: 700; } .big { font-size: 1.5em; } .hr { border-top: 1px dashed #000; margin: 2mm 0; }
    .item { margin: 1.5mm 0; } .q { font-weight: 700; font-size: 1.2em; } .sub { padding-left: 4mm; } .note { padding-left: 4mm; font-style: italic; font-weight: 700; }
    @media print { .bar { display: none; } }
</style></head>
<body>
<div class="bar c" style="padding:8px;font-family:sans-serif;background:#f3f4f6"><button onclick="window.print()">Cetak</button></div>
<div class="paper">
    <div class="c b">KITCHEN ORDER TICKET</div>
    <div class="c b big">{{ $ticket->order->order_number }}</div>
    @if ($ticket->sequence > 1)<div class="c b">*** TAMBAHAN {{ $ticket->sequence - 1 }} ***</div>@endif
    <div class="c">{{ \App\Models\Order::TYPES[$ticket->order->order_type] }}@if($ticket->order->table) · MEJA {{ $ticket->order->table->number }}@endif</div>
    @if ($ticket->order->customer_name)<div class="c">{{ $ticket->order->customer_name }}</div>@endif
    <div class="c">{{ $ticket->received_at->format('d/m/Y H:i') }} · {{ $ticket->order->cashier?->name }}</div>
    <div class="hr"></div>
    @foreach ($ticket->items as $i)
        <div class="item"><span class="q">{{ $i->quantity }}x</span> {{ $i->name }}
            @if ($i->modifiers)<div class="sub">+ {{ $i->modifiers }}</div>@endif
            @if ($i->notes)<div class="note">» {{ $i->notes }}</div>@endif</div>
    @endforeach
    <div class="hr"></div>
    <div class="c">{{ $ticket->ticket_number }}</div>
</div>
<script>window.addEventListener('load', function () { window.print(); });</script>
</body></html>
