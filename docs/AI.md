# AI Lokal: Prakiraan Penjualan dan Kebutuhan Bahan

Dokumen ini menjelaskan cara kerja layanan AI di folder `ai-engine` (Phase 7), alasan setiap keputusan metodologis, serta batasan yang harus dipahami pemilik usaha sebelum memakai angkanya. Seluruh pemrosesan berjalan di komputer outlet: layanan hanya mendengarkan alamat `127.0.0.1`, tidak menyimpan data ke disk, dan hanya menerima angka agregat harian (tanggal dan nilai). Data pelanggan, nama kasir, maupun nomor transaksi tidak pernah dikirim. Kasir tetap berfungsi penuh bila layanan ini mati, karena tidak ada satu pun alur transaksi yang memanggilnya.

## 1. Apa yang diprakirakan

Sistem memprakirakan dua jenis deret harian untuk tujuh hari ke depan. Yang pertama adalah penjualan harian tanpa pajak, yaitu total tagihan dikurangi PBJT untuk pesanan yang lunas pada hari itu. Refund tidak dikurangkan dari deret ini karena jumlahnya kecil dan waktunya acak, sehingga lebih banyak menambah derau daripada informasi. Yang kedua adalah jumlah porsi terjual per menu untuk lima belas menu terlaris dalam 90 hari terakhir. Hari ini tidak pernah ikut dilatih karena penjualannya belum lengkap; memasukkannya akan membuat model mengira penjualan hari ini rendah. Data penjualan disusun oleh `app/Services/Ai/ForecastDataService.php` di sisi Laravel, yang juga mengisi hari tanpa penjualan dengan nilai nol agar deretnya tidak berlubang.

Prakiraan porsi menu kemudian dikalikan dengan resep dasar setiap menu oleh `StockNeedsService` untuk memperkirakan kebutuhan bahan dan berapa hari stok saat ini akan bertahan. Angka ini cenderung lebih rendah dari kebutuhan sebenarnya karena menu di luar lima belas terlaris, varian, dan topping tidak ikut dihitung. Halaman AI menyatakan batasan ini secara terbuka, dan angka kebutuhan dibulatkan ke atas sebagai sikap hati-hati.

## 2. Mencegah kebocoran data

Kebocoran data (*data leakage*) terjadi ketika model memakai informasi yang sebenarnya belum tersedia pada saat prakiraan dibuat. Kesalahan ini membuat akurasi pada pengujian tampak jauh lebih baik daripada kenyataan, dan termasuk kesalahan yang paling sering terjadi dalam penambangan data (Kaufman et al., 2012). Pada data deret waktu, kebocoran paling sering muncul dari dua hal: membagi data latih dan uji secara acak, dan memakai fitur yang dihitung dari hari-hari yang terlalu dekat dengan hari yang diprakirakan.

Berkas `app/features.py` mengatasi hal kedua dengan strategi *direct forecasting*. Fungsi `min_lag(horizon)` menghitung jarak lag terkecil yang aman, yaitu horizon dibulatkan ke atas ke kelipatan tujuh (horizon 7 hari menghasilkan lag 7, horizon 10 hari menghasilkan lag 14). Kelipatan tujuh dipilih agar Senin selalu dibandingkan dengan Senin, karena pola penjualan kafe umumnya mingguan. Fungsi `build_features` kemudian membentuk fitur dari nilai yang berjarak minimal sejauh lag tersebut: empat lag mingguan (`lag_L`, `lag_L+7`, `lag_L+14`, `lag_L+21`), rata-rata dan simpangan baku bergulir yang dihitung dari deret yang sudah digeser sejauh L hari, serta rata-rata empat minggu terakhir untuk hari yang sama. Fitur kalender (hari dalam minggu, akhir pekan, tanggal, bulan, sekitar tanggal gajian, hari libur, dan hari promo) selalu diketahui di muka sehingga aman dipakai. Karena semua fitur bergantung pada data yang berjarak minimal L hari, baris untuk tanggal masa depan dapat dihitung lengkap tanpa pernah menyentuh nilai yang belum terjadi. Pengujian otomatis `test_features_do_not_use_values_closer_than_lag` membuktikan sifat ini: nilai pada L−1 hari terakhir sengaja diubah menjadi angka ekstrem, dan fitur untuk hari yang diprakirakan harus tetap sama persis.

## 3. Model kandidat

