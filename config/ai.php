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

    /*
    | Cloud AI (Phase 8) hanya untuk penjelasan naratif. Nonaktif sampai pemilik
    | mengizinkan di aplikasi DAN API key diisi. Kasir tidak pernah memakainya.
    */
    'cloud' => [
        'provider' => env('AI_CLOUD_PROVIDER', 'anthropic'),
        'api_key' => env('AI_CLOUD_API_KEY'),
        'model' => env('AI_CLOUD_MODEL', 'claude-haiku-5-5'),
        'base_url' => rtrim((string) env('AI_CLOUD_BASE_URL', 'https://api.anthropic.com'), '/'),
        'timeout' => (int) env('AI_CLOUD_TIMEOUT', 30),
        'max_tokens' => (int) env('AI_CLOUD_MAX_TOKENS', 1500),
        // Batas permintaan per hari agar biaya tidak membengkak.
        'daily_limit' => (int) env('AI_CLOUD_DAILY_LIMIT', 20),
    ],
];
