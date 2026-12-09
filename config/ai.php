<?php

/*
| Layanan AI lokal (folder ai-engine). Bersifat opsional: bila mati, POS tetap
| berjalan dan halaman AI menampilkan status tidak terhubung.
*/
return [
    'enabled' => env('AI_ENGINE_ENABLED', true),
    'url' => rtrim((string) env('AI_ENGINE_URL', 'http://127.0.0.1:8001'), '/'),
    // Kunci yang sama dengan AI_ENGINE_API_KEY di ai-engine/.env. Jangan di-commit.
    'key' => env('AI_ENGINE_KEY'),
    'timeout' => (int) env('AI_ENGINE_TIMEOUT', 60),
    'horizon' => 7,
    // Jumlah menu terlaris yang diprakirakan (berdasarkan 90 hari terakhir).
    'top_products' => 15,
    // Riwayat maksimal yang dikirim ke layanan AI.
    'history_days' => 730,
];
