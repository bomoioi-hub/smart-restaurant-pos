# Spesifikasi Teknis SMART RESTAURANT POS

Dokumen ini adalah acuan teknis tunggal untuk pengembangan SMART RESTAURANT POS. Setiap keputusan yang memengaruhi perhitungan uang, stok, atau keamanan dicatat di sini beserta alasannya, sehingga perubahan di kemudian hari dapat ditelusuri. Dokumen ini disusun pada tahap persiapan (sebelum Phase 1) dan diperbarui setiap kali sebuah keputusan berubah.

## 1. Ruang Lingkup

SMART RESTAURANT POS adalah aplikasi Point of Sale dan manajemen operasional untuk **satu outlet** kafe atau restoran. Cakupannya meliputi kasir (dine-in, takeaway, delivery), manajemen meja, Kitchen Display System, menu dengan varian dan modifier, resep yang mengurangi stok bahan baku secara otomatis, inventori dengan ledger pergerakan stok, pembelian ke supplier, shift kasir, pengeluaran, pelanggan, laporan keuangan, audit log, serta layanan AI terpisah untuk memprediksi kebutuhan stok dan pendapatan. Multi-outlet, akuntansi buku besar penuh (jurnal debit-kredit), integrasi payment gateway, dan aplikasi pemesanan mandiri oleh pelanggan berada di luar ruang lingkup versi 1.0.

## 2. Teknologi dan Versi

| Komponen | Pilihan | Catatan |
|---|---|---|
| Runtime web | PHP 8.3 – 8.5 | Laravel 13 mensyaratkan PHP ≥ 8.3. Untuk XAMPP Windows disarankan build PHP 8.4. |
| Framework | Laravel 13.x | Versi stabil terbaru saat proyek dimulai (13.46.0). |
| Database | MySQL 8 / MariaDB 10.6+ | Diuji terhadap MariaDB 10.11 (bawaan XAMPP terbaru memakai MariaDB). |
| Frontend | Blade, Bootstrap 5.3, Bootstrap Icons, JavaScript (Fetch API), Chart.js | Seluruh aset disimpan lokal di `public/vendor` agar aplikasi tetap berjalan tanpa internet dan tanpa perlu Node.js di komputer kasir. |
| Aritmetika desimal | `brick/math` | Dipakai untuk kuantitas bahan dan biaya per satuan agar tidak ada floating point. |
| AI service | Python 3.11+, FastAPI, Pandas, NumPy, scikit-learn, XGBoost (opsional) | Proses terpisah di `ai-engine/`, dipanggil Laravel melalui HTTP lokal dengan API key. |
| CI | GitHub Actions | Lint, test SQLite + MariaDB, audit dependensi, pemindaian secret. |

## 3. Keputusan Bisnis yang Sudah Ditetapkan

Bagian ini mencatat keputusan pemilik proyek yang mengikat implementasi.

**Lisensi.** Kode sumber dirilis dengan GNU General Public License v3.0 or later (GPL-3.0-or-later). Konsekuensinya, siapa pun boleh memakai, mempelajari, mengubah, dan mendistribusikan aplikasi ini, tetapi setiap distribusi versi modifikasi wajib menyertakan kode sumbernya di bawah lisensi yang sama. GPL tidak mewajibkan pembukaan kode bila aplikasi hanya dijalankan sebagai layanan web tanpa didistribusikan; celah ini hanya ditutup oleh AGPL. Semua dependensi utama (Laravel, Bootstrap, Bootstrap Icons, Inter, brick/math) berlisensi MIT/OFL yang kompatibel dengan GPL-3.0.

**Metode harga pokok bahan (HPP).** Biaya bahan baku dihitung dengan **rata-rata tertimbang bergerak** (weighted moving average). Setiap kali penerimaan barang divalidasi, biaya rata-rata bahan diperbarui dengan rumus:

```
biaya_rata2_baru = (stok_lama × biaya_rata2_lama + qty_masuk × harga_satuan_masuk) / (stok_lama + qty_masuk)
```

