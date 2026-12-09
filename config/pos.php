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
];
