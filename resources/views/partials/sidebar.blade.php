<aside class="srp-sidebar" aria-label="Navigasi utama">
    <a href="{{ route('home') }}" class="srp-brand">
        <span class="srp-logo"><i class="bi bi-cup-hot"></i></span>
        <span>SMART RESTAURANT<small>POINT OF SALE</small></span>
    </a>
    <nav class="srp-nav">
        <a href="{{ route('home') }}" @class(['active' => request()->routeIs('home')])>
            <i class="bi bi-house"></i> Beranda
        </a>
        @can('dashboard.view')
            <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
        @endcan

        @canany(['pos.access', 'orders.view', 'shifts.manage', 'shifts.view_all', 'tables.manage', 'kitchen.access'])
            <div class="srp-nav-label">Penjualan</div>
        @endcanany
        @can('pos.access')
            <a href="{{ route('pos.index') }}"><i class="bi bi-display"></i> Kasir (POS)</a>
        @endcan
        @can('orders.view')
            <a href="{{ route('orders.index') }}" @class(['active' => request()->routeIs('orders.*')])><i class="bi bi-receipt"></i> Riwayat Pesanan</a>
        @endcan
        @canany(['shifts.manage', 'shifts.view_all'])
            <a href="{{ route('shifts.index') }}" @class(['active' => request()->routeIs('shifts.*')])><i class="bi bi-cash-stack"></i> Shift Kasir</a>
        @endcanany
        @can('tables.manage')
            <a href="{{ route('tables.board') }}" @class(['active' => request()->routeIs('tables.*')])><i class="bi bi-grid-3x3-gap"></i> Meja</a>
        @endcan
        @can('kitchen.access')
            <a href="{{ route('kitchen.index') }}"><i class="bi bi-fire"></i> Dapur (KDS)</a>
        @endcan

        @can('menu.view')
            <div class="srp-nav-label">Menu</div>
            <a href="{{ route('menu.products.index') }}" @class(['active' => request()->routeIs('menu.products.*', 'menu.recipes.*')])>
                <i class="bi bi-cup-straw"></i> Daftar Menu
            </a>
            <a href="{{ route('menu.categories.index') }}" @class(['active' => request()->routeIs('menu.categories.*')])>
                <i class="bi bi-tags"></i> Kategori Menu
            </a>
        @endcan

        @canany(['ingredients.view', 'suppliers.manage', 'stock.adjust', 'stock.opname', 'purchases.manage', 'purchases.receive'])
            <div class="srp-nav-label">Inventori</div>
        @endcanany
        @can('ingredients.view')
            <a href="{{ route('inventory.ingredients.index') }}" @class(['active' => request()->routeIs('inventory.ingredients.*')])>
                <i class="bi bi-basket"></i> Bahan Baku
            </a>
            <a href="{{ route('inventory.categories.index') }}" @class(['active' => request()->routeIs('inventory.categories.*')])>
                <i class="bi bi-collection"></i> Kategori Bahan
            </a>
            <a href="{{ route('inventory.units.index') }}" @class(['active' => request()->routeIs('inventory.units.*')])>
                <i class="bi bi-rulers"></i> Satuan
            </a>
            <a href="{{ route('inventory.movements.index') }}" @class(['active' => request()->routeIs('inventory.movements.*')])>
                <i class="bi bi-journal-text"></i> Kartu Stok
            </a>
            <a href="{{ route('inventory.expiring') }}" @class(['active' => request()->routeIs('inventory.expiring')])>
                <i class="bi bi-hourglass-split"></i> Kedaluwarsa
            </a>
        @endcan
        @can('stock.adjust')
            <a href="{{ route('inventory.adjustments.create') }}" @class(['active' => request()->routeIs('inventory.adjustments.*')])>
                <i class="bi bi-sliders"></i> Penyesuaian Stok
            </a>
        @endcan
        @can('stock.opname')
            <a href="{{ route('inventory.opnames.index') }}" @class(['active' => request()->routeIs('inventory.opnames.*')])>
                <i class="bi bi-clipboard-check"></i> Stock Opname
            </a>
        @endcan
        @canany(['purchases.manage', 'purchases.receive'])
            <a href="{{ route('purchasing.purchases.index') }}" @class(['active' => request()->routeIs('purchasing.purchases.*', 'purchasing.receipts.*', 'purchasing.returns.*')])>
                <i class="bi bi-cart-check"></i> Pembelian (PO)
            </a>
        @endcanany
        @can('purchases.manage')
            <a href="{{ route('purchasing.payables') }}" @class(['active' => request()->routeIs('purchasing.payables')])>
                <i class="bi bi-wallet2"></i> Utang Supplier
            </a>
        @endcan
        @can('suppliers.manage')
            <a href="{{ route('purchasing.suppliers.index') }}" @class(['active' => request()->routeIs('purchasing.suppliers.*')])>
                <i class="bi bi-truck"></i> Supplier
            </a>
        @endcan

                @canany(['reports.view', 'reports.financial', 'expenses.manage', 'customers.view', 'ai.view'])
            <div class="srp-nav-label">Bisnis</div>
        @endcanany
        @can('reports.view')
            <a href="{{ route('reports.sales') }}" @class(['active' => request()->routeIs('reports.sales')])>
                <i class="bi bi-bar-chart-line"></i> Laporan Penjualan
            </a>
        @endcan
        @can('reports.financial')
            <a href="{{ route('reports.profit-loss') }}" @class(['active' => request()->routeIs('reports.profit-loss')])>
                <i class="bi bi-graph-up-arrow"></i> Laba Rugi
            </a>
        @endcan
        @can('ai.view')
            <a href="{{ route('ai.index') }}" @class(['active' => request()->routeIs('ai.*') && ! request()->routeIs('ai.insights.*')])>
                <i class="bi bi-cpu"></i> Prakiraan AI
            </a>
            <a href="{{ route('ai.insights.index') }}" @class(['active' => request()->routeIs('ai.insights.*')])>
                <i class="bi bi-lightbulb"></i> Insight Bisnis
            </a>
        @endcan
        @can('expenses.manage')
            <a href="{{ route('finance.expenses.index') }}" @class(['active' => request()->routeIs('finance.*')])>
                <i class="bi bi-receipt"></i> Pengeluaran
            </a>
        @endcan
        @can('customers.view')
            <a href="{{ route('customers.index') }}" @class(['active' => request()->routeIs('customers.*')])>
                <i class="bi bi-people"></i> Pelanggan
            </a>
        @endcan

@canany(['users.manage', 'roles.manage', 'settings.manage', 'audit.view', 'backup.manage'])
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
        @can('backup.manage')
            <a href="{{ route('admin.backups.index') }}" @class(['active' => request()->routeIs('admin.backups.*')])>
                <i class="bi bi-database-check"></i> Backup &amp; Keamanan
            </a>
        @endcan
        @can('audit.view')
            <a href="{{ route('admin.audit.index') }}" @class(['active' => request()->routeIs('admin.audit.*')])>
                <i class="bi bi-journal-text"></i> Audit Log
            </a>
        @endcan
    </nav>
</aside>