Jika stok lama bernilai nol atau negatif, biaya rata-rata baru sama dengan harga satuan masuk. Pengeluaran stok (penjualan, waste, penyesuaian keluar) dibebankan dengan biaya rata-rata yang berlaku saat pengeluaran terjadi, dan nilai itu disimpan pada baris ledger sehingga laporan historis tidak berubah ketika harga beli berubah kemudian.

**Stok tidak cukup memblokir transaksi.** Pesanan tidak dapat dikirim ke dapur maupun dibayar bila ada bahan yang stoknya tidak cukup menurut resep. Kasir melihat daftar bahan yang kurang beserta jumlah kekurangannya. Konsekuensinya, saldo stok bahan tidak pernah negatif karena penjualan, dan akurasi data stok (stock opname rutin, penerimaan barang yang tepat waktu) menjadi prasyarat operasional. Manager dapat menonaktifkan sementara sebuah menu bila bahannya habis.

**Semua diskon wajib disetujui manager.** Diskon item maupun diskon transaksi, berapa pun nilainya, hanya tersimpan bila disetujui pengguna yang memiliki permission `discounts.approve` (bawaan: Owner, Manager, Super Admin). Kasir memanggil atasan, atasan memasukkan username dan PIN di perangkat kasir, lalu sistem menerbitkan token persetujuan sekali pakai yang berlaku 5 menit, terikat pada kasir peminta dan jenis aksinya. Pengguna yang sendiri memiliki permission tersebut tidak perlu token; persetujuannya tetap tercatat atas namanya. Mekanisme yang sama dipakai untuk void (`orders.void`) dan refund (`orders.refund`). Percobaan PIN dibatasi 5 kali per menit per kasir dan setiap kegagalan dicatat di audit log.

## 4. Konvensi Uang dan Pembulatan

Semua nilai uang pada dokumen transaksi (harga jual, subtotal, diskon, pajak, service charge, total, pembayaran, kembalian, pengeluaran, nilai pembelian) disimpan sebagai **BIGINT dalam satuan Rupiah utuh**. Rupiah dalam praktik transaksi tidak memakai pecahan sen, sehingga integer menghindari kesalahan floating point tanpa kehilangan presisi. Biaya per satuan dasar bahan (misalnya Rp 0,2750 per gram) disimpan sebagai `DECIMAL(18,4)`, dan kuantitas bahan sebagai `DECIMAL(18,4)` dalam satuan dasar. Perhitungan desimal di PHP memakai `brick/math`; tipe `float` dilarang untuk uang dan kuantitas stok.

Pembulatan pajak dan service charge dilakukan **per transaksi** (bukan per item) ke Rupiah terdekat dengan aturan *half up*. Pembulatan total ke kelipatan tertentu (Rp 100, 500, atau 1.000; half-up) bersifat opsional melalui pengaturan dan dicatat terpisah sebagai `rounding_amount` agar laporan omzet tetap dapat direkonsiliasi. Pada implementasi v0.3.0 pembulatan diterapkan pada total tagihan apa pun metode bayarnya, karena satu tagihan dapat dibayar dengan beberapa metode sekaligus.

## 5. Rumus Transaksi

Rumus mengikuti master prompt dan diperjelas urutannya:

```
subtotal_item      = Σ (harga_satuan_item + Σ harga_modifier) × qty − diskon_item
subtotal           = Σ subtotal_item
diskon_transaksi   = nominal, atau persen × subtotal (dibulatkan half up)
dasar_layanan      = subtotal − diskon_transaksi
service_charge     = dasar_layanan × tarif_service_charge
dasar_pajak        = dasar_layanan + service_charge      (dapat diatur: tanpa service charge)
pajak              = dasar_pajak × tarif_pajak
total              = subtotal − diskon_transaksi + pajak + service_charge (+ pembulatan tunai)
kembalian          = uang_diterima − total             (hanya untuk porsi tunai)
```

