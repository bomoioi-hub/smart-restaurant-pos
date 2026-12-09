# Arsitektur SMART RESTAURANT POS

## Gambaran Umum

SMART RESTAURANT POS dibangun sebagai **modular monolith** Laravel dengan satu **AI service** Python yang berjalan sebagai proses terpisah. Monolith dipilih karena aplikasi melayani satu outlet, dijalankan di satu komputer berbasis XAMPP, dan membutuhkan konsistensi transaksi yang kuat antara penjualan, stok, dan kas; memecahnya menjadi microservice hanya akan memindahkan kompleksitas ke jaringan tanpa manfaat nyata pada skala ini. Batas antarmodul dijaga di level kode (namespace, service class, dan aturan ketergantungan), bukan di level proses.

```mermaid
flowchart LR
    subgraph Klien["Perangkat (browser)"]
        A[Admin / Owner<br/>desktop & laptop]
        P[Kasir POS<br/>tablet / touchscreen]
        K[Kitchen Display<br/>layar dapur]
    end
    subgraph Laravel["Laravel 13 (Apache XAMPP)"]
        W[Web routes + Blade]
        API[Endpoint JSON internal<br/>polling KDS & POS]
        S[Service layer<br/>Order, Stock, Shift, Report]
        AU[Audit logger]
    end
    DB[(MySQL / MariaDB)]
    subgraph AI["ai-engine (FastAPI)"]
        F[Forecasting lokal<br/>baseline + ML]
        C[Cloud AI adapter<br/>opsional]
    end
    A & P & K --> W
    P & K --> API
    W --> S
    API --> S
    S --> DB
    S --> AU --> DB
    S -- HTTP + API key<br/>timeout pendek --> F
    F --> C
    F -- baca data agregat --> DB
```

## Lapisan dalam Laravel

Controller hanya menangani HTTP: validasi melalui Form Request, otorisasi melalui middleware `permission:*`, lalu memanggil service. **Service layer** (`app/Services/...`) memegang aturan bisnis dan seluruh `DB::transaction()`; contoh utamanya adalah `OrderService` (submit, bayar, void, refund), `StockService` (satu-satunya pintu untuk mengubah saldo bahan), `ShiftService`, dan `ReportService`. Model Eloquent memuat relasi, cast, dan scope, tetapi tidak memuat logika transaksi. Aturan ini memastikan bahwa tidak ada jalur kode yang dapat mengubah stok tanpa mencatat movement, karena hanya `StockService` yang menulis kolom saldo.

Modul dipetakan ke namespace yang sama di Controller, Service, Model, dan view: `Auth`, `Admin` (pengguna, peran, pengaturan, audit), `Menu`, `Inventory`, `Purchasing`, `Pos`, `Kitchen`, `Finance`, `Reports`, dan `Ai`. Modul boleh memanggil service modul lain, tetapi tidak boleh menulis langsung ke tabel milik modul lain.

## Alur Kritis: Submit Pesanan

```mermaid
sequenceDiagram
    participant Kasir
    participant OrderService
    participant StockService
    participant DB
    Kasir->>OrderService: submit(order)
    OrderService->>DB: BEGIN TRANSACTION
    OrderService->>StockService: hitung kebutuhan bahan dari resep aktif
    StockService->>DB: SELECT ingredients ... FOR UPDATE
    alt stok tidak cukup
        StockService-->>OrderService: InsufficientStockException(daftar kekurangan)
        OrderService->>DB: ROLLBACK
        OrderService-->>Kasir: tampilkan bahan yang kurang
    else stok cukup
        StockService->>DB: INSERT ingredient_movements (sale) + UPDATE saldo
        OrderService->>DB: UPDATE orders status=submitted, buat kitchen_order
        OrderService->>DB: INSERT audit_logs
        OrderService->>DB: COMMIT
        OrderService-->>Kasir: sukses, tiket dapur terbit
    end
```

## Komunikasi Real-time

Kitchen Display dan layar kasir memperbarui status pesanan dengan **polling Fetch API** setiap 3–5 detik ke endpoint JSON ringan yang hanya mengembalikan perubahan sejak `updated_at` terakhir. Polling dipilih daripada WebSocket karena XAMPP tidak menyediakan server WebSocket bawaan, sedangkan untuk satu outlet dengan beberapa layar beban polling sangat kecil. Antarmuka klien dibuat agar dapat diganti ke Laravel Reverb di kemudian hari tanpa mengubah service.

## AI Service

Layanan `ai-engine` adalah aplikasi FastAPI yang berjalan di `127.0.0.1:8001` dan hanya menerima permintaan dengan header API key yang sama dengan nilai `AI_ENGINE_KEY` di `.env` Laravel. Laravel memanggilnya dengan timeout pendek; bila layanan mati, dashboard menampilkan status "AI tidak tersedia" dan seluruh fitur kasir tetap berjalan. Forecasting lokal (tiga baseline, Random Forest, dan XGBoost bila datanya cukup, dipilih lewat backtesting rolling origin) adalah mesin utama, dan layanan ini tidak menyimpan data ke disk. Cloud AI hanya menerima ringkasan agregat tanpa data pelanggan atau kredensial dan hanya dipakai untuk penjelasan naratif; hasilnya diberi label "interpretasi AI" agar terpisah dari hasil statistik. Cloud AI (Phase 8) dipanggil langsung oleh Laravel melalui driver (`App\\Services\\Ai\\Cloud`), tidak melalui ai-engine, sehingga layanan lokal tetap tidak membutuhkan internet. Rincian ada di [AI.md](AI.md).

## Keamanan

Autentikasi memakai session Laravel dengan regenerasi session saat login, pembatasan percobaan login per kombinasi username dan IP, password bcrypt, serta paksaan ganti password untuk akun awal. Seluruh form memakai CSRF token, output Blade di-escape secara bawaan, query memakai Eloquent/Query Builder dengan parameter binding, dan setiap input divalidasi di server. Perubahan sensitif (harga, stok, void, refund, pembayaran, konfigurasi, pengguna, hak akses) dicatat di `audit_logs` yang tidak memiliki rute ubah maupun hapus. Rahasia hanya berada di `.env` yang dikecualikan dari Git, dan CI menjalankan pemindaian secret serta audit dependensi.

## Struktur Direktori

```
smart-restaurant-pos/
├── app/
│   ├── Http/Controllers/{Auth,Admin,...}
│   ├── Http/Middleware/
│   ├── Http/Requests/
│   ├── Models/
│   ├── Services/
│   └── Support/
├── database/{migrations,seeders,factories}
├── resources/views/{layouts,auth,admin,pos,kitchen,...}
├── routes/web.php
├── public/vendor/        # Bootstrap, ikon, font, Chart.js (offline)
├── tests/{Feature,Unit}
├── ai-engine/            # FastAPI: app/ (features, models, pipeline, main), tests/
├── docs/
├── scripts/              # skrip Windows .bat
└── .github/workflows/
```
