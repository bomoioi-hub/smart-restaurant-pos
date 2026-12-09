<?php

return [
    /*
    | Akun Super Admin awal yang dibuat oleh seeder. Password TIDAK pernah
    | ditulis di kode sumber: isi ADMIN_INITIAL_PASSWORD di .env, atau biarkan
    | kosong agar seeder membuat password acak yang ditampilkan sekali di
    | terminal. Akun ini wajib mengganti password saat login pertama.
    */
    'initial_admin' => [
        'name' => env('ADMIN_INITIAL_NAME', 'Super Admin'),
        'username' => env('ADMIN_INITIAL_USERNAME', 'admin'),
        'email' => env('ADMIN_INITIAL_EMAIL'),
        'password' => env('ADMIN_INITIAL_PASSWORD'),
    ],

    /*
    | Backup database (Phase 9). File disimpan di luar folder public dan tidak
    | pernah dikirim ke GitHub. Salin backup secara berkala ke media lain
    | (flashdisk/hard disk eksternal) agar aman bila komputer rusak.
    */
    'backup' => [
        'path' => env('BACKUP_PATH', storage_path('app/backups')),
        // Jumlah backup terbaru yang dipertahankan saat --prune dipakai tanpa angka.
        'keep' => (int) env('BACKUP_KEEP', 30),
        // Tabel yang hanya disalin strukturnya (isinya sementara dan bisa dibuat ulang).
        'structure_only' => ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'],
        'chunk' => 500,
    ],
];
