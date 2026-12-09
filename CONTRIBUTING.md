# Panduan Kontribusi

Terima kasih atas minat Anda berkontribusi pada SMART RESTAURANT POS. Dokumen ini menjelaskan alur kerja Git, konvensi commit, dan standar kode yang berlaku agar riwayat proyek tetap rapi dan setiap perubahan dapat ditelusuri.

## Alur Branch

Branch `main` hanya berisi kode rilis yang stabil dan dilindungi: tidak boleh di-push langsung, tidak boleh di-force push, dan hanya menerima merge dari `release/x.y.z` melalui pull request dengan CI hijau. Branch `develop` adalah tempat integrasi fitur. Pekerjaan baru dilakukan di `feature/nama-fitur` (bercabang dari `develop`), perbaikan bug di `fix/nama-perbaikan`, dan persiapan rilis di `release/x.y.z`. Setiap pull request ke `develop` atau `main` wajib lulus seluruh job CI sebelum di-merge.

Untuk menegakkan aturan ini di GitHub, pemilik repository perlu mengaktifkan *branch protection* pada `main` dan `develop` (Settings → Branches): wajibkan pull request, wajibkan status check `CI` lulus, dan larang force push.

## Konvensi Commit

Pesan commit mengikuti Conventional Commits dalam bahasa Inggris singkat, misalnya `feat: implement POS checkout`, `fix: correct payment calculation`, `test: add transaction tests`, `docs: update installation guide`, `refactor: extract stock service`, atau `chore: bump dependencies`. Satu commit sebaiknya memuat satu perubahan logis.

## Standar Kode

Kode PHP mengikuti gaya Laravel Pint (`vendor/bin/pint`). Logika bisnis ditempatkan di service class dan setiap operasi yang mengubah uang atau stok wajib dibungkus `DB::transaction()`. Nilai uang memakai integer Rupiah dan perhitungan desimal memakai `brick/math`; tipe `float` tidak boleh dipakai untuk uang atau kuantitas stok. Saldo stok hanya boleh diubah melalui `StockService` yang sekaligus mencatat movement. Setiap fitur baru wajib disertai test, dan dokumentasi terkait serta `CHANGELOG.md` diperbarui pada pull request yang sama.

## Larangan

Jangan pernah meng-commit file `.env`, kredensial, API key, dump atau backup database, data pelanggan, data transaksi nyata, log, dataset pribadi, atau model AI yang dilatih dari data usaha nyata. Gunakan data sintetis untuk test dan fixture.
