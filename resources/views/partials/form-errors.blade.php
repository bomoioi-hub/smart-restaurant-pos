@php($bag = $errors->getBag($bagName ?? 'default'))
@if ($bag->any())
    <div class="alert alert-danger">
        <div class="fw-semibold mb-1"><i class="bi bi-exclamation-octagon me-1"></i>Periksa kembali isian berikut:</div>
        <ul class="mb-0 small">@foreach ($bag->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
@endif