Pajak yang dimaksud adalah Pajak Barang dan Jasa Tertentu (PBJT) atas makanan dan/atau minuman menurut UU Nomor 1 Tahun 2022 tentang Hubungan Keuangan antara Pemerintah Pusat dan Pemerintahan Daerah. Menurut ulasan Hukumonline, dasar pengenaannya adalah jumlah yang dibayarkan konsumen dengan tarif paling tinggi 10% yang ditetapkan melalui peraturan daerah (Hukumonline, t.t.), dan Bapenda DKI Jakarta menjelaskan bahwa bila ada potongan harga maka dasar pengenaannya adalah jumlah setelah dikurangi potongan (CNN Indonesia, 2024). Karena tarif dan rincian dasar pengenaan ditetapkan oleh perda masing-masing daerah, aplikasi tidak mengunci angka apa pun: tarif pajak, tarif service charge, dan apakah service charge termasuk dasar pajak adalah pengaturan yang wajib diverifikasi pemilik usaha terhadap perda setempat. Nilai bawaan (pajak 10%, service charge 0%, service charge termasuk dasar pajak) hanyalah titik awal.

## 6. Siklus Pesanan dan Stok

Pesanan melewati status `draft` → `held` (opsional, tunda) → `submitted` (dikirim ke dapur) → `paid` → `completed`. Takeaway dan delivery umumnya dibayar di muka sehingga `submitted` dan `paid` terjadi dalam satu langkah; dine-in dapat berupa *open bill* yang dibayar setelah makan.

Stok bahan **dikurangi saat pesanan disubmit**, bukan saat dibayar, karena pada saat itulah dapur mulai memakai bahan. Pengecekan kecukupan stok (keputusan blokir di atas) dilakukan pada langkah yang sama di dalam satu database transaction dengan `SELECT … FOR UPDATE` pada baris bahan, sehingga dua kasir yang menjual bersamaan tidak dapat sama-sama lolos dengan stok yang sama. Pesanan yang ditahan (`held`) belum mengurangi stok.

Void (pembatalan) hanya untuk pesanan yang belum dibayar, memerlukan persetujuan pemegang `orders.void`, dan wajib disertai alasan. Petugas memilih apakah bahan dikembalikan ke stok (movement `sale_reversal` dengan biaya saat terjual) atau terbuang (pasangan `sale_reversal` + `waste`, sehingga stok tetap berkurang tetapi tercatat sebagai waste). Sejak Phase 4 pilihan bawaannya otomatis: item yang tiket dapurnya masih "menunggu" dikembalikan ke stok, sedangkan item yang sudah "dimasak", "siap", atau "disajikan" dicatat sebagai waste. Petugas tetap dapat memilih manual "semua kembali" atau "semua terbuang". Refund atas pesanan lunas memerlukan persetujuan pemegang `orders.refund`, dapat penuh atau per item, mencatat baris pembayaran bertipe `refund`, dan memberikan pilihan eksplisit apakah stok dikembalikan. Nilai refund dialokasikan proporsional terhadap total akhir (termasuk diskon transaksi, service charge, pajak, dan pembulatan) dengan metode sisa terbesar; refund terakhir sebuah baris mengambil sisa alokasinya sehingga refund penuh selalu sama persis dengan total dibayar. Transaksi yang sudah dibayar tidak pernah dihapus secara fisik; statusnya berubah dan seluruh riwayat tetap tersimpan.

### Dapur dan meja

Setiap pengiriman pesanan ke dapur menerbitkan satu tiket dapur; item yang ditambahkan kemudian menerbitkan tiket tambahan bernomor urut. Status tiket hanya maju satu langkah (menunggu → dimasak → siap → disajikan) dan setiap perubahan mencatat waktu serta petugasnya, sehingga durasi pengerjaan (diterima sampai siap) dapat dilaporkan. Layar dapur dan kasir memperbarui data dengan polling ringan setiap 4–8 detik. Meja mengikuti sesi pemakaian: terisi saat pesanan dine-in dikirim, "dibersihkan" setelah lunas, dan tersedia kembali setelah ditandai staf. Gabung meja memindahkan seluruh item pesanan sumber ke pesanan tujuan (diskon transaksi harus dihapus dulu agar tidak berlaku tanpa persetujuan), dan kedua meja dilepas bersama saat tagihan gabungan lunas.