Berkas `app/models.py` mendefinisikan lima kandidat dengan antarmuka yang sama, yaitu metode `fit_predict(history, future_index, calendar)` yang menerima riwayat sampai titik potong dan mengembalikan prakiraan untuk tanggal-tanggal sesudahnya. Tiga di antaranya adalah baseline sederhana yang wajib ada sebagai pembanding. `Naive` mengulang nilai hari terakhir. `SeasonalNaive` memakai nilai pada hari yang sama di minggu terakhir yang sudah diketahui; untuk tanggal yang lebih dari seminggu ke depan, fungsi ini mundur sejumlah minggu yang cukup agar tidak pernah memakai nilai yang belum ada. `MovingAverage` memakai rata-rata 28 hari terakhir. Dua kandidat lainnya adalah model pohon: Random Forest (Breiman, 2001), yang merata-ratakan banyak pohon keputusan yang masing-masing dilatih pada sampel acak, dan XGBoost (Chen & Guestrin, 2016), yang membangun pohon secara bertahap dengan setiap pohon memperbaiki galat pohon sebelumnya. Kelas `TreeModel` membungkus keduanya. Ia memperpanjang indeks deret ke tanggal masa depan dengan nilai kosong, membentuk fitur dengan `build_features`, membuang baris latih yang fiturnya belum lengkap, lalu melatih model. Prakiraan negatif dipotong menjadi nol karena penjualan tidak mungkin negatif. Semua model memakai `random_state=42` dan satu thread sehingga hasilnya dapat diulang persis. XGBoost bersifat opsional: bila paketnya tidak terpasang, layanan tetap berjalan dengan empat kandidat lainnya.

## 4. Backtesting dan pemilihan model

Model tidak dinilai dari seberapa pas ia dengan data latih, karena model yang pas dengan masa lalu belum tentu baik memprakirakan masa depan (Hyndman & Athanasopoulos, 2021). Berkas `app/pipeline.py` memakai evaluasi *rolling origin* dengan jendela yang terus membesar (Tashman, 2000). Fungsi `fold_origins` memilih sampai lima titik potong, masing-masing berjarak satu horizon dan berakhir tepat di ujung data. Untuk setiap titik potong, setiap kandidat dilatih hanya dengan data sebelum titik itu lalu diuji pada tujuh hari sesudahnya. Data tidak pernah diacak. Fungsi `run` mengumpulkan galat semua fold dan menghitung empat ukuran dengan fungsi `metrics`: MAE (rata-rata selisih absolut per hari), RMSE (lebih menghukum selisih besar), bias (positif berarti cenderung menebak terlalu tinggi), dan WAPE, yaitu total selisih absolut dibagi total nilai aktual. WAPE dipakai sebagai ukuran utama karena tetap terdefinisi ketika ada hari bernilai nol, misalnya menu yang tidak terjual pada hari tertentu. MAPE sengaja tidak dipakai karena membagi dengan nilai aktual sehingga tidak terdefinisi atau meledak saat nilai aktual nol atau mendekati nol (Hyndman & Koehler, 2006).

Kandidat dengan WAPE terkecil yang dipilih, dengan MAE sebagai penentu bila seri. Ini berarti model machine learning **tidak otomatis dipakai**: bila Random Forest atau XGBoost tidak mengalahkan baseline pada backtest, sistem memakai baseline dan mencatat alasannya. Sistem juga menghitung *skill* terhadap seasonal naive, yaitu `1 − WAPE_terpilih / WAPE_seasonal_naive`. Angka ini ditampilkan sebagai "x% lebih akurat dibanding tebakan sama dengan minggu lalu", pembanding yang mudah dipahami pemilik usaha.

## 5. Status kecukupan data

Model tidak boleh berpura-pura tahu ketika datanya belum cukup. Bila riwayat kurang dari 28 hari, status menjadi `insufficient` dan tidak ada prakiraan maupun angka akurasi sama sekali. Antara 28 dan 83 hari, status `limited`: hanya ketiga baseline yang diuji. Mulai 84 hari, status `ok` dan model machine learning ikut diuji, karena fitur terpanjangnya membutuhkan 28 hari riwayat ditambah lag, dan backtest membutuhkan beberapa fold dengan data latih minimal 56 hari. Bila seluruh nilai pada periode uji bernilai nol, model juga tidak dinilai karena WAPE tidak dapat dihitung. Ambang ini disimpan sebagai konstanta `MIN_DAYS_ANY` dan `MIN_DAYS_ML` dan dilaporkan oleh endpoint `/health`.

## 6. Rentang ketidakpastian

