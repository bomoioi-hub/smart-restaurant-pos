# Changelog

Semua perubahan penting pada proyek ini dicatat di file ini. Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/) dan penomoran versi mengikuti [Semantic Versioning](https://semver.org/lang/id/).

## [Unreleased]

## [0.2.0] - 2026-12-09 — Phase 2: Master data, menu, bahan baku, supplier, resep

### Ditambahkan
- Migration `ingredient_units`, `ingredient_categories`, `suppliers`, `ingredients`, `ingredient_unit_conversions`, `ingredient_movements`, `categories`, `products`, `product_variants`, `product_modifiers`, `product_availability_schedules`, `recipes`, `recipe_items`.
- Satuan standar (g, kg, ons, ml, l, pcs, lusin) dan satuan kemasan (pack, botol, dus, karton, sachet, butir) yang faktornya ditetapkan per bahan. Konversi lintas dimensi tanpa faktor khusus ditolak.
- `StockService` sebagai satu-satunya pintu perubahan saldo bahan: kunci baris, tolak saldo negatif, biaya rata-rata tertimbang bergerak, ledger append-only, dan audit untuk pergerakan manual. Pemeriksaan kecukupan stok (`assertAvailable`) disiapkan untuk POS Phase 3.
- Manajemen bahan baku dengan stok awal (harga diinput per satuan pilihan lalu dikonversi ke harga per satuan dasar), stok minimum/maksimum, supplier utama, lead time, konversi satuan khusus, riwayat ledger, dan filter stok menipis.
- Manajemen menu: kategori, SKU, barcode opsional, foto (unggahan tervalidasi, nama file acak), harga jual, status ketersediaan, varian dengan selisih harga dan satu default, topping/modifier, dan jadwal ketersediaan per hari dan jam.
- Resep berversi untuk produk, varian (menggantikan resep dasar), dan topping/modifier (menambah bahan), dengan persentase waste, recipe costing per bahan, HPP dan margin per menu, serta riwayat versi.
- Supplier dengan kontak, lead time, dan soft delete.
- `DemoDataSeeder` (manual) berisi contoh Cafe Latte sesuai master prompt.
- 95 test baru (total 183) termasuk skenario Cafe Latte, rata-rata bergerak, invarian ledger, konversi satuan, unggahan foto, dan matriks hak akses Phase 2.

### Diubah
- Audit log mencatat nilai "sesudah" setelah cast model sehingga sebanding dengan nilai "sebelum".

## [0.1.0] - 2026-12-09 — Phase 1: Fondasi

### Ditambahkan
- Proyek Laravel 13 dengan zona waktu Asia/Jakarta, bahasa Indonesia, dan aset Bootstrap 5, Bootstrap Icons, serta font Inter yang disimpan lokal (berjalan tanpa internet).
- Spesifikasi teknis, arsitektur, ERD seluruh sistem, dan roadmap di folder `docs/`.
- Migration `roles`, `permissions`, `role_permissions`, `users` (username, status aktif, wajib ganti password, soft delete), `system_settings`, dan `audit_logs`.
- Login dengan username atau email, pembatasan percobaan per username+IP (5 kali per menit) dan per IP, regenerasi session, logout via POST, serta pengeluaran otomatis akun yang dinonaktifkan saat session masih aktif.
- Paksaan ganti password untuk akun awal dan akun yang ditandai administrator.
- RBAC berbasis permission dengan enam peran bawaan (Super Admin, Owner, Manager, Kasir, Staf Dapur, Staf Inventori) dan 32 permission; matriks dapat diubah Super Admin melalui antarmuka.
- Manajemen pengguna: daftar dengan pencarian dan filter, tambah, ubah, hapus (soft delete), dengan perlindungan agar sistem selalu memiliki minimal satu Super Admin aktif.
- Pengaturan sistem (identitas usaha, pajak PBJT, service charge, pembulatan tunai, struk) dengan nilai desimal tanpa floating point.
- Audit log append-only untuk login, logout, login gagal, perubahan pengguna, hak akses, pengaturan, dan password, lengkap dengan data sebelum/sesudah, IP, dan user agent.
- 88 test otomatis (autentikasi, rate limit, CSRF, RBAC, XSS, manajemen pengguna, pengaturan, audit log, seeder) yang lulus pada SQLite dan MariaDB.
- GitHub Actions: lint PHP, Composer validate, Pint, test matriks PHP 8.3/8.4 × SQLite/MariaDB, uji migration fresh/rollback, Composer audit, Gitleaks, dependency review, dan Dependabot.
- Skrip Windows `scripts/setup.bat` dan `scripts/start-pos.bat`.
- Lisensi GPL-3.0-or-later.
