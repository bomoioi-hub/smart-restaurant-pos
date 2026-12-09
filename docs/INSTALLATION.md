# Panduan Instalasi (Windows + XAMPP)

Panduan ini menjelaskan pemasangan SMART RESTAURANT POS pada satu komputer Windows yang berperan sebagai server outlet. Perangkat kasir lain (tablet atau laptop) cukup membuka aplikasi melalui browser di jaringan lokal yang sama. Layanan AI (Python/FastAPI) bersifat opsional dan dijelaskan di bagian 7d; kasir tetap berfungsi penuh tanpa layanan ini.

## 1. Prasyarat

Laravel 13 membutuhkan PHP 8.3 atau lebih baru, sehingga unduh XAMPP untuk Windows dengan **PHP 8.3 atau 8.4** dari apachefriends.org. Pasang juga Composer dari getcomposer.org (saat instalasi, arahkan ke `C:\xampp\php\php.exe`) dan Git dari git-scm.com. Setelah XAMPP terpasang, buka `C:\xampp\php\php.ini`, pastikan baris `extension=intl`, `extension=zip`, `extension=gd`, dan `extension=fileinfo` tidak diawali titik koma, lalu restart Apache.

## 2. Mengaktifkan Apache dan MySQL

Buka **XAMPP Control Panel** dan klik **Start** pada Apache dan MySQL hingga keduanya berwarna hijau. Apache sebenarnya hanya dibutuhkan untuk phpMyAdmin bila Anda memakai server bawaan Laravel (`start-pos.bat`); pemakaian Apache sebagai server aplikasi dijelaskan di bagian 7.

## 3. Mengunduh Kode

```bat
cd C:\xampp\htdocs
git clone https://github.com/bomoioi-hub/smart-restaurant-pos.git
cd smart-restaurant-pos
```

## 4. Instalasi Otomatis

Jalankan `scripts\setup.bat`. Skrip ini memeriksa versi PHP dan Composer, membuat `.env` dari `.env.example`, memasang dependensi, membuat `APP_KEY`, membuat database `smart_restaurant_pos` (tekan Enter saat diminta password bila user `root` XAMPP tanpa password), menjalankan migration dan seeder, lalu menautkan folder storage. Bila XAMPP tidak berada di `C:\xampp`, jalankan dahulu `set XAMPP_DIR=D:\xampp` di Command Prompt yang sama.

**Catat password Super Admin** yang tercetak di layar oleh seeder. Password itu hanya ditampilkan sekali dan wajib diganti saat login pertama. Bila Anda ingin menentukan password awal sendiri, isi `ADMIN_INITIAL_PASSWORD` di `.env` sebelum menjalankan seeder, lalu kosongkan kembali setelahnya.

## 5. Instalasi Manual (alternatif)

Bila skrip gagal atau Anda ingin memahami tiap langkah: salin `.env.example` menjadi `.env` dan sesuaikan `DB_DATABASE`, `DB_USERNAME`, serta `DB_PASSWORD`; buat database melalui phpMyAdmin (`http://localhost/phpmyadmin`) dengan collation `utf8mb4_unicode_ci`; lalu jalankan:

```bat
composer install
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
```

## 6. Menjalankan Aplikasi

Jalankan `scripts\start-pos.bat` lalu buka `http://localhost:8000`. Dari tablet di jaringan yang sama, buka `http://ALAMAT-IP-KOMPUTER:8000` (cek alamat IP dengan perintah `ipconfig`). Izinkan akses jaringan privat ketika Windows Firewall bertanya. Server ini hanya untuk jaringan lokal outlet; jangan membukanya ke internet.

## 7. Menjalankan lewat Apache (opsional)

Untuk pemakaian harian tanpa jendela Command Prompt, arahkan Apache ke folder `public`. Tambahkan di `C:\xampp\apache\conf\extra\httpd-vhosts.conf`:

