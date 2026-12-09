# Kebijakan Keamanan

## Versi yang Didukung

Perbaikan keamanan diberikan untuk versi rilis terbaru pada branch `main`. Selama proyek masih di bawah versi 1.0.0, hanya versi terbaru yang didukung.

## Melaporkan Kerentanan

Jangan melaporkan kerentanan melalui issue publik. Gunakan fitur **Private vulnerability reporting** GitHub (tab Security → Report a vulnerability) pada repository ini. Sertakan deskripsi masalah, langkah reproduksi, dampak yang mungkin, dan versi yang terdampak. Laporan akan ditanggapi sesegera mungkin, dan pelapor akan diberi kredit setelah perbaikan dirilis bila menghendaki.

## Praktik Keamanan dalam Proyek

Aplikasi memakai autentikasi session Laravel dengan regenerasi session saat login, password bcrypt, pembatasan percobaan login, CSRF token pada setiap form, escape output Blade, query berparameter, validasi server pada setiap input, dan otorisasi berbasis permission pada setiap rute. Aktivitas sensitif dicatat di audit log yang tidak dapat diubah melalui aplikasi. Rahasia hanya disimpan di `.env`, yang dikecualikan dari Git; CI menjalankan Gitleaks untuk mendeteksi secret yang tidak sengaja ter-commit serta `composer audit` dan Dependabot untuk kerentanan dependensi.

Sejak versi 0.9.0, setiap respons web membawa header keamanan berikut:
- `Content-Security-Policy` yang hanya mengizinkan sumber dari server sendiri, melarang plugin, dan melarang halaman dibingkai situs lain.
- `X-Frame-Options`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, dan `Cross-Origin-Opener-Policy`.
- `Cache-Control: no-store` untuk halaman yang memerlukan login.
- HSTS bila diakses lewat HTTPS.

CSP masih mengizinkan skrip inline karena beberapa halaman memakai skrip inline kecil; memindahkannya ke file terpisah atau memakai nonce adalah pekerjaan lanjutan. Login dibatasi lima percobaan per akun per menit dan dua puluh per alamat IP per menit. Backup dibuat tanpa alat eksternal, diverifikasi dengan checksum SHA-256, disimpan di luar folder `public`, dan tidak pernah dikirim ke GitHub. Restore hanya tersedia dari terminal dan selalu didahului backup pengaman. Perintah `php artisan pos:security-check` memeriksa kesiapan instalasi: mode debug, `APP_KEY`, akun database root tanpa password, password awal, PIN penyetuju, umur backup, lokasi backup, file `.env` yang terekspos, cookie sesi, migration, dan folder storage.

## Tanggung Jawab Operator

Pemilik usaha yang memasang aplikasi ini bertanggung jawab mengganti password awal, membatasi akses jaringan ke komputer server (misalnya hanya jaringan lokal outlet), menjaga `APP_DEBUG=false` di lingkungan operasional, memperbarui XAMPP/PHP secara berkala, menjadwalkan backup harian dan menyalin backup secara berkala ke media terpisah (lihat `docs/BACKUP.md`), memakai akun database khusus berpassword alih-alih `root` tanpa password, serta menjalankan `php artisan pos:security-check` setelah setiap perubahan konfigurasi. Server bawaan `php artisan serve` dimaksudkan untuk jaringan lokal tepercaya; jangan membukanya ke internet.
