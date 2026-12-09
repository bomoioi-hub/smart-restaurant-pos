@extends('layouts.app')
@section('title', 'Pengaturan')
@section('subtitle', 'Identitas usaha, pajak, service charge, dan struk.')
@section('content')
<form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" novalidate>
    @csrf @method('PUT')
    <div class="row g-3">
        @foreach ($groups as $group => $definitions)
            <div class="col-xl-6">
                <div class="card h-100">
                    <div class="card-header">{{ $group }}</div>
                    <div class="card-body">
                        @foreach ($definitions as $key => $def)
                            @php($value = old($key, $values[$key] ?? $def['default']))
                            <div class="mb-3">
                                @if ($def['type'] === 'boolean')
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch" id="{{ $key }}" name="{{ $key }}" value="1" @checked($value)>
                                        <label class="form-check-label" for="{{ $key }}">{{ $def['label'] }}</label>
                                    </div>
                                @elseif (in_array('in:58,80', $def['rules']) || in_array('in:0,100,500,1000', $def['rules']))
                                    @php($options = in_array('in:58,80', $def['rules']) ? [58 => '58 mm', 80 => '80 mm'] : [0 => 'Tanpa pembulatan', 100 => 'Rp 100', 500 => 'Rp 500', 1000 => 'Rp 1.000'])
                                    <label class="form-label" for="{{ $key }}">{{ $def['label'] }}</label>
                                    <select class="form-select @error($key) is-invalid @enderror" id="{{ $key }}" name="{{ $key }}">
                                        @foreach ($options as $optValue => $optLabel)
                                            <option value="{{ $optValue }}" @selected((string) $value === (string) $optValue)>{{ $optLabel }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <label class="form-label" for="{{ $key }}">{{ $def['label'] }}</label>
                                    <input class="form-control @error($key) is-invalid @enderror" id="{{ $key }}" name="{{ $key }}" value="{{ $value }}"
                                           @if ($def['type'] === 'decimal') inputmode="decimal" @endif>
                                @endif
                                @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                @isset($def['description'])<div class="form-text">{{ $def['description'] }}</div>@endisset
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="card mt-3"><div class="card-header">Logo usaha (struk &amp; invoice)</div><div class="card-body row g-3 align-items-center">
        <div class="col-md-2">@if ($logo)<img src="{{ asset('storage/'.$logo) }}" alt="Logo" class="img-fluid border rounded">@else<span class="text-secondary small">Belum ada logo</span>@endif</div>
        <div class="col-md-6"><input type="file" class="form-control @error('logo') is-invalid @enderror" name="logo" accept="image/png,image/jpeg">
            <div class="form-text">PNG/JPG maks. 1 MB. Logo dicetak hitam-putih di printer thermal.</div>
            @if ($logo)<div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="remove_logo"><label class="form-check-label" for="remove_logo">Hapus logo</label></div>@endif</div>
    </div></div>
    <button class="btn btn-primary mt-4" type="submit"><i class="bi bi-check2 me-1"></i>Simpan pengaturan</button>
</form>
@endsection