```apache
<VirtualHost *:80>
    ServerName pos.local
    DocumentRoot "C:/xampp/htdocs/smart-restaurant-pos/public"
    <Directory "C:/xampp/htdocs/smart-restaurant-pos/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Tambahkan `127.0.0.1 pos.local` ke `C:\Windows\System32\drivers\etc\hosts` (buka Notepad sebagai Administrator), ubah `APP_URL=http://pos.local` di `.env`, lalu restart Apache.

## 7a. Data contoh (opsional)

Untuk mencoba aplikasi tanpa mengetik data dari nol, jalankan `php artisan db:seed --class=DemoDataSeeder`. Perintah ini membuat beberapa bahan baku dengan stok awal, menu Cafe Latte (sesuai contoh resep di master prompt) lengkap dengan varian dan topping, serta Es Coklat. Semua kode data contoh diawali `DEMO-`. Jangan jalankan di database operasional yang sudah berisi data nyata.

## 7b. Printer struk thermal

Aplikasi mencetak struk melalui dialog cetak browser, sehingga printer thermal 58 mm atau 80 mm cukup terpasang sebagai printer Windows dengan driver dari pabrikannya. Atur lebar kertas di menu **Pengaturan → Struk**, lalu pada percobaan cetak pertama pilih printer thermal, ukuran kertas sesuai driver (mis. "80mm x Receipt"), margin **None**, skala **100%**, dan matikan header/footer browser. Di Google Chrome atau Microsoft Edge, pengaturan ini diingat untuk cetakan berikutnya. Bila "cetak otomatis" aktif, jendela struk terbuka dan dialog cetak muncul segera setelah pembayaran. Untuk arsip atau dikirim ke pelanggan, tersedia PDF struk dan PDF invoice A4 di halaman detail pesanan. Pencetakan langsung tanpa dialog (ESC/POS melalui aplikasi perantara seperti QZ Tray) belum termasuk versi ini.

## 7c. Persiapan sebelum kasir dipakai

Buat minimal satu meja (menu **Meja**) bila melayani dine-in. Setiap manager dan owner perlu mengatur **PIN persetujuan** di menu profil → Ganti password, karena semua diskon, pembatalan, dan refund yang dilakukan kasir memerlukan username dan PIN mereka. Kasir membuka shift dengan modal awal sebelum halaman kasir dapat dipakai, dan menutup shift dengan menghitung uang di laci di akhir giliran.

## 7d. Layanan AI lokal (opsional)

Prakiraan penjualan dan kebutuhan bahan dihitung oleh layanan Python terpisah di folder `ai-engine`. Pasang Python 3.11 atau lebih baru dari python.org dan centang pilihan "Add python.exe to PATH". Setelah itu jalankan `scripts\setup-ai.bat` sekali. Skrip ini membuat lingkungan Python tersendiri, memasang paket, dan membuat kunci API acak di `ai-engine\.env`, lalu menampilkan baris `AI_ENGINE_KEY=...` yang harus Anda salin ke file `.env` Laravel di folder utama. Jalankan `php artisan config:clear` setelah mengubah `.env`. Untuk menyalakan layanan, jalankan `scripts\start-ai.bat` dan biarkan jendelanya terbuka. Layanan hanya mendengarkan alamat 127.0.0.1 sehingga tidak dapat diakses dari perangkat lain. Buka menu **Prakiraan AI** lalu tekan **Latih ulang**, atau jalankan `php artisan ai:train` dari terminal. Prakiraan membutuhkan minimal 28 hari penjualan, dan model machine learning baru diuji setelah data mencapai 84 hari. Penjelasan metodenya ada di [AI.md](AI.md).

Menu **Insight Bisnis** selalu dapat membuat ringkasan lokal tanpa internet. Interpretasi AI cloud bersifat opsional dan berbayar. Untuk memakainya, buat API key di akun penyedia (bawaan: Anthropic Claude), isi `AI_CLOUD_API_KEY` di `.env`, jalankan `php artisan config:clear`, lalu aktifkan izinnya di menu Insight Bisnis. Gunakan tautan "Lihat data yang akan dikirim" untuk memeriksa isi ringkasan sebelum mengizinkan. Batas permintaan per hari diatur dengan `AI_CLOUD_DAILY_LIMIT`.