### Pembelian dan persediaan

Purchase order dibuat sebagai draft dan masih dapat diubah sampai ditandai "sudah dipesan"; setelah itu isinya terkunci. Barang yang datang dicatat sebagai penerimaan (goods receipt) berstatus draft, dan **stok baru bertambah ketika penerimaan divalidasi** oleh pemegang `purchases.receive`. Validasi menambah stok dengan harga beli per satuan dasar sehingga biaya rata-rata bergerak ikut diperbarui. Penerimaan tidak boleh melebihi sisa pesanan (termasuk draft yang belum divalidasi), dan penerimaan yang sudah divalidasi tidak dapat dibatalkan; koreksinya melalui retur. PO hanya dapat dibatalkan selama belum ada penerimaan tervalidasi. Retur ke supplier langsung mengurangi stok; stok yang keluar dinilai dengan biaya rata-rata saat itu (konsisten dengan metode HPP), sedangkan pengurang utang dihitung dari harga beli di PO. Pembayaran supplier tidak boleh melebihi sisa utang dan tidak dapat dihapus.

Penyesuaian stok manual (waste, kedaluwarsa, stok keluar, stok masuk) wajib disertai alasan dan tercatat di ledger serta audit log. Stock opname membuat lembar hitung berisi salinan stok sistem; saat difinalkan, stok sistem dibaca ulang dengan kunci baris dan selisih dihitung terhadap saldo saat finalisasi, sehingga penjualan yang terjadi di antara pembuatan lembar dan finalisasi tidak terhitung sebagai selisih palsu. Hanya satu opname draft yang boleh terbuka. Tanggal kedaluwarsa dicatat per penerimaan; sistem belum melacak sisa per batch (FIFO), sehingga laporan barang mendekati kedaluwarsa bersifat pengingat untuk dicek fisik.

### Laporan dan pengeluaran

Laporan memakai definisi berikut agar omzet, laba kotor, dan laba bersih terpisah jelas dan dapat direkonsiliasi. Pendapatan diakui pada saat pesanan lunas (`paid_at`) untuk pesanan berstatus lunas, refund sebagian, atau refund penuh. Refund diakui pada tanggal refund dan dipisah menjadi porsi pajak dan non-pajak secara proporsional terhadap tagihan aslinya. **Pendapatan bersih** = total tagihan − pajak − refund (tanpa porsi pajak), sehingga sama dengan penjualan setelah diskon + service charge + pembulatan − refund. Pajak PBJT dilaporkan terpisah sebagai titipan, bukan pendapatan. **HPP** = biaya bahan (`order_items.cost_total`, dinilai dengan rata-rata bergerak saat stok dikurangi) untuk pesanan yang lunas pada periode, dikurangi biaya bahan yang dikembalikan ke stok karena refund pada periode. **Laba kotor** = pendapatan bersih − HPP. **Selisih persediaan** = nilai waste, kedaluwarsa, hasil opname, dan penyesuaian stok (positif = kerugian). **Laba bersih** = laba kotor − selisih persediaan − pengeluaran operasional.

Pembelian bahan ke supplier tidak dicatat sebagai pengeluaran karena bahan masuk persediaan dan baru menjadi biaya ketika terpakai; mencatatnya juga sebagai pengeluaran akan menghitung biaya yang sama dua kali. Perbedaan kecil antara nilai stok yang diretur (biaya rata-rata) dan potongan utang (harga beli PO) belum dimasukkan ke laba rugi. Pengeluaran tidak pernah dihapus; kesalahan dibatalkan dengan alasan dan tetap terlihat. Pengeluaran kas yang dicatat kasir di shift otomatis menjadi pengeluaran berkategori (bawaan "Kas kecil (shift)"); nominal, tanggal, dan metodenya terkunci karena sudah masuk perhitungan kas shift, dan pengeluaran tersebut tidak dapat dibatalkan dari menu Pengeluaran. Laporan penjualan per menu menampilkan nilai baris setelah diskon item tetapi sebelum diskon transaksi. Laporan per metode pembayaran memakai tanggal pembayaran, sehingga pembayaran sebagian pada hari yang berbeda dihitung pada harinya masing-masing. Setiap ekspor PDF/Excel dicatat di audit log.

