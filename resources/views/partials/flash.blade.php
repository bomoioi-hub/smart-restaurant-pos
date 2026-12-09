@php
    $flashes = collect([
        'success' => ['bg' => 'success', 'icon' => 'check-circle'],
        'warning' => ['bg' => 'warning', 'icon' => 'exclamation-triangle'],
        'error' => ['bg' => 'danger', 'icon' => 'x-circle'],
    ])->filter(fn ($v, $k) => session()->has($k));
@endphp
<div class="srp-toasts">
    @foreach ($flashes as $key => $style)
        <div class="toast align-items-center text-bg-{{ $style['bg'] }} border-0 mb-2" role="alert" aria-live="assertive" aria-atomic="true" data-autoshow>
            <div class="d-flex">
                <div class="toast-body"><i class="bi bi-{{ $style['icon'] }} me-2"></i>{{ session($key) }}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Tutup"></button>
            </div>
        </div>
    @endforeach
</div>