Fungsi `empirical_interval` membentuk rentang 80% dari sebaran galat backtest model terpilih, bukan dari asumsi distribusi normal. Batas bawah dan atas adalah kuantil 10% dan 90% dari galat (aktual dikurangi prakiraan) yang ditambahkan ke setiap prakiraan. Agar klaim cakupan dapat diperiksa, kuantil juga dihitung ulang hanya dari fold-fold awal, lalu diukur berapa persen hari pada fold terakhir yang benar-benar jatuh di dalam rentang tersebut. Hasilnya ditampilkan apa adanya sebagai "cakupan uji akhir". Angka ini bisa lebih rendah dari 80% dan memang tidak disembunyikan. Rentang sama sekali tidak diberikan bila galat backtest kurang dari 30 atau fold kurang dari tiga, karena kuantil dari sampel sekecil itu tidak dapat dipercaya. Rentang ini adalah gambaran kasar ketidakpastian, bukan jaminan, karena galat dari hari-hari yang berurutan saling berkaitan dan jumlah fold terbatas.

## 7. API layanan

Berkas `app/main.py` menyediakan dua endpoint. `GET /health` bersifat publik tetapi hanya mengembalikan status, versi, ketersediaan XGBoost, dan ambang data. `POST /v1/forecast` mensyaratkan header `X-API-Key`, yang dibandingkan dengan `hmac.compare_digest` agar tidak rentan terhadap serangan pengukuran waktu. Isi permintaan divalidasi oleh Pydantic: horizon 1–28 hari, maksimal 60 deret per permintaan, maksimal 1.200 titik per deret, nilai tidak boleh negatif, dan kunci deret harus unik. Dokumentasi interaktif (`/docs`) dimatikan. Berkas `app/config.py` membaca kunci dari variabel lingkungan atau dari `ai-engine/.env`, dan `run.py` menolak menyalakan server bila kunci kosong atau kurang dari 24 karakter. Berkas `.env` tercantum di `.gitignore` sehingga tidak pernah masuk repositori.

## 8. Registri model di Laravel

Setiap pelatihan menyimpan satu baris per target ke tabel `ai_models`, lengkap dengan algoritma terpilih, rentang data, jumlah fold, WAPE, MAE, skill, rentang, catatan, dan versi mesin. Galat setiap kandidat disimpan di `ai_model_metrics` sehingga perbandingan dengan baseline selalu dapat dilihat, dan prakiraan per tanggal di `ai_forecasts`. Model lama tidak dihapus, hanya dinonaktifkan, sehingga riwayat pelatihan tetap tercatat. Kegagalan layanan dicatat di `ai_prediction_logs`; dalam kasus ini model aktif sebelumnya tetap dipakai. Pelatihan dapat dijalankan dari menu Prakiraan AI (permission `ai.manage`) atau perintah `php artisan ai:train`, dan tidak dijadwalkan otomatis. Hari libur dan periode promo dapat diisi di menu Libur & promo agar model mengenali hari yang penjualannya tidak biasa.

## 9. Batasan yang perlu diketahui

Prakiraan hanya sebaik data penjualan yang tercatat. Penutupan toko, perubahan harga besar, menu baru, atau kejadian luar biasa yang tidak dicatat sebagai hari libur atau promo akan menurunkan akurasi. Model belum memakai data cuaca atau acara di sekitar outlet. Menu baru membutuhkan minimal 28 hari penjualan sebelum dapat diprakirakan. Hasil prakiraan adalah alat bantu keputusan, bukan perintah pembelian otomatis, sehingga pemilik tetap perlu menimbang pengetahuan lapangannya sendiri.

## Referensi

Breiman, L. (2001). Random forests. *Machine Learning, 45*(1), 5–32. https://doi.org/10.1023/A:1010933404324

Chen, T., & Guestrin, C. (2016). XGBoost: A scalable tree boosting system. In *Proceedings of the 22nd ACM SIGKDD International Conference on Knowledge Discovery and Data Mining* (pp. 785–794). ACM. https://doi.org/10.1145/2939672.2939785

Hyndman, R. J., & Athanasopoulos, G. (2021). *Forecasting: Principles and practice* (3rd ed.). OTexts. https://otexts.com/fpp3/

Hyndman, R. J., & Koehler, A. B. (2006). Another look at measures of forecast accuracy. *International Journal of Forecasting, 22*(4), 679–688. https://doi.org/10.1016/j.ijforecast.2006.03.001

Kaufman, S., Rosset, S., Perlich, C., & Stitelman, O. (2012). Leakage in data mining: Formulation, detection, and avoidance. *ACM Transactions on Knowledge Discovery from Data, 6*(4), Article 15. https://doi.org/10.1145/2382577.2382579

Tashman, L. J. (2000). Out-of-sample tests of forecasting accuracy: An analysis and review. *International Journal of Forecasting, 16*(4), 437–450. https://doi.org/10.1016/S0169-2070(00)00065-0
