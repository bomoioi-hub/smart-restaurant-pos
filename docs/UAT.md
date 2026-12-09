# Uji Penerimaan Pengguna (UAT)

Dokumen ini dipakai pemilik atau manager untuk memastikan SMART RESTAURANT POS benar-benar cocok dengan cara kerja outlet sebelum dipakai melayani pelanggan sungguhan. UAT terdiri dari dua bagian. Bagian pertama dijalankan otomatis oleh komputer setiap kali kode berubah, sehingga perhitungan uang dan stok selalu diperiksa ulang tanpa campur tangan manusia. Bagian kedua dijalankan oleh orang di outlet, karena hanya pengguna sungguhan yang dapat menilai apakah alur kerja terasa wajar, cepat, dan sesuai kebiasaan toko.

Rilis v1.0.0 berarti bagian otomatis sudah lulus dan seluruh fitur sudah berfungsi. Rilis ini **bukan** pernyataan bahwa outlet Anda sudah menyetujui aplikasi; persetujuan itu baru sah setelah lembar pengesahan di bagian akhir diisi oleh orang yang berwenang.

## 1. Skenario otomatis

Skenario "satu hari kafe" ada di `tests/Feature/Uat/CafeDayScenarioTest.php` dan menelusuri satu hari operasional dari awal sampai akhir dengan angka yang dihitung tangan di komentar kode. Gudang membuat purchase order kopi dan susu, barang diterima tetapi stok baru bertambah setelah penerimaan divalidasi, lalu harga pokok rata-rata bergerak dihitung ulang. Kasir menerima pesanan makan di tempat yang muncul di layar dapur dan dimasak sampai disajikan, lalu dibayar sebagian dengan QRIS dan sebagian tunai. Pesanan bawa pulang dengan topping dibayar tunai, diskon ditolak sampai manager memberi persetujuan, pesanan salah input dibatalkan dengan persetujuan dan bahannya dikembalikan, serta pesanan yang bahannya tidak cukup ditolak tanpa meninggalkan data setengah jadi. Pelanggan kemudian mengembalikan pesanan dan menerima refund tunai yang disetujui manager, kasir membeli es batu dari laci, dan shift ditutup.

Di akhir skenario, sistem memeriksa bahwa uang di laci seharusnya tepat Rp245.000 dan selisihnya nol, bahwa stok kopi dan susu sama dengan hitungan tangan, bahwa jumlah seluruh baris kartu stok sama persis dengan saldo stok, bahwa laporan laba rugi menghasilkan pendapatan Rp90.000, HPP Rp28.800, laba kotor Rp61.200, pengeluaran Rp15.000, dan laba bersih Rp46.200, serta bahwa pembatalan dan penutupan shift tercatat di audit log.

Uji asap `tests/Feature/Uat/PageSmokeTest.php` membuka setiap halaman aplikasi yang diambil langsung dari daftar rute, dalam keadaan data terisi dan layanan AI dimatikan. Tidak boleh ada satu halaman pun yang gagal dibuka oleh Super Admin, dan halaman admin harus menolak kasir dengan sopan (kode 403), bukan menampilkan galat. Karena daftar halamannya diambil otomatis, halaman yang ditambahkan kemudian ikut teruji tanpa perlu menulis tes baru.

Kedua tes berjalan bersama ratusan tes lain di SQLite dan MariaDB pada PHP 8.3 dan 8.4 setiap kali ada push atau pull request. Untuk menjalankannya sendiri:

```bash
php artisan test --filter=Uat
```

## 2. Skenario manual di outlet

Jalankan skenario berikut di komputer kasir dan perangkat dapur yang akan dipakai sungguhan, pada database uji atau database baru yang belum berisi transaksi asli. Gunakan menu dan bahan baku outlet Anda sendiri agar hasilnya bermakna. Setiap baris diisi "Lulus" bila hasil yang terlihat sama dengan hasil yang diharapkan, atau "Gagal" beserta catatan singkat bila berbeda. Satu kegagalan pada kolom yang ditandai **kritis** berarti aplikasi belum boleh dipakai melayani pelanggan.