## 8. Pengaturan untuk Operasional

Setelah uji coba selesai, ubah `APP_ENV=production` dan `APP_DEBUG=false` di `.env`, jalankan `php artisan optimize`, lalu login sebagai Super Admin dan lengkapi menu **Pengaturan**: nama usaha, alamat, NPWPD, tarif pajak dan service charge sesuai perda setempat, serta lebar kertas struk.

**Akun database khusus.** XAMPP bawaan memakai user `root` tanpa password, sehingga program apa pun di komputer itu dapat membaca seluruh data. Buka `http://localhost/phpmyadmin` → tab **SQL**, lalu jalankan perintah berikut. Ganti `PASSWORD-KUAT` dengan password acak panjang.

```sql
CREATE USER 'srpos'@'localhost' IDENTIFIED BY 'PASSWORD-KUAT';
GRANT ALL PRIVILEGES ON smart_restaurant_pos.* TO 'srpos'@'localhost';
FLUSH PRIVILEGES;
```

Setelah itu isi `DB_USERNAME=srpos` dan `DB_PASSWORD=PASSWORD-KUAT` di `.env`, lalu jalankan `php artisan config:clear`. Sebaiknya beri juga password pada user `root` lewat phpMyAdmin (**User accounts**). Setelah itu, ubah juga password di `C:\xampp\phpMyAdmin\config.inc.php` agar phpMyAdmin tetap bisa login.

**Pemeriksaan keamanan dan backup.** Buka **Sistem → Backup & Keamanan** atau jalankan `php artisan pos:security-check`. Perbaiki setiap butir berstatus Gagal sebelum kasir dipakai, lalu jadwalkan backup harian dengan `scripts\register-backup-task.bat` (lihat [BACKUP.md](BACKUP.md)). Bila aplikasi dibuka lewat HTTPS, isi juga `SESSION_SECURE_COOKIE=true`.

## Troubleshooting

**"Your PHP version does not satisfy that requirement" saat composer install.** XAMPP Anda memakai PHP di bawah 8.3. Pasang XAMPP versi baru, atau pastikan Composer menunjuk ke `php.exe` yang benar dengan `composer -V` dan `where php`.

**"SQLSTATE[HY000] [2002] No connection could be made".** MySQL belum dijalankan di XAMPP Control Panel, atau port 3306 dipakai aplikasi lain. Start MySQL dan periksa `DB_PORT` di `.env`.

**"SQLSTATE[HY000] [1049] Unknown database".** Database belum dibuat. Buat lewat phpMyAdmin dengan nama yang sama dengan `DB_DATABASE`.

**"SQLSTATE[HY000] [1045] Access denied for user 'root'".** Password MySQL tidak sama dengan `DB_PASSWORD` di `.env`. Pada XAMPP bawaan, user `root` tidak memiliki password sehingga `DB_PASSWORD` dikosongkan.

**"Specified key was too long" saat migration.** Versi MySQL/MariaDB terlalu lama. Gunakan MariaDB 10.6+ atau MySQL 8 yang ada di XAMPP terbaru.

**Halaman error 419 "Sesi kedaluwarsa".** Halaman login dibiarkan terlalu lama atau cookie diblokir. Muat ulang halaman; bila sering terjadi dari tablet, pastikan `APP_URL` dan alamat yang dibuka sama.

**"Terlalu banyak percobaan login".** Pembatasan aktif setelah 5 kali gagal. Tunggu satu menit. Bila password Super Admin hilang, jalankan `php artisan tinker` lalu `App\Models\User::where('username','admin')->first()->update(['password' => 'PasswordBaru123', 'must_change_password' => true]);`.

**Tampilan tanpa gaya (CSS tidak termuat).** Aplikasi tidak dibuka dari folder `public` (misalnya `http://localhost/smart-restaurant-pos/`). Gunakan `start-pos.bat` atau virtual host pada bagian 7.

**"Class ... not found" setelah memperbarui kode.** Jalankan `composer install` dan `php artisan optimize:clear`.
