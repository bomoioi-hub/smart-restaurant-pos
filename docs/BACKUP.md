# Backup dan Restore Database

Panduan ini menjelaskan cara membuat, memeriksa, menjadwalkan, dan memulihkan backup database SMART RESTAURANT POS (Phase 9). Backup berisi seluruh data usaha, termasuk transaksi, data pelanggan, dan akun pengguna. Karena itu file backup **tidak pernah** dikirim ke GitHub atau layanan cloud oleh aplikasi, dan harus disimpan di tempat yang aman.

## 1. Di mana backup disimpan

Secara bawaan, file backup berada di `storage\app\backups` di dalam folder aplikasi. Folder ini berada di luar folder `public`, sehingga tidak dapat diunduh lewat browser, dan dikecualikan dari Git. Lokasinya dapat diubah dengan `BACKUP_PATH` di `.env`, misalnya ke drive lain (`BACKUP_PATH=D:\BackupPOS`). Jangan pernah mengarahkannya ke dalam folder `public`; pemeriksaan keamanan akan menandainya sebagai gagal.

Setiap backup terdiri dari dua file. File `srpos-backup-TANGGAL-JAM-JENIS-KODE.ndjson.gz` berisi datanya, dan file dengan nama yang sama berakhiran `.sha256` berisi sidik jari (checksum SHA-256) untuk memastikan file tidak rusak atau diubah. Simpan kedua file itu bersama-sama.

Backup yang hanya ada di komputer kasir akan ikut hilang bila komputer rusak, terkena ransomware, atau dicuri. Salinlah folder backup secara berkala (misalnya setiap minggu) ke flashdisk atau hard disk eksternal yang disimpan terpisah dari komputer kasir, dan simpan media tersebut di tempat terkunci karena isinya data pribadi pelanggan.

## 2. Membuat backup

Dari aplikasi, Super Admin membuka menu **Sistem → Backup & Keamanan** lalu menekan **Backup sekarang**. Dari terminal (Command Prompt di folder aplikasi), jalankan:

```bat
C:\xampp\php\php.exe artisan pos:backup
```

Setiap backup langsung diverifikasi setelah dibuat. Pembuatan, verifikasi, dan setiap unduhan backup dicatat di audit log.

## 3. Backup harian otomatis

Jalankan `scripts\register-backup-task.bat` sekali (klik kanan, lalu **Run as administrator** bila diminta). Skrip ini mendaftarkan tugas **SRPOS Backup Harian** di Windows Task Scheduler yang menjalankan `scripts\backup-now.bat` setiap hari pukul 23:30. Jam lain dapat diberikan sebagai argumen, misalnya `register-backup-task.bat 22:00`. Komputer harus menyala dan MySQL di XAMPP harus berjalan pada jam tersebut. Backup terjadwal hanya menyimpan 30 file terbaru (opsi `--prune=30`), sedangkan backup pengaman yang dibuat sebelum restore tidak pernah dihapus otomatis. Hasil setiap backup terjadwal ditulis di `storage\logs\backup.log` dan terlihat di menu Backup & Keamanan. Untuk menghapus jadwal, jalankan `schtasks /Delete /TN "SRPOS Backup Harian" /F`.

## 4. Memeriksa keutuhan backup

Tombol **Verifikasi** di menu Backup & Keamanan, atau perintah berikut, memeriksa bahwa checksum cocok, file dapat dibaca sampai akhir, dan jumlah tabel serta baris sesuai catatan penutup di dalam file:

```bat
C:\xampp\php\php.exe artisan pos:backup:verify
C:\xampp\php\php.exe artisan pos:backup:verify NAMA-FILE.ndjson.gz
```

Tanpa nama file, yang diperiksa adalah backup terakhir yang berhasil. File yang dipindahkan ke komputer lain tetap dapat diverifikasi selama file `.sha256`-nya ikut disalin.

## 5. Memulihkan (restore)

Restore **mengganti seluruh isi database** dengan isi backup. Semua transaksi yang terjadi setelah backup dibuat akan hilang. Karena itu restore sengaja hanya tersedia dari terminal:

```bat
C:\xampp\php\php.exe artisan pos:restore NAMA-FILE.ndjson.gz
```

Langkah yang dilakukan sistem:

1. Memverifikasi keutuhan file.
2. Menampilkan tanggal, versi aplikasi, dan jumlah data di dalam backup, lalu meminta Anda mengetik `PULIHKAN`.
3. Memasukkan aplikasi ke mode pemeliharaan agar tidak ada transaksi selama proses.
4. Membuat **backup pengaman** (jenis `pre_restore`) dari kondisi database saat ini.
5. Mengganti tabel dengan isi backup.
6. Membersihkan cache dan menyalakan aplikasi kembali.

Riwayat backup tetap lengkap setelah restore, dan backup asal ditandai "Dipulihkan". Semua pengguna perlu login ulang. Bila hasil restore ternyata keliru, kondisi sebelumnya dapat dikembalikan dengan me-restore backup pengaman tersebut.

Restore hanya dapat dilakukan ke jenis database yang sama dengan saat backup dibuat (MySQL/MariaDB ke MySQL/MariaDB). Sebaiknya restore dilakukan ke aplikasi dengan versi yang sama atau lebih baru; setelah restore dari versi lama, jalankan `php artisan migrate --force` agar struktur tabel mengikuti versi aplikasi.

## 6. Latihan restore

Backup yang tidak pernah dicoba belum tentu dapat dipulihkan. Lakukan latihan restore minimal sekali sebulan di komputer atau database cadangan, bukan di komputer kasir yang sedang dipakai:

1. Pasang aplikasi di komputer lain atau buat database kosong lain.
2. Salin file backup beserta `.sha256`-nya.
3. Jalankan `pos:restore`.
4. Periksa bahwa laporan penjualan dan stok sesuai dengan komputer kasir.

Test otomatis proyek juga melakukan siklus backup–ubah data–restore–bandingkan pada SQLite dan MariaDB di setiap perubahan kode.

## 7. Cara kerja format backup

Backup tidak memerlukan `mysqldump`. Aplikasi membaca setiap tabel dan menulis satu catatan JSON per baris ke file terkompresi gzip, dengan urutan: header (format, versi format, jenis database, versi aplikasi, waktu), struktur setiap tabel beserta indeksnya, data dalam potongan 500 baris, dan penutup berisi jumlah tabel dan baris. Pada MySQL/MariaDB, pembacaan dilakukan di dalam satu snapshot transaksi (`START TRANSACTION WITH CONSISTENT SNAPSHOT`), sehingga backup tetap konsisten walaupun kasir sedang bertransaksi. Isi tabel sementara (`sessions`, `cache`, antrean job) tidak disalin, hanya strukturnya. Saat restore, data dimasukkan kembali dengan query berparameter, sehingga isi data (misalnya nama menu yang mengandung tanda kutip) tidak pernah dieksekusi sebagai perintah SQL.

Backup **tidak dienkripsi**: siapa pun yang memegang file dapat membaca isinya. Pengamanannya bergantung pada penyimpanan fisik yang aman dan hak akses folder.
