<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Dapur · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <style>
        body.kds { background: #0f1115; color: #e5e7eb; height: 100vh; overflow: hidden; }
        .kds-top { height: 56px; display: flex; align-items: center; gap: 1rem; padding: 0 1rem; background: #16181d; border-bottom: 1px solid #262a31; }
        .kds-cols { display: grid; grid-template-columns: repeat(3, 1fr); gap: .75rem; padding: .75rem; height: calc(100vh - 56px); }
        .kds-col { background: #16181d; border-radius: .8rem; display: flex; flex-direction: column; min-height: 0; }
        .kds-col h2 { font-size: 1rem; margin: 0; padding: .75rem 1rem; display: flex; justify-content: space-between; border-bottom: 1px solid #262a31; }
        .kds-list { overflow-y: auto; padding: .6rem; display: grid; gap: .6rem; align-content: start; }
        .ticket { background: #fff; color: #111827; border-radius: .7rem; overflow: hidden; border-top: 6px solid #9ca3af; }
        .ticket.pending { border-top-color: #f59e0b; } .ticket.cooking { border-top-color: #3b82f6; } .ticket.ready { border-top-color: #10b981; }
        .ticket.late { box-shadow: 0 0 0 3px #ef4444; }
        .ticket header { padding: .55rem .75rem; display: flex; justify-content: space-between; align-items: baseline; background: #f9fafb; }
        .ticket .no { font-weight: 700; font-size: 1.05rem; }
        .ticket .timer { font-variant-numeric: tabular-nums; font-weight: 700; }
        .ticket ul { list-style: none; margin: 0; padding: .5rem .75rem; }
        .ticket li { padding: .25rem 0; border-bottom: 1px dashed #e5e7eb; font-size: 1.02rem; }
        .ticket li .q { display: inline-block; min-width: 2.2em; font-weight: 700; }
        .ticket li small { display: block; color: #6b7280; padding-left: 2.2em; }
        .ticket li .note { color: #b45309; font-style: italic; }
        .ticket footer { display: flex; gap: .4rem; padding: .5rem .75rem .75rem; }
        .ticket footer .btn { min-height: 52px; font-weight: 600; flex: 1; }
        .kds-empty { color: #6b7280; text-align: center; padding: 2rem 0; }
        @media (max-width: 900px) { body.kds { overflow: auto; height: auto; } .kds-cols { grid-template-columns: 1fr; height: auto; } }
    </style>
</head>
<body class="kds">
<header class="kds-top">
    <span class="fw-bold"><i class="bi bi-fire text-warning"></i> KITCHEN DISPLAY</span>
    <span class="small text-secondary" id="kdsClock"></span>
    <span class="ms-auto small" id="kdsConn"><i class="bi bi-circle-fill text-success"></i> Terhubung</span>
    <button class="btn btn-sm btn-outline-light" type="button" id="kdsSound"><i class="bi bi-volume-up"></i> Suara aktif</button>
    <a class="btn btn-sm btn-outline-light" href="{{ route('home') }}"><i class="bi bi-grid"></i></a>
</header>
<main class="kds-cols">
    <section class="kds-col"><h2>Menunggu <span class="badge bg-warning text-dark" data-count="pending">0</span></h2><div class="kds-list" data-col="pending"></div></section>
    <section class="kds-col"><h2>Dimasak <span class="badge bg-primary" data-count="cooking">0</span></h2><div class="kds-list" data-col="cooking"></div></section>
    <section class="kds-col"><h2>Siap disajikan <span class="badge bg-success" data-count="ready">0</span></h2><div class="kds-list" data-col="ready"></div></section>
</main>
<script>
window.KDS = { board: @json(route('kitchen.board')), advanceBase: @json(url('/kitchen/tickets')), lateMinutes: 15 };
</script>
<script src="{{ asset('js/kitchen.js') }}"></script>
</body>
</html>