| No | Peran | Langkah | Hasil yang diharapkan | Kritis | Hasil |
|---|---|---|---|---|---|
| M1 | Super Admin | Login pertama dengan password awal | Diminta mengganti password sebelum bisa membuka menu lain | Ya | |
| M2 | Super Admin | Buat akun kasir, dapur, gudang, dan manager; isi PIN manager | Setiap akun hanya melihat menu sesuai perannya | Ya | |
| M3 | Manager | Isi pengaturan toko (nama, alamat, pajak, service, pembulatan, ukuran struk) | Struk uji menampilkan data toko dan angka pajak sesuai pengaturan | Ya | |
| M4 | Gudang | Input bahan baku dengan stok awal dan harga per satuan | Kartu stok menampilkan stok awal; nilai persediaan sesuai | Ya | |
| M5 | Manager | Buat menu beserta resepnya | HPP per porsi tampil dan masuk akal dibanding harga jual | Tidak | |
| M6 | Kasir | Buka shift dengan modal awal | Halaman kasir terbuka; modal tercatat di shift | Ya | |
| M7 | Kasir | Pesanan makan di tempat, kirim ke dapur | Tiket muncul di layar dapur dalam beberapa detik | Ya | |
| M8 | Dapur | Ubah tiket menjadi dimasak lalu siap | Kasir menerima pemberitahuan pesanan siap | Tidak | |
| M9 | Kasir | Bayar tunai dengan uang lebih | Kembalian benar; struk tercetak rapi di printer thermal | Ya | |
| M10 | Kasir | Bayar sebagian QRIS sebagian tunai | Pesanan lunas; kedua metode tercatat terpisah | Ya | |
| M11 | Kasir | Beri diskon tanpa persetujuan, lalu dengan PIN manager | Tanpa PIN ditolak; dengan PIN diterima dan tercatat siapa yang menyetujui | Ya | |
| M12 | Kasir | Pesan menu melebihi stok bahan | Pesanan ditolak dan nama bahan yang kurang disebutkan | Ya | |
| M13 | Kasir | Batalkan pesanan yang belum dibayar | Wajib alasan dan PIN manager; stok kembali bila dipilih | Ya | |
| M14 | Manager | Refund sebagian pesanan yang sudah dibayar | Pesanan tidak terhapus; status menjadi refund sebagian; kas berkurang | Ya | |
| M15 | Kasir | Catat pengeluaran kas (misalnya beli es batu) | Muncul di shift dan di menu Pengeluaran | Tidak | |
| M16 | Kasir | Tutup shift, hitung uang di laci | Uang seharusnya dan selisih sesuai hitungan manual | Ya | |
| M17 | Gudang | Buat PO, terima barang tanpa validasi, lalu validasi | Stok baru bertambah setelah validasi | Ya | |
| M18 | Gudang | Stock opname dengan lembar hitung cetak | Selisih dicatat sebagai penyesuaian di kartu stok | Ya | |
| M19 | Pemilik | Buka dashboard, laporan penjualan, dan laba rugi; unduh PDF dan Excel | Angka sama dengan rekap manual hari itu; berkas terbuka normal | Ya | |
| M20 | Pemilik | Matikan internet, lalu lakukan transaksi | Kasir tetap berjalan normal | Ya | |
| M21 | Pemilik | Matikan layanan AI, buka menu Prakiraan AI | Muncul pesan layanan tidak aktif; menu lain tidak terganggu | Tidak | |
| M22 | Super Admin | Buat backup, verifikasi, lalu jalankan pemeriksaan keamanan | Backup terverifikasi; daftar hal yang perlu diperbaiki terbaca jelas | Ya | |
| M23 | Super Admin | Coba restore backup di komputer uji (bukan komputer toko) | Data kembali seperti saat backup dibuat | Ya | |
| M24 | Semua | Ulangi M7–M16 di tablet | Tombol mudah ditekan; tidak ada tampilan terpotong | Tidak | |

## 3. Sebelum dipakai melayani pelanggan

Setelah seluruh skenario kritis lulus, siapkan instalasi toko sesuai [INSTALLATION.md](INSTALLATION.md). Ubah `APP_ENV=production` dan `APP_DEBUG=false` di `.env`, pastikan seluruh akun sudah mengganti password awal dan setiap manager memiliki PIN, pakai user database khusus alih-alih root, daftarkan backup harian dengan `scripts\register-backup-task.bat`, lalu jalankan `php artisan pos:security-check` sampai tidak ada butir yang gagal. Hapus data uji dengan memulai dari database kosong, bukan dengan menghapus transaksi satu per satu, karena aplikasi memang tidak mengizinkan transaksi lunas dihapus permanen. Bila AI cloud ingin dipakai, aktifkan dari menu Pengaturan setelah membaca bagian privasi di [AI.md](AI.md).

## 4. Lembar pengesahan

| Peran | Nama | Tanggal | Hasil (Diterima / Diterima dengan catatan / Ditolak) | Tanda tangan |
|---|---|---|---|---|
| Pemilik | | | | |
| Manager | | | | |
| Perwakilan kasir | | | | |

Catatan perbaikan yang disepakati:

&nbsp;

&nbsp;
