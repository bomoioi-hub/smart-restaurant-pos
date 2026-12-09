{{-- Tata letak cetak A4 sederhana (PO, lembar stock opname). Dicetak lewat dialog print browser. --}}
@php($settings = app(\App\Services\SettingService::class))
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>@yield('title')</title>
<style>
    @page { size: A4; margin: 14mm; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #111; margin: 0; }
    .wrap { max-width: 190mm; margin: 0 auto; padding: 8px; }
    h1 { font-size: 18px; margin: 0 0 4px; } .muted { color: #555; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { border: 1px solid #999; padding: 5px 6px; vertical-align: top; } th { background: #eee; text-align: left; }
    .r { text-align: right; } .c { text-align: center; } .head { display: flex; justify-content: space-between; gap: 16px; border-bottom: 2px solid #111; padding-bottom: 8px; }
    .sign { display: flex; justify-content: space-between; margin-top: 40px; } .sign div { width: 40%; text-align: center; } .line { border-top: 1px solid #111; margin-top: 60px; }
    @media print { .bar { display: none; } }
</style></head>
<body>
<div class="bar c" style="padding:8px;background:#f3f4f6"><button onclick="window.print()">Cetak</button> <button onclick="window.close()">Tutup</button></div>
<div class="wrap">
    <div class="head">
        <div><strong style="font-size:15px">{{ $settings->get('business_name') }}</strong>
            <div class="muted">{{ $settings->get('business_address') }}</div>
            @if ($settings->get('business_phone'))<div class="muted">Telp. {{ $settings->get('business_phone') }}</div>@endif</div>
        <div style="text-align:right">@yield('heading')</div>
    </div>
    @yield('content')
</div>
</body></html>
