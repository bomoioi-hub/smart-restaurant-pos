# Changelog

Semua perubahan penting pada proyek ini dicatat di file ini. Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/) dan penomoran versi mengikuti [Semantic Versioning](https://semver.org/lang/id/).

## [Unreleased]

## [1.1.3] - 2026-12-31

### Diperbaiki
- Nomor versi yang ditampilkan aplikasi disamakan dengan nomor rilis. Rilis `V.1.1.2` berisi kode yang sama dengan 1.1.0 dan masih menampilkan versi 1.1.0. Tidak ada perubahan fitur.

## [1.1.0] - 2026-12-31

### Diubah
- README memuat tautan situs uji coba dan nomor versi terkini.

### Keamanan
- Dependensi PHP yang terkena advisory keamanan diperbarui di `composer.lock` (antara lain Guzzle, komponen Symfony, CommonMark, HTML5, Carbon, dan email-validator), sehingga `composer audit` kembali bersih.

## [1.0.2] - 2026-12-09

### Diperbaiki
- Backup dari menu tidak lagi gagal di hosting yang menonaktifkan fungsi `chmod` (misalnya InfinityFree).

## [1.0.1] - 2026-12-09

### Diperbaiki
- Tautan CSS/JS dipaksa memakai https bila `APP_ENV=production` dan `APP_URL` memakai https, agar halaman tidak rusak di hosting yang memutus HTTPS di proxy depan (misalnya InfinityFree).

## [1.0.0] - 2026-12-09 — Phase 10: Integrasi akhir dan UAT

### Ditambahkan
- Skenario UAT otomatis `tests/Feature/Uat/CafeDayScenarioTest.php`: satu hari operasional dari PO, penerimaan tervalidasi, pesanan dapur, pembayaran QRIS + tunai, diskon dengan persetujuan, void, penolakan stok kurang, refund, pengeluaran kas, sampai tutup shift. Kas laci, stok, kecocokan kartu stok dengan saldo, dan laba rugi dicocokkan dengan hitungan tangan.
- Uji asap `tests/Feature/Uat/PageSmokeTest.php`: setiap halaman GET diambil dari router dan dibuka dengan data terisi serta layanan AI mati; tidak boleh ada yang gagal, dan halaman admin menolak kasir dengan 403.
- `docs/UAT.md`: penjelasan uji otomatis, 24 skenario uji manual di outlet (ditandai kritis/tidak), daftar persiapan sebelum dipakai melayani pelanggan, dan lembar pengesahan.
- Galeri tangkapan layar (data contoh) di README dan `docs/images`.

### Diperiksa
- Alur peramban pada database baru (Chrome): login pertama wajib ganti password, PIN persetujuan, buka shift, pesanan meja ke KDS, notifikasi siap di kasir, pembayaran dan struk, tutup shift tanpa selisih, serta halaman laporan, AI, dan backup. Tidak ada galat JavaScript maupun pelanggaran CSP.
- 300 test lulus di SQLite dan MariaDB.

## [0.9.0] - 2026-12-09 — Phase 9: Penguatan keamanan dan backup

### Ditambahkan
- Backup database tanpa `mysqldump`: format NDJSON terkompresi gzip, snapshot konsisten pada MySQL/MariaDB, checksum SHA-256 (file `.sha256` pendamping), hanya struktur untuk tabel sementara (sessions, cache, jobs), dan izin file 0600.
- Verifikasi backup (checksum, keterbacaan, kecocokan jumlah tabel/baris) lewat web dan `php artisan pos:backup:verify`.
- Restore lewat terminal `php artisan pos:restore`: konfirmasi `PULIHKAN`, mode pemeliharaan, backup pengaman otomatis, data dimasukkan dengan query berparameter, riwayat backup dipertahankan, dan driver harus sama.
- `php artisan pos:backup [--type] [--prune=N]`; skrip `scripts/backup-now.bat` dan `scripts/register-backup-task.bat` (backup harian lewat Windows Task Scheduler, menyimpan 30 file terbaru).
- Menu Sistem → Backup & Keamanan (permission `backup.manage`): buat, verifikasi, dan unduh backup. Setiap unduhan dicatat di audit log.
- Pemeriksaan kesiapan keamanan (web dan `php artisan pos:security-check`): mode/debug, `APP_KEY`, akun root tanpa password, password awal, PIN penyetuju, umur backup, lokasi backup, `.env` terekspos, cookie sesi, migration, folder storage, dan kunci AI.
- Middleware header keamanan: CSP (sumber lokal saja, `object-src 'none'`, `frame-ancestors 'self'`), `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, COOP, `Cache-Control: no-store` untuk halaman login, dan HSTS pada HTTPS. Diperiksa di 14 halaman utama dengan browser: tidak ada pelanggaran CSP.
- Migration `backup_histories`; dokumentasi `docs/BACKUP.md`; panduan membuat user database khusus di XAMPP.
- 10 test baru (total 297), termasuk siklus backup–ubah–restore–bandingkan di SQLite dan MariaDB dengan data berisi tanda kutip, baris baru, dan unicode.

### Diubah
- CI: `actions/checkout` v7, `actions/setup-python` v7, `gitleaks/gitleaks-action` v3, `actions/dependency-review-action` v5 (runtime Node 24). Dependabot menahan PHPUnit 13 karena membutuhkan PHP 8.4.

## [0.8.0] - 2026-12-09 — Phase 8: Insight bisnis dan AI cloud

### Ditambahkan
- Menu Insight Bisnis: ringkasan 7 hari terakhir dibanding minggu sebelumnya (pendapatan, pesanan, hari ramai/sepi, menu naik/turun, laba dan margin, selisih persediaan, pengeluaran, stok kritis, prakiraan, utang jatuh tempo).
- Insight lokal berbasis aturan yang selalu tersedia tanpa internet.
- Interpretasi AI cloud opsional melalui antarmuka driver (`CloudAiDriver`) dengan driver bawaan Anthropic Claude (`claude-haiku-5-5`, dapat diganti di `.env`).
- Hybrid routing dan fallback: cloud hanya dipakai bila pemilik mengizinkan, API key terisi, dan batas harian (bawaan 20) belum tercapai. Bila gagal, insight lokal tetap disimpan beserta alasannya.
- Hanya angka agregat yang dikirim; data pelanggan, nama kasir, nomor transaksi, dan kredensial tidak pernah dikirim. Pemilik dapat mempratinjau data dan memilih mengganti nama menu/bahan dengan kode.
- Pemeriksa angka (`NumberVerifier`) yang menandai angka dalam teks AI cloud yang tidak cocok dengan data.
- Fakta yang sama pada hari yang sama tidak dikirim ulang; jumlah token dicatat untuk memantau biaya.
- Pengaturan `ai_cloud_enabled` (bawaan mati) dan `ai_cloud_send_menu_names`; variabel `.env` `AI_CLOUD_*`.
- Migration `ai_insights`.
- 7 test baru (total 287), termasuk pemeriksaan bahwa nama/telepon/catatan pelanggan dan nama kasir tidak ikut terkirim, fallback saat jaringan putus atau kunci ditolak, batas harian, pratinjau data, dan hak akses.

## [0.7.0] - 2026-12-09 — Phase 7: AI lokal

### Ditambahkan
- Layanan `ai-engine` (Python 3.11+, FastAPI) yang berjalan di 127.0.0.1:8001, memakai kunci API (dibandingkan dengan `hmac.compare_digest`), tidak menyimpan data ke disk, dan mematikan dokumentasi interaktif.
- Pembentukan fitur tanpa kebocoran data: lag minimal = horizon dibulatkan ke kelipatan 7, rata-rata bergulir dari deret yang sudah digeser, plus fitur kalender (hari, akhir pekan, tanggal gajian, libur, promo).
- Lima kandidat: naive, seasonal naive mingguan, rata-rata 28 hari, Random Forest, dan XGBoost (opsional). Pemilihan berdasarkan WAPE pada backtest rolling origin (maksimal 5 fold); ML hanya dipakai bila mengalahkan baseline.
- Status kecukupan data: < 28 hari tanpa prakiraan, 28–83 hari hanya baseline, ≥ 84 hari ML ikut diuji.
- Rentang 80% dari sebaran galat backtest, disertai cakupan aktual pada fold terakhir; tidak ditampilkan bila galat < 30.
- Halaman Prakiraan AI: status layanan, grafik aktual vs prakiraan dengan rentang, akurasi dibanding "sama dengan minggu lalu", prakiraan porsi 15 menu terlaris, perkiraan kebutuhan bahan dan hari ketahanan stok, serta riwayat proses. Halaman detail model menampilkan perbandingan seluruh kandidat.
- Pengelolaan hari libur dan periode promo sebagai fitur model.
- Registri model (`ai_models`, `ai_model_metrics`, `ai_forecasts`) dan log proses (`ai_prediction_logs`); model lama dinonaktifkan, bukan dihapus.
- Perintah `php artisan ai:train`; skrip Windows `scripts/setup-ai.bat` (memasang paket dan membuat kunci acak) dan `scripts/start-ai.bat`.
- Dokumentasi metode beserta rujukan di `docs/AI.md`.
- 19 test Python (fitur tanpa kebocoran, backtest, status data, rentang, API) dan 8 test Laravel (agregasi tanpa pajak dan tanpa hari ini, isi permintaan hanya tanggal-angka, registri, kegagalan layanan, kebutuhan bahan, hak akses, kasir tidak pernah memanggil AI). Total test Laravel 280.

## [0.6.0] - 2026-12-09 — Phase 6: Dashboard, pengeluaran, pelanggan, laporan

### Ditambahkan
- Dashboard (permission `dashboard.view`): pendapatan dan pesanan hari ini dibanding kemarin, pesanan berjalan, shift terbuka, grafik penjualan 30 hari, komposisi metode bayar, menu terlaris 7 hari, stok di bawah minimum, dan utang supplier yang jatuh tempo dalam 7 hari. Ringkasan laba bulan berjalan hanya tampil untuk pemegang `reports.financial`.
- Laporan penjualan (`reports.view`): rincian tagihan (penjualan kotor, diskon, service charge, pajak, pembulatan, refund), penjualan harian, per menu, per kategori, per metode bayar, per kasir, per jenis pesanan, dan jam ramai.
- Laporan laba rugi (`reports.financial`): pendapatan bersih tanpa pajak, HPP, laba kotor, selisih persediaan, pengeluaran per kategori, laba bersih, dan margin. Definisinya didokumentasikan di spesifikasi teknis.
- Ekspor PDF (A4) dan Excel (.xlsx, nilai uang sebagai angka) untuk kedua laporan; setiap ekspor dicatat di audit log.
- Pengeluaran operasional dengan kategori yang dapat dikelola, nomor EX-, pembatalan beralasan (tidak pernah dihapus), dan filter periode/kategori/status.
- Pengeluaran kas di shift kasir otomatis menjadi pengeluaran berkategori; nominalnya terkunci agar tetap cocok dengan kas shift.
- Data pelanggan: daftar dengan pencarian dan urutan (belanja terbesar, kunjungan terbanyak, terakhir datang), detail dengan statistik kunjungan, total belanja, menu favorit, dan riwayat pesanan; tambah/ubah/hapus (soft delete, riwayat pesanan tetap utuh).
- Migration `expense_categories` dan `expenses`; seeder 12 kategori pengeluaran bawaan.
- Dependensi baru: `phpoffice/phpspreadsheet` 5.x (MIT) dan Chart.js 4.6.3 (MIT, disimpan lokal di `public/vendor/chartjs`).
- 10 test baru (total 272), termasuk rekonsiliasi laba rugi terhadap hitungan manual, pemisahan pajak pada refund, batas periode, isi file PDF/Excel, dan hak akses.

### Diperbaiki
- Filter tanggal pada kolom `date` kini memakai perbandingan tanggal, sehingga data pada hari batas (mis. jatuh tempo atau kedaluwarsa tepat hari ini) tidak terlewat di SQLite.
- Dua test audit log kini mencocokkan jenis data (`auditable_type`), bukan hanya ID.

### Belum termasuk
- Poin loyalitas pelanggan belum diaktifkan karena aturan dan nilai tukarnya belum diputuskan.

## [0.5.0] - 2026-12-09 — Phase 5: Pembelian dan persediaan

### Ditambahkan
- Purchase order: draft yang dapat diubah, tandai sudah dipesan (terkunci), batal dengan alasan (hanya bila belum ada penerimaan tervalidasi), cetak PO A4, satuan pembelian per bahan (mis. kg untuk bahan bersatuan gram) dengan faktor konversi yang disalin ke PO.
- Penerimaan barang: jumlah diterima per baris, surat jalan, tanggal kedaluwarsa, penerimaan sebagian, penolakan kelebihan terima (termasuk draft yang belum divalidasi). **Stok hanya bertambah saat penerimaan divalidasi** oleh pemegang `purchases.receive`; harga beli memperbarui biaya rata-rata bergerak.
- Faktur supplier (nomor, tanggal, jatuh tempo), pembayaran supplier (tunai/transfer/lainnya, tidak boleh melebihi sisa utang), status bayar otomatis, dan halaman Utang Supplier yang diurutkan menurut jatuh tempo.
- Retur ke supplier: mengurangi stok dan utang; retur tidak boleh melebihi barang yang diterima.
- Penyesuaian stok: waste, kedaluwarsa, stok keluar, stok masuk (dengan harga opsional), alasan wajib, satuan bebas sesuai konversi bahan.
- Stock opname: lembar hitung (semua bahan atau per kategori), simpan sementara, finalisasi yang menghitung selisih terhadap stok saat finalisasi, nilai selisih, lembar hitung cetak tanpa angka stok sistem, satu draft aktif.
- Kartu stok (ledger) seluruh bahan dengan filter bahan, jenis, dan tanggal beserta ringkasan nilai per jenis; laporan barang mendekati kedaluwarsa.
- Migration `purchases`, `purchase_items`, `purchase_receipts`, `purchase_receipt_items`, `supplier_payments`, `purchase_returns`, `purchase_return_items`, `stock_opnames`, `stock_opname_items`; nomor dokumen PO-, GR-, SP-, RT-, SO-.
- 10 test baru (total 262) untuk siklus pembelian lengkap, validasi penerimaan, aturan batal, penyesuaian stok, opname, dan hak akses.

## [0.4.0] - 2026-12-09 — Phase 4: Kitchen Display System dan manajemen meja

### Ditambahkan
- Kitchen Display System layar penuh: kolom Menunggu, Dimasak, Siap; pesanan masuk otomatis (polling 4 detik), nomor pesanan, jenis/meja, waktu dan durasi pengerjaan berjalan, catatan dan topping, penanda terlambat (> 15 menit), bunyi saat tiket baru, status hanya maju satu langkah (pending → cooking → ready → served).
- Kitchen Order Ticket untuk printer thermal 58/80 mm; tiket tambahan bila item ditambahkan ke open bill.
- Kasir melihat status dapur di daftar pesanan aktif dan mendapat notifikasi saat pesanan siap disajikan.
- Papan meja: status tersedia/terisi/dipesan/dibersihkan, pindah meja, gabung meja (tagihan digabung, kedua meja tercatat), reservasi, tandai selesai dibersihkan, dan riwayat pemakaian per meja dengan durasi.
- Setelah lunas meja berstatus "dibersihkan" sampai ditandai tersedia oleh staf.
- Void otomatis mengikuti status dapur: item yang belum dimasak dikembalikan ke stok, yang sudah dimasak dicatat sebagai waste; tiket dapur pesanan yang di-void dibatalkan.
- Migration `kitchen_orders`, `kitchen_order_items`, `table_sessions`, kolom `orders.merged_into_order_id`, status pesanan `merged`.
- 12 test baru (total 252) untuk dapur, durasi, void otomatis, sesi meja, pindah dan gabung meja.

### Diubah
- Meja yang pesanannya lunas kini berstatus "dibersihkan" (sebelumnya langsung "tersedia").

## [0.3.0] - 2026-12-09 — Phase 3: Kasir, pembayaran, shift, struk

### Ditambahkan
- Halaman kasir layar sentuh terpisah dari back office: kategori, pencarian/scan barcode, foto menu, varian, topping/modifier, catatan item, jumlah, dine-in/takeaway/delivery, pilihan meja, pelanggan (nama panggilan atau terdaftar).
- Alur pesanan: tahan (stok belum berkurang), lanjutkan, kirim ke dapur (stok berkurang sesuai resep dan diblokir bila kurang), tambah item ke open bill, split bill, void dengan otorisasi, refund penuh/sebagian dengan otorisasi.
- Pembayaran tunai (dengan tombol uang cepat dan kembalian), transfer, QRIS (nomor referensi wajib), split payment, dan pembayaran sebagian.
- Keputusan bisnis: **semua diskon (item maupun transaksi) wajib disetujui** pemegang permission baru `discounts.approve` (Owner, Manager, Super Admin) melalui username + PIN; token persetujuan sekali pakai, berlaku 5 menit, terikat pada kasir dan jenis aksi, dengan pembatasan percobaan PIN.
- PIN otorisasi (hash) yang diatur sendiri oleh pengguna di halaman Ganti Password.
- Shift kasir: buka dengan modal awal, kas masuk/keluar/pengeluaran kas, tutup shift dengan kas aktual dan selisih, laporan shift per metode pembayaran.
- Struk thermal 58/80 mm (cetak browser, cetak otomatis opsional), PDF struk, PDF invoice A4, logo usaha di pengaturan.
- Riwayat dan detail pesanan dengan HPP per item, riwayat pembayaran, refund, dan jejak persetujuan.
- Meja (daftar dasar; status terisi/tersedia otomatis), pelanggan dasar, metode pembayaran, nomor dokumen harian tanpa duplikasi.
- Migration `authorizations`, `orders`, `order_items`, `order_item_modifiers`, `payments`, `refunds`, `refund_items`, `cashier_shifts`, `shift_transactions`, `dining_tables`, `customers`, `payment_methods`, `document_sequences`, kolom PIN pada `users`.
- 57 test baru (total 240) mencakup rumus finansial dan pembulatan, stok, otorisasi, void, refund proporsional, shift, struk, PDF, dan hak akses.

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
