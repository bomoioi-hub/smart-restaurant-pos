# Roadmap Implementasi

Setiap phase dianggap selesai hanya bila kodenya berfungsi, memiliki migration, memiliki test yang lulus di SQLite dan MariaDB, dokumentasinya diperbarui, dan perubahannya di-commit pada branch `feature/*` lalu di-merge ke `develop`. Branch `main` hanya menerima merge dari `release/*` setelah CI hijau.

| Phase | Lingkup | Kriteria lulus utama | Status |
|---|---|---|---|
| 1 | Fondasi Laravel, database, autentikasi, RBAC, audit log, pengaturan sistem, ERD | Login/logout aman, rate limit, matriks permission teruji, audit tercatat | Selesai (v0.1.0) |
| 2 | Kategori, menu, varian, modifier, jadwal menu, bahan baku, satuan & konversi, supplier, resep berversi, recipe costing | Konversi satuan akurat, costing sesuai HPP rata-rata, invarian ledger | Selesai (v0.2.0) |
| 3 | POS kasir, keranjang, diskon, pajak, service charge, pembayaran tunai/transfer/QRIS, split payment, split bill, hold/resume, void, refund, shift kasir, struk 58/80 mm & PDF | Seluruh rumus finansial teruji, blokir stok kurang, transaksi atomik | Selesai (v0.3.0) |
| 4 | Kitchen Display System, tiket dapur, manajemen meja (status, pindah, gabung, riwayat) | Status dapur terlihat di POS via polling | Selesai (v0.4.0) |
| 5 | Purchase order, penerimaan tervalidasi, pembayaran & retur supplier, stock in/out, adjustment, opname, waste, expired | Stok hanya bertambah setelah penerimaan divalidasi | Selesai (v0.5.0) |
| 6 | Pengeluaran, pelanggan, laporan keuangan PDF/Excel, dashboard | Omzet, gross profit, net profit terpisah dan terekonsiliasi | Selesai (v0.6.0) |
| 7 | AI lokal: baseline, Random Forest/XGBoost, validasi time-series, backtesting, registry model | Tanpa data leakage, status data terbatas jujur | Selesai (v0.7.0) |
| 8 | Cloud AI, hybrid routing, fallback, business insight | POS tetap berjalan saat AI/cloud mati | Selesai (v0.8.0) |
| 9 | Penguatan CI, keamanan, backup & restore, dokumentasi lengkap | Semua workflow hijau, restore teruji | Selesai (v0.9.0) |
| 10 | Integrasi akhir, UAT, rilis v1.0.0 | Tidak ada error kritis | Selesai (v1.0.0) |
