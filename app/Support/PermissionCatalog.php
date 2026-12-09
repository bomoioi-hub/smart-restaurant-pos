<?php

namespace App\Support;

/**
 * Sumber tunggal daftar permission dan matriks peran bawaan.
 *
 * Seeder, pengujian, dan dokumentasi (docs/TECHNICAL_SPECIFICATION.md §8)
 * merujuk ke kelas ini sehingga matriks tidak tersebar di banyak tempat.
 * Permission untuk modul phase berikutnya sudah didaftarkan sejak awal agar
 * matriks peran stabil; permission tersebut belum membuka halaman apa pun
 * sampai modulnya diimplementasikan.
 */
final class PermissionCatalog
{
    public const SUPER_ADMIN = 'super_admin';

    public const OWNER = 'owner';

    public const MANAGER = 'manager';

    public const CASHIER = 'cashier';

    public const KITCHEN = 'kitchen_staff';

    public const INVENTORY = 'inventory_staff';

    /**
     * @return array<string, array{display: string, group: string}>
     */
    public static function permissions(): array
    {
        return [
            'dashboard.view' => ['display' => 'Melihat dashboard', 'group' => 'Dashboard'],
            'pos.access' => ['display' => 'Mengakses halaman kasir (POS)', 'group' => 'Penjualan'],
            'orders.view' => ['display' => 'Melihat riwayat pesanan', 'group' => 'Penjualan'],
            'orders.discount' => ['display' => 'Mengajukan diskon', 'group' => 'Penjualan'],
            'discounts.approve' => ['display' => 'Menyetujui diskon', 'group' => 'Penjualan'],
            'orders.void' => ['display' => 'Mengotorisasi void transaksi', 'group' => 'Penjualan'],
            'orders.refund' => ['display' => 'Mengotorisasi refund', 'group' => 'Penjualan'],
            'shifts.manage' => ['display' => 'Membuka dan menutup shift sendiri', 'group' => 'Shift Kasir'],
            'shifts.view_all' => ['display' => 'Melihat semua shift kasir', 'group' => 'Shift Kasir'],
            'tables.manage' => ['display' => 'Mengelola meja', 'group' => 'Meja'],
            'kitchen.access' => ['display' => 'Mengakses Kitchen Display', 'group' => 'Dapur'],
            'menu.view' => ['display' => 'Melihat menu', 'group' => 'Menu'],
            'menu.manage' => ['display' => 'Mengelola menu dan harga', 'group' => 'Menu'],
            'recipes.manage' => ['display' => 'Mengelola resep', 'group' => 'Menu'],
            'ingredients.view' => ['display' => 'Melihat bahan baku dan stok', 'group' => 'Inventori'],
            'ingredients.manage' => ['display' => 'Mengelola master bahan baku', 'group' => 'Inventori'],
            'stock.adjust' => ['display' => 'Stock in/out, penyesuaian, dan waste', 'group' => 'Inventori'],
            'stock.opname' => ['display' => 'Melakukan stock opname', 'group' => 'Inventori'],
            'suppliers.manage' => ['display' => 'Mengelola supplier', 'group' => 'Pembelian'],
            'purchases.manage' => ['display' => 'Membuat dan mengelola pembelian', 'group' => 'Pembelian'],
            'purchases.receive' => ['display' => 'Memvalidasi penerimaan barang', 'group' => 'Pembelian'],
            'expenses.manage' => ['display' => 'Mengelola pengeluaran', 'group' => 'Keuangan'],
            'customers.view' => ['display' => 'Melihat pelanggan', 'group' => 'Pelanggan'],
            'customers.manage' => ['display' => 'Mengelola pelanggan', 'group' => 'Pelanggan'],
            'reports.view' => ['display' => 'Melihat laporan operasional', 'group' => 'Laporan'],
            'reports.financial' => ['display' => 'Melihat laporan laba rugi', 'group' => 'Laporan'],
            'ai.view' => ['display' => 'Melihat prediksi dan insight AI', 'group' => 'AI'],
            'ai.manage' => ['display' => 'Melatih model dan mengatur AI', 'group' => 'AI'],
            'audit.view' => ['display' => 'Melihat audit log', 'group' => 'Sistem'],
            'users.manage' => ['display' => 'Mengelola pengguna', 'group' => 'Sistem'],
            'roles.manage' => ['display' => 'Mengelola peran dan hak akses', 'group' => 'Sistem'],
            'settings.manage' => ['display' => 'Mengubah pengaturan sistem', 'group' => 'Sistem'],
            'backup.manage' => ['display' => 'Backup dan restore database', 'group' => 'Sistem'],
        ];
    }

    /**
     * @return array<string, array{display: string, description: string, permissions: list<string>|string}>
     */
    public static function roles(): array
    {
        return [
            self::SUPER_ADMIN => [
                'display' => 'Super Admin',
                'description' => 'Mengatur seluruh sistem.',
                'permissions' => '*',
            ],
            self::OWNER => [
                'display' => 'Owner',
                'description' => 'Mengakses seluruh laporan dan AI dashboard.',
                'permissions' => [
                    'dashboard.view', 'orders.view', 'discounts.approve', 'orders.void', 'orders.refund', 'shifts.view_all',
                    'menu.view', 'ingredients.view', 'expenses.manage', 'customers.view',
                    'reports.view', 'reports.financial', 'ai.view', 'ai.manage', 'audit.view',
                ],
            ],
            self::MANAGER => [
                'display' => 'Manager',
                'description' => 'Mengelola operasional dan inventori.',
                'permissions' => [
                    'dashboard.view', 'pos.access', 'orders.view', 'orders.discount', 'discounts.approve', 'orders.void',
                    'orders.refund', 'shifts.manage', 'shifts.view_all', 'tables.manage', 'kitchen.access',
                    'menu.view', 'menu.manage', 'recipes.manage', 'ingredients.view', 'ingredients.manage',
                    'stock.adjust', 'stock.opname', 'suppliers.manage', 'purchases.manage',
                    'purchases.receive', 'expenses.manage', 'customers.view', 'customers.manage',
                    'reports.view', 'ai.view',
                ],
            ],
            self::CASHIER => [
                'display' => 'Kasir',
                'description' => 'Melakukan transaksi dan mengelola shift.',
                'permissions' => [
                    'pos.access', 'orders.view', 'orders.discount', 'shifts.manage', 'tables.manage',
                    'menu.view', 'customers.view', 'customers.manage',
                ],
            ],
            self::KITCHEN => [
                'display' => 'Staf Dapur',
                'description' => 'Mengelola status pesanan dapur.',
                'permissions' => ['kitchen.access'],
            ],
            self::INVENTORY => [
                'display' => 'Staf Inventori',
                'description' => 'Mengelola stok dan pembelian.',
                'permissions' => [
                    'menu.view', 'ingredients.view', 'ingredients.manage', 'stock.adjust', 'stock.opname',
                    'suppliers.manage', 'purchases.manage', 'purchases.receive',
                ],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function permissionsFor(string $role): array
    {
        $definition = self::roles()[$role]['permissions'] ?? [];

        return $definition === '*' ? array_keys(self::permissions()) : $definition;
    }
}
