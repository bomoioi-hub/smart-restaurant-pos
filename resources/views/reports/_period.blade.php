{{-- Pemilih periode laporan + tombol ekspor. --}}
<div class="card mb-3 d-print-none"><div class="card-body">
    <form class="row g-2 align-items-end" method="GET">
        <div class="col-6 col-md-2"><label class="form-label small text-secondary" for="from">Dari</label><input class="form-control" type="date" id="from" name="from" value="{{ $filters['from'] }}" max="{{ now()->toDateString() }}"></div>
        <div class="col-6 col-md-2"><label class="form-label small text-secondary" for="to">Sampai</label><input class="form-control" type="date" id="to" name="to" value="{{ $filters['to'] }}" max="{{ now()->toDateString() }}"></div>
        <div class="col-md-auto"><button class="btn btn-dark" type="submit"><i class="bi bi-funnel"></i> Tampilkan</button></div>
        <div class="col-md-auto d-flex flex-wrap gap-1">
            @php($today = now())
            @foreach (['Hari ini' => [$today->toDateString(), $today->toDateString()], '7 hari' => [$today->copy()->subDays(6)->toDateString(), $today->toDateString()], 'Bulan ini' => [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()], 'Bulan lalu' => [$today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()]] as $label => [$f, $t])
                <a class="btn btn-sm btn-light" href="{{ request()->url() }}?from={{ $f }}&to={{ $t }}">{{ $label }}</a>
            @endforeach
        </div>
        <div class="col-md-auto ms-md-auto d-flex gap-2">
            <a class="btn btn-outline-danger" href="{{ request()->url() }}?from={{ $filters['from'] }}&to={{ $filters['to'] }}&export=pdf"><i class="bi bi-filetype-pdf"></i> PDF</a>
            <a class="btn btn-outline-success" href="{{ request()->url() }}?from={{ $filters['from'] }}&to={{ $filters['to'] }}&export=xlsx"><i class="bi bi-file-earmark-excel"></i> Excel</a>
        </div>
    </form>
</div></div>