### AI lokal

Prakiraan dibuat oleh layanan `ai-engine` dan dipicu manual (menu Prakiraan AI atau `php artisan ai:train`), tidak terjadwal otomatis. Laravel mengirim hanya angka agregat harian: penjualan tanpa pajak dan porsi per menu untuk 15 menu terlaris 90 hari terakhir, sampai hari kemarin. Layanan memilih model terbaik di antara tiga baseline dan dua model pohon berdasarkan WAPE pada backtest rolling origin, menolak membuat prakiraan bila data kurang dari 28 hari, dan hanya menguji model machine learning setelah 84 hari. Rentang ketidakpastian berasal dari galat backtest dan hanya ditampilkan bila galatnya cukup banyak, disertai cakupan aktual pada data uji terakhir. Kebutuhan bahan dihitung dari prakiraan porsi × resep dasar dan merupakan saran, bukan pembelian otomatis. Rincian dan rujukan ada di [AI.md](AI.md).

### Insight bisnis dan AI cloud

Insight dibuat atas permintaan pemegang `ai.manage` untuk periode 7 hari sampai kemarin, dibanding 7 hari sebelumnya. Insight lokal berbasis aturan selalu dibuat dan tidak memerlukan internet. Interpretasi cloud hanya dipakai bila (1) pemilik mengaktifkan izin di aplikasi, (2) `AI_CLOUD_API_KEY` diisi, dan (3) batas harian (`AI_CLOUD_DAILY_LIMIT`, bawaan 20) belum tercapai. Yang dikirim adalah ringkasan angka agregat dan, bila diizinkan, nama menu/bahan; data pelanggan, nama kasir, nomor transaksi, dan kredensial tidak pernah dikirim. Pemilik dapat melihat isi data sebelum mengizinkan. Fakta yang sama dalam satu hari tidak dikirim ulang. Setiap angka dalam teks cloud dicocokkan otomatis dengan data; angka yang tidak cocok ditampilkan sebagai peringatan. Bila cloud gagal (jaringan, kunci, kuota), sistem menyimpan insight lokal beserta alasannya. Tidak ada alur kasir yang memanggil AI cloud.

## 7. Konversi Satuan

Setiap bahan memiliki satu **satuan dasar** dalam salah satu dimensi: massa (gram), volume (mililiter), atau hitungan (pcs). Satuan lain dalam dimensi yang sama dikonversi dengan faktor tetap (1 kg = 1000 g, 1 L = 1000 ml). Konversi lintas dimensi atau satuan kemasan (misalnya 1 karton susu = 12 × 1000 ml, atau 1 butir telur ≈ 60 g) didefinisikan per bahan pada tabel `ingredient_unit_conversions`. Seluruh saldo dan ledger disimpan dalam satuan dasar; konversi hanya terjadi pada saat input dan tampilan. Persentase waste pada resep menaikkan kebutuhan bahan: `kebutuhan = qty_resep × (1 + waste% / 100)`.

### Resep yang berlaku saat penjualan

Untuk satu baris penjualan, resep varian yang aktif **menggantikan** resep dasar produk (misalnya ukuran Large memakai susu lebih banyak), sedangkan resep setiap topping atau modifier yang dipilih **ditambahkan**. Varian tanpa resep memakai resep dasar. Modifier tanpa resep (misalnya "less ice") tidak memengaruhi stok dan hanya menjadi catatan dapur. Menu tanpa resep tidak mengurangi stok dan HPP-nya dicatat Rp 0; daftar menu menandai kondisi ini agar mudah dilengkapi.

## 8. Peran dan Hak Akses

Setiap pengguna memiliki tepat satu peran. Hak akses diperiksa per *permission*, bukan per nama peran, sehingga matriks dapat diubah Super Admin tanpa mengubah kode. Super Admin selalu lolos semua pemeriksaan. Matriks bawaan:

