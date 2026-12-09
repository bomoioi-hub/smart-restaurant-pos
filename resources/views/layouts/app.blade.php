<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Beranda') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('styles')
</head>
<body>
    @include('partials.sidebar')

    <div class="srp-main">
        <header class="srp-topbar">
            <button class="btn btn-light d-lg-none" type="button" data-srp-toggle="sidebar" aria-label="Buka menu">
                <i class="bi bi-list"></i>
            </button>
            <div class="flex-grow-1">
                <h1 class="srp-page-title">@yield('title', 'Beranda')</h1>
                @hasSection('subtitle')<p class="srp-page-sub">@yield('subtitle')</p>@endif
            </div>
            <div class="dropdown">
                <button class="btn btn-link text-decoration-none text-body d-flex align-items-center gap-2 p-0" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="srp-avatar">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</span>
                    <span class="d-none d-md-inline text-start lh-sm">
                        <span class="fw-semibold d-block">{{ auth()->user()->name }}</span>
                        <small class="text-secondary">{{ auth()->user()->role?->display_name }}</small>
                    </span>
                    <i class="bi bi-chevron-down small"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                    <li><a class="dropdown-item" href="{{ route('password.change') }}"><i class="bi bi-key me-2"></i>Ganti password</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Keluar</button>
                        </form>
                    </li>
                </ul>
            </div>
        </header>

        <main class="srp-content">
            @yield('content')
        </main>

        <footer class="px-4 py-3 text-secondary small border-top bg-white">
            {{ config('app.name') }} v{{ config('app.version') }} · Lisensi GPL-3.0-or-later
        </footer>
    </div>

    @include('partials.flash')
    @include('partials.confirm-modal')

    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('js/app.js') }}"></script>
    @stack('scripts')
</body>
</html>
