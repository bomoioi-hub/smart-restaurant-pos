# SMART RESTAURANT POS

[![CI](https://github.com/bomoioi-hub/smart-restaurant-pos/actions/workflows/ci.yml/badge.svg)](https://github.com/bomoioi-hub/smart-restaurant-pos/actions/workflows/ci.yml)
[![Lisensi: GPL v3+](https://img.shields.io/badge/lisensi-GPL--3.0--or--later-blue.svg)](LICENSE)

SMART RESTAURANT POS adalah aplikasi Point of Sale dan manajemen operasional untuk satu outlet kafe atau restoran. Aplikasi ini menggabungkan kasir yang cepat dan ramah layar sentuh, Kitchen Display System, inventori yang berkurang otomatis berdasarkan resep, pembelian ke supplier, shift kasir, laporan keuangan yang memisahkan omzet, laba kotor, dan laba bersih, serta layanan AI terpisah untuk memprediksi kebutuhan bahan baku dan pendapatan. Aplikasi dirancang berjalan lokal di Windows dengan XAMPP dan tetap dapat dipakai untuk transaksi tanpa koneksi internet.

## Status Pengembangan

Proyek dikembangkan bertahap dalam sepuluh phase (lihat [docs/ROADMAP.md](docs/ROADMAP.md)). Versi saat ini adalah **1.0.0**, dan seluruh sepuluh phase sudah selesai. Phase 1 menyediakan autentikasi aman, manajemen pengguna, peran dan hak akses berbasis permission, pengaturan sistem, dan audit log. Phase 2 menambahkan menu (varian, topping, jadwal, foto), bahan baku dengan konversi satuan dan ledger stok, supplier, serta resep berversi dengan perhitungan HPP rata-rata bergerak. Phase 3 menambahkan halaman kasir layar sentuh, pembayaran tunai/transfer/QRIS dan split payment, split bill, tahan/lanjutkan pesanan, void dan refund dengan persetujuan manager (semua diskon juga wajib disetujui), shift kasir, serta struk thermal 58/80 mm dan PDF. Phase 4 menambahkan Kitchen Display System dengan tiket dapur, notifikasi pesanan siap di kasir, serta papan meja dengan pindah dan gabung meja. Phase 5 menambahkan purchase order ke supplier, penerimaan barang yang baru menambah stok setelah divalidasi, faktur dan jatuh tempo, pembayaran dan retur supplier, daftar utang supplier, penyesuaian stok (waste, kedaluwarsa, stok masuk/keluar) dengan alasan wajib, stock opname dengan lembar hitung cetak, kartu stok seluruh bahan, dan daftar barang mendekati kedaluwarsa. Phase 6 menambahkan dashboard (penjualan hari ini, grafik 30 hari, menu terlaris, stok menipis, utang jatuh tempo), pencatatan pengeluaran operasional yang terhubung dengan kas shift, data pelanggan beserta riwayat belanjanya, laporan penjualan, dan laporan laba rugi yang dapat diunduh sebagai PDF maupun Excel. Phase 7 menambahkan layanan AI lokal opsional (Python/FastAPI di folder `ai-engine`) yang memprakirakan penjualan harian dan porsi menu terlaris tujuh hari ke depan, memilih model terbaik di antara baseline, Random Forest, dan XGBoost lewat backtesting tanpa kebocoran data, menyatakan terus terang bila data belum cukup, serta memperkirakan kebutuhan bahan dari resep (lihat [docs/AI.md](docs/AI.md)). Phase 8 menambahkan Insight Bisnis: ringkasan mingguan berbasis aturan yang selalu tersedia tanpa internet, ditambah interpretasi AI cloud opsional (bawaan: Claude) yang hanya menerima angka agregat tanpa data pelanggan, nonaktif sampai pemilik mengizinkan dan mengisi API key sendiri, dibatasi jumlah permintaan per hari, dan otomatis kembali ke insight lokal bila cloud gagal. Phase 9 menambahkan backup dan restore database tanpa alat eksternal (terverifikasi checksum, terjadwal harian lewat Windows Task Scheduler, tidak pernah dikirim ke GitHub), header keamanan, dan pemeriksaan kesiapan keamanan instalasi (lihat [docs/BACKUP.md](docs/BACKUP.md)). Phase 10 menambahkan skenario UAT otomatis "satu hari kafe" yang mencocokkan kas, stok, dan laba rugi dengan hitungan tangan, uji asap yang membuka setiap halaman aplikasi, serta daftar uji manual dan lembar pengesahan untuk outlet (lihat [docs/UAT.md](docs/UAT.md)). Rilis 1.0.0 berarti seluruh fitur di atas berfungsi dan lulus pengujian otomatis; sebelum dipakai melayani pelanggan sungguhan, outlet tetap perlu menjalankan uji manual di dokumen tersebut. README ini hanya mengklaim fitur yang sudah berfungsi dan teruji.

## Tampilan Aplikasi

Seluruh tangkapan layar di bawah diambil dari aplikasi yang berjalan dengan **data contoh (sintetis)**, bukan data toko sungguhan. Angka penjualan, prakiraan AI, dan laba rugi di dalamnya hanya ilustrasi dari data uji tersebut.

<table>
<tr><td width="50%" align="center"><img src="docs/images/01-login.png" alt="Login dengan batas percobaan"><br><sub>Login dengan batas percobaan</sub></td><td width="50%" align="center"><img src="docs/images/02-kasir.png" alt="Kasir layar sentuh"><br><sub>Kasir layar sentuh</sub></td></tr>
<tr><td width="50%" align="center"><img src="docs/images/03-varian-modifier.png" alt="Pilih varian dan topping"><br><sub>Pilih varian dan topping</sub></td><td width="50%" align="center"><img src="docs/images/04-pembayaran.png" alt="Pembayaran tunai, transfer, QRIS"><br><sub>Pembayaran tunai, transfer, QRIS</sub></td></tr>
<tr><td width="50%" align="center"><img src="docs/images/05-struk.png" alt="Struk thermal 58/80 mm"><br><sub>Struk thermal 58/80 mm</sub></td><td width="50%" align="center"><img src="docs/images/06-dapur-kds.png" alt="Kitchen Display System"><br><sub>Kitchen Display System</sub></td></tr>
<tr><td width="50%" align="center"><img src="docs/images/07-papan-meja.png" alt="Papan meja"><br><sub>Papan meja</sub></td><td width="50%" align="center"><img src="docs/images/08-dashboard.png" alt="Dashboard pemilik"><br><sub>Dashboard pemilik</sub></td></tr>
<tr><td width="50%" align="center"><img src="docs/images/09-resep-hpp.png" alt="Resep dan HPP"><br><sub>Resep dan HPP</sub></td><td width="50%" align="center"><img src="docs/images/10-purchase-order.png" alt="Purchase order ke supplier"><br><sub>Purchase order ke supplier</sub></td></tr>
<tr><td width="50%" align="center"><img src="docs/images/11-stock-opname.png" alt="Stock opname"><br><sub>Stock opname</sub></td><td width="50%" align="center"><img src="docs/images/12-kartu-stok.png" alt="Kartu stok (ledger)"><br><sub>Kartu stok (ledger)</sub></td></tr>
<tr><td width="50%" align="center"><img src="docs/images/13-laporan-penjualan.png" alt="Laporan penjualan"><br><sub>Laporan penjualan</sub></td><td width="50%" align="center"><img src="docs/images/14-laba-rugi.png" alt="Laporan laba rugi"><br><sub>Laporan laba rugi</sub></td></tr>
<tr><td width="50%" align="center"><img src="docs/images/15-prakiraan-ai.png" alt="Prakiraan AI dengan backtest"><br><sub>Prakiraan AI dengan backtest</sub></td><td width="50%" align="center"><img src="docs/images/16-insight-ai.png" alt="Insight bisnis lokal/cloud"><br><sub>Insight bisnis lokal/cloud</sub></td></tr>
<tr><td width="50%" align="center"><img src="docs/images/17-backup-keamanan.png" alt="Backup dan pemeriksaan keamanan"><br><sub>Backup dan pemeriksaan keamanan</sub></td><td width="50%" align="center"><img src="docs/images/18-hak-akses.png" alt="Peran dan hak akses"><br><sub>Peran dan hak akses</sub></td></tr>
</table>

<p align="center">
<img width="49%" alt="Tangkapan layar tambahan 1" src="https://github.com/user-attachments/assets/de6583a6-f8b3-4509-81ff-5e7ef7c50bdc">
<img width="49%" alt="Tangkapan layar tambahan 2" src="https://github.com/user-attachments/assets/1c331cf6-a055-4b22-b158-78289cee1d67">
</p>

## Teknologi

Laravel 13 (PHP 8.3+), MySQL/MariaDB, Blade dengan Bootstrap 5 dan Bootstrap Icons yang disimpan lokal, JavaScript (Fetch API), serta Python/FastAPI untuk layanan AI pada Phase 7–8. Perhitungan uang memakai integer Rupiah dan perhitungan desimal memakai `brick/math`, tanpa floating point.

## Mulai Cepat (Windows + XAMPP)

Pasang XAMPP dengan PHP 8.3 atau 8.4 dan Composer, jalankan Apache dan MySQL dari XAMPP Control Panel, lalu dari folder proyek jalankan `scripts\setup.bat` dan kemudian `scripts\start-pos.bat`. Aplikasi dapat diakses di `http://localhost:8000`. Panduan lengkap beserta troubleshooting ada di [docs/INSTALLATION.md](docs/INSTALLATION.md).

Untuk Linux/macOS atau instalasi manual:

```bash
cp .env.example .env          # sesuaikan DB_* lalu buat database-nya
composer install
php artisan key:generate
php artisan migrate --seed    # password Super Admin awal ditampilkan sekali di terminal
php artisan serve
```

Seeder membuat satu akun Super Admin dengan username `admin`. Bila `ADMIN_INITIAL_PASSWORD` di `.env` dikosongkan, seeder membuat password acak yang ditampilkan sekali di terminal; akun ini wajib mengganti password pada login pertama. Tidak ada password bawaan yang tertulis di kode sumber.

## Pengujian

```bash
php artisan test                       # SQLite in-memory
DB_CONNECTION=mysql DB_DATABASE=nama_db_test php artisan test   # MySQL/MariaDB
vendor/bin/pint --test                 # gaya kode
```

GitHub Actions menjalankan lint, test pada SQLite dan MariaDB untuk PHP 8.3 dan 8.4, uji migration, audit dependensi, dan pemindaian secret pada setiap push dan pull request.

## Dokumentasi

| Dokumen | Isi |
|---|---|
| [docs/TECHNICAL_SPECIFICATION.md](docs/TECHNICAL_SPECIFICATION.md) | Ruang lingkup, keputusan bisnis, rumus transaksi, matriks hak akses |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Arsitektur modular monolith dan AI service |
| [docs/DATABASE.md](docs/DATABASE.md) | ERD seluruh sistem dan konvensi tipe data |
| [docs/INSTALLATION.md](docs/INSTALLATION.md) | Instalasi Windows/XAMPP dan troubleshooting |
| [docs/AI.md](docs/AI.md) | Layanan AI lokal dan cloud, metode, dan rujukan |
| [docs/BACKUP.md](docs/BACKUP.md) | Backup, restore, dan jadwal harian |
| [docs/UAT.md](docs/UAT.md) | Skenario uji penerimaan dan lembar pengesahan |
| [docs/ROADMAP.md](docs/ROADMAP.md) | Rencana dan status tiap phase |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Alur Git, konvensi commit, standar kode |
| [SECURITY.md](SECURITY.md) | Kebijakan keamanan dan pelaporan kerentanan |
| [CHANGELOG.md](CHANGELOG.md) | Riwayat perubahan |

## Lisensi

Hak cipta © 2026 Fauzan Nur Ahmadi. Program ini adalah perangkat lunak bebas: Anda dapat mendistribusikan ulang dan/atau mengubahnya di bawah ketentuan GNU General Public License versi 3 atau (sesuai pilihan Anda) versi yang lebih baru, sebagaimana diterbitkan oleh Free Software Foundation. Program ini didistribusikan dengan harapan dapat bermanfaat, tetapi TANPA JAMINAN APA PUN. Lihat [LICENSE](LICENSE) untuk teks lengkapnya. Komponen pihak ketiga di `public/vendor` (Bootstrap, Bootstrap Icons, font Inter, Chart.js) mempertahankan lisensi aslinya yang disertakan di folder masing-masing.

## username passwod
untuk ujicoba https://pointofsale.infinityfree.me/ hubungi saya untuk username passwod
