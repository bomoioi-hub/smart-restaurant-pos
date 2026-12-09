<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Struk {{ $order->order_number }}</title>
<style>
    /* Struk printer thermal {{ $width }}mm: area cetak ±{{ $width === 58 ? 48 : 72 }}mm. */
    @page { size: {{ $width }}mm auto; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "Courier New", ui-monospace, monospace; color: #000; background: #fff; }
    .paper { width: {{ $width === 58 ? 48 : 72 }}mm; margin: 0 auto; padding: 3mm 0; font-size: {{ $width === 58 ? '10px' : '12px' }}; line-height: 1.35; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; padding: 0; }
    .r { text-align: right; white-space: nowrap; } .c { text-align: center; } .b { font-weight: 700; } .big { font-size: 1.15em; }
    .i { font-style: italic; } .ind { padding-left: 2mm; }
    .hr { border-top: 1px dashed #000; margin: 2mm 0; }
    .logo { max-width: 60%; max-height: 18mm; margin-bottom: 1mm; filter: grayscale(1); }
    .toolbar { font-family: system-ui, sans-serif; text-align: center; padding: 10px; background: #f3f4f6; }
    .toolbar button, .toolbar a { font-size: 14px; padding: 8px 14px; margin: 0 4px; }
    @media print { .toolbar { display: none; } }
</style>
</head>
<body data-width="{{ $width }}mm">
<div class="toolbar">
    <button type="button" onclick="window.print()">Cetak</button>
    <a href="?w=58">58 mm</a> <a href="?w=80">80 mm</a>
    <a href="{{ route('orders.receipt.pdf', $order) }}">PDF struk</a>
    <a href="{{ route('orders.invoice.pdf', $order) }}">PDF invoice</a>
</div>
<div class="paper">
    @include('receipts._body', ['logo' => $business['logo_url']])
</div>
@if ($autoPrint)
<script>window.addEventListener('load', function () { window.print(); });</script>
@endif
</body>
</html>
