# Kebijakan Keamanan

## Versi yang Didukung

Perbaikan keamanan diberikan untuk versi rilis terbaru pada branch `main`. Selama proyek masih di bawah versi 1.0.0, hanya versi terbaru yang didukung.

## Melaporkan Kerentanan

Jangan melaporkan kerentanan melalui issue publik. Gunakan fitur **Private vulnerability reporting** GitHub (tab Security → Report a vulnerability) pada repository ini. Sertakan deskripsi masalah, langkah reproduksi, dampak yang mungkin, dan versi yang terdampak. Laporan akan ditanggapi sesegera mungkin, dan pelapor akan diberi kredit setelah perbaikan dirilis bila menghendaki.

## Praktik Keamanan dalam Proyek

Aplikasi memakai autentikasi session Laravel dengan regenerasi session saat login, password bcrypt, pembatasan percobaan login, CSRF token pada setiap form, escape output Blade, query berparameter, validasi server pada setiap input, dan otorisasi berbasis permission pada setiap rute. Aktivitas sensitif dicatat di audit log yang tidak dapat diubah melalui aplikasi. Rahasia hanya disimpan di `.env`, yang dikecualikan dari Git; CI menjalankan Gitleaks untuk mendeteksi secret yang tidak sengaja ter-commit serta `composer audit` dan Dependabot untuk kerentanan dependensi.

## Tanggung Jawab Operator

Pemilik usaha yang memasang aplikasi ini bertanggung jawab mengganti password awal, membatasi akses jaringan ke komputer server (misalnya hanya jaringan lokal outlet), menjaga `APP_DEBUG=false` di lingkungan operasional, memperbarui XAMPP/PHP secara berkala, dan menyimpan backup database di lokasi aman di luar folder proyek. Server bawaan `php artisan serve` dimaksudkan untuk jaringan lokal tepercaya; jangan membukanya ke internet.
