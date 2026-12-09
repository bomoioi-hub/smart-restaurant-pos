<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>@yield('title')</title>
<style>
    @page { margin: 16mm 14mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
    h1 { font-size: 15px; margin: 0; } h2 { font-size: 12px; margin: 14px 0 4px; }
    .muted, .text-secondary { color: #555; } .head { border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 8px; }
    table { width: 100%; border-collapse: collapse; } th, td { padding: 4px 5px; border-bottom: 1px solid #ddd; text-align: left; }
    th { background: #eee; } .text-end, .r { text-align: right; } .fw-semibold, .fw-bold { font-weight: bold; } .table-light td { background: #f3f4f6; }
    .text-danger { color: #b91c1c; } .foot { margin-top: 14px; font-size: 9px; color: #555; }
</style></head>
<body>
<div class="head">
    <h1>@yield('title')</h1>
    <div>{{ $business['name'] }}@if($business['address']) · {{ $business['address'] }}@endif</div>
    <div class="muted">Periode {{ $start->translatedFormat('d F Y') }} – {{ $end->translatedFormat('d F Y') }}</div>
</div>
@yield('content')
<div class="foot">Dicetak {{ $printedAt->translatedFormat('d F Y H:i') }} oleh {{ $printedBy }} · SMART RESTAURANT POS v{{ config('app.version') }}</div>
</body></html>
