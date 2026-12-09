<aside class="srp-sidebar" aria-label="Navigasi utama">
    <a href="{{ route('home') }}" class="srp-brand">
        <span class="srp-logo"><i class="bi bi-cup-hot"></i></span>
        <span>SMART RESTAURANT<small>POINT OF SALE</small></span>
    </a>
    <nav class="srp-nav">
        <a href="{{ route('home') }}" @class(['active' => request()->routeIs('home')])>
            <i class="bi bi-house"></i> Beranda
        </a>

        @canany(['users.manage', 'roles.manage', 'settings.manage', 'audit.view'])
            <div class="srp-nav-label">Sistem</div>
        @endcanany
        @can('users.manage')
            <a href="{{ route('admin.users.index') }}" @class(['active' => request()->routeIs('admin.users.*')])>
                <i class="bi bi-people"></i> Pengguna
            </a>
        @endcan
        @can('roles.manage')
            <a href="{{ route('admin.roles.index') }}" @class(['active' => request()->routeIs('admin.roles.*')])>
                <i class="bi bi-shield-lock"></i> Peran &amp; Hak Akses
            </a>
        @endcan
        @can('settings.manage')
            <a href="{{ route('admin.settings.edit') }}" @class(['active' => request()->routeIs('admin.settings.*')])>
                <i class="bi bi-sliders"></i> Pengaturan
            </a>
        @endcan
        @can('audit.view')
            <a href="{{ route('admin.audit.index') }}" @class(['active' => request()->routeIs('admin.audit.*')])>
                <i class="bi bi-journal-text"></i> Audit Log
            </a>
        @endcan
    </nav>
</aside>