| Permission | Super Admin | Owner | Manager | Cashier | Kitchen | Inventory |
|---|:-:|:-:|:-:|:-:|:-:|:-:|
| dashboard.view | ✓ | ✓ | ✓ | | | |
| pos.access, shifts.manage | ✓ | | ✓ | ✓ | | |
| orders.view | ✓ | ✓ | ✓ | ✓ | | |
| orders.discount (mengajukan diskon) | ✓ | | ✓ | ✓ | | |
| discounts.approve (menyetujui diskon) | ✓ | ✓ | ✓ | | | |
| orders.void, orders.refund | ✓ | ✓ | ✓ | | | |
| shifts.view_all | ✓ | ✓ | ✓ | | | |
| tables.manage | ✓ | | ✓ | ✓ | | |
| kitchen.access | ✓ | | ✓ | | ✓ | |
| menu.view | ✓ | ✓ | ✓ | ✓ | | ✓ |
| menu.manage, recipes.manage | ✓ | | ✓ | | | |
| ingredients.view | ✓ | ✓ | ✓ | | | ✓ |
| ingredients.manage, stock.adjust, stock.opname | ✓ | | ✓ | | | ✓ |
| suppliers.manage, purchases.manage, purchases.receive | ✓ | | ✓ | | | ✓ |
| expenses.manage | ✓ | ✓ | ✓ | | | |
| customers.view | ✓ | ✓ | ✓ | ✓ | | |
| customers.manage | ✓ | | ✓ | ✓ | | |
| reports.view | ✓ | ✓ | ✓ | | | |
| reports.financial | ✓ | ✓ | | | | |
| ai.view | ✓ | ✓ | ✓ | | | |
| ai.manage | ✓ | ✓ | | | | |
| audit.view | ✓ | ✓ | | | | |
| users.manage, roles.manage, settings.manage, backup.manage | ✓ | | | | | |

## 9. Kebutuhan Non-Fungsional

Aplikasi harus berjalan di Windows dengan XAMPP tanpa koneksi internet untuk semua fungsi kasir; layanan AI dan Cloud AI bersifat opsional dan kegagalannya tidak boleh menghambat transaksi. Halaman POS dioptimalkan untuk layar sentuh (target sentuh minimal 44 px, maksimal tiga ketukan untuk menambah item dan membayar tunai). Seluruh operasi yang mengubah uang atau stok dibungkus database transaction. Data pelanggan dan kredensial tidak pernah dikirim ke Cloud AI. Waktu sistem memakai zona Asia/Jakarta.

## 10. Hal yang Masih Perlu Diputuskan

Beberapa aturan bisnis belum ditetapkan dan akan dikonfirmasi pada phase terkait: apakah loyalty point diaktifkan dan nilai tukarnya (modul pelanggan Phase 6 sudah tersedia tanpa poin; kolom `customers.loyalty_points` disiapkan tetapi belum dipakai sampai aturannya diputuskan), format nomor pesanan (bawaan: `ORD-YYMMDD-0001`, reset harian), dan penyedia Cloud AI. Untuk yang terakhir, Phase 8 memakai Anthropic Claude (`claude-haiku-5-5`) sebagai driver bawaan karena belum ada keputusan; penyedia lain dapat ditambahkan sebagai driver tanpa mengubah bagian lain, dan fitur ini nonaktif sampai pemilik mengizinkan serta mengisi API key sendiri.

## Referensi

CNN Indonesia. (2024, 10 September). *Cara menghitung pajak untuk makanan dan minuman*. https://www.cnnindonesia.com/ekonomi/20240910115639-83-1142879/cara-menghitung-pajak-untuk-makanan-dan-minuman

Hukumonline. (t.t.). *Cara menghitung biaya pajak restoran*. https://www.hukumonline.com/klinik/a/cara-menghitung-biaya-pajak-restoran-lt5faba191bbdee/

Undang-Undang Republik Indonesia Nomor 1 Tahun 2022 tentang Hubungan Keuangan antara Pemerintah Pusat dan Pemerintahan Daerah. https://peraturan.bpk.go.id/Details/195325/uu-no-1-tahun-2022
