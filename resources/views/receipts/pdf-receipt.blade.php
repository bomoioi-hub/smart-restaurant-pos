<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8">
<style>
    @page { margin: 6px 8px; }
    body { font-family: DejaVu Sans Mono, monospace; font-size: {{ $width === 58 ? '7.5pt' : '8.5pt' }}; color: #000; }
    table { width: 100%; border-collapse: collapse; } td { vertical-align: top; padding: 0; }
    .r { text-align: right; } .c { text-align: center; } .b { font-weight: bold; } .big { font-size: 1.15em; }
    .i { font-style: italic; } .ind { padding-left: 6px; }
    .hr { border-top: 1px dashed #000; margin: 4px 0; }
    .logo { max-width: 60%; max-height: 50px; }
</style></head>
<body>@include('receipts._body', ['logo' => $business['logo_data']])</body></html>
