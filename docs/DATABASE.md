# Desain Database SMART RESTAURANT POS

Dokumen ini berisi ERD seluruh sistem, dibagi per domain agar terbaca, beserta konvensi tipe data dan pemetaan tabel ke phase implementasi. Tabel yang sudah diimplementasikan ditandai pada kolom status di bagian akhir; tabel phase berikutnya adalah rancangan yang dapat disempurnakan saat phase tersebut dikerjakan, dan setiap perubahan rancangan dicatat di CHANGELOG.

## Konvensi

Semua tabel memakai primary key `id` BIGINT UNSIGNED auto increment, kolom `created_at`/`updated_at`, charset `utf8mb4_unicode_ci`, dan engine InnoDB agar foreign key serta transaksi berlaku. Nilai uang pada dokumen disimpan sebagai `BIGINT` Rupiah utuh, kuantitas dan biaya per satuan dasar bahan sebagai `DECIMAL(18,4)`, dan persentase sebagai `DECIMAL(5,2)`. Tipe `FLOAT`/`DOUBLE` tidak dipakai. Soft delete (`deleted_at`) diterapkan pada data master yang dirujuk transaksi historis (pengguna, produk, bahan, supplier, pelanggan, meja) agar laporan lama tetap utuh; tabel transaksi (pesanan, pembayaran, movement, audit) tidak pernah dihapus, melainkan berubah status. Nama dan harga item pesanan disalin (snapshot) ke tabel transaksi sehingga perubahan master tidak mengubah riwayat.

## ERD 1 — Pengguna, Hak Akses, Sistem (Phase 1)

```mermaid
erDiagram
    roles ||--o{ users : "memiliki"
    roles ||--o{ role_permissions : ""
    permissions ||--o{ role_permissions : ""
    users ||--o{ audit_logs : "melakukan"
    users ||--o{ system_settings : "mengubah terakhir"
    roles {
        bigint id PK
        string name UK "slug: super_admin, owner, ..."
        string display_name
        string description
        bool is_system "peran bawaan tidak dapat dihapus"
    }
    permissions {
        bigint id PK
        string name UK "mis. orders.void"
        string display_name
        string group
    }
    role_permissions {
        bigint role_id PK,FK
        bigint permission_id PK,FK
    }
    users {
        bigint id PK
        bigint role_id FK
        string name
        string username UK
        string email UK "nullable"
        string password "bcrypt"
        bool is_active
        bool must_change_password
        timestamp last_login_at
        string last_login_ip
        timestamp deleted_at
    }
    system_settings {
        bigint id PK
        string key UK
        text value
        string type "string|integer|decimal|boolean"
        string group
        bigint updated_by FK
    }
    audit_logs {
        bigint id PK
        bigint user_id FK "nullable"
        string event "created|updated|deleted|login|void|..."
        string auditable_type
        bigint auditable_id
        json old_values
        json new_values
        string description
        string ip_address
        string user_agent
        timestamp created_at
    }
```

## ERD 2 — Menu dan Resep (Phase 2)

```mermaid
erDiagram
    categories ||--o{ products : ""
    products ||--o{ product_variants : ""
    products ||--o{ product_modifiers : "topping/modifier"
    products ||--o{ product_availability_schedules : ""
    products ||--o{ recipes : "resep dasar"
    product_variants ||--o{ recipes : "resep khusus varian"
    product_modifiers ||--o{ recipes : "resep topping"
    recipes ||--o{ recipe_items : ""
    ingredients ||--o{ recipe_items : ""
    ingredient_units ||--o{ recipe_items : "satuan input"
    categories { bigint id PK
        string name
        int sort_order
        bool is_active }
    products { bigint id PK
        bigint category_id FK
        string sku UK
        string barcode UK "nullable"
        string name
        text description
        string photo_path
        bigint price "Rupiah"
        decimal cost_price "hasil recipe costing"
        bool is_available
        timestamp deleted_at }
    product_variants { bigint id PK
        bigint product_id FK
        string name
        bigint price_adjustment
        bool is_default }
    product_modifiers { bigint id PK
        bigint product_id FK
        string type "topping|modifier"
        string name
        bigint price }
    product_availability_schedules { bigint id PK
        bigint product_id FK
        tinyint day_of_week
        time start_time
        time end_time }
    recipes { bigint id PK
        string recipeable_type
        bigint recipeable_id
        int version
        bool is_active
        date effective_from
        bigint created_by FK
        string notes }
    recipe_items { bigint id PK
        bigint recipe_id FK
        bigint ingredient_id FK
        decimal quantity
        bigint unit_id FK
        decimal waste_percentage }
```

Kolom `recipes.recipeable_type` memakai alias stabil `product`, `product_variant`, dan `product_modifier` (morph map), bukan nama kelas PHP. Resep bersifat polimorfik: produk memiliki resep dasar, varian dapat memiliki resep pengganti, dan topping/modifier memiliki resep tambahan. Setiap perubahan resep membuat **versi baru** (`version` + 1) dan menonaktifkan versi lama, sehingga pemakaian bahan pada penjualan lampau tetap merujuk resep yang berlaku saat itu.

## ERD 3 — Inventori dan Pembelian (Phase 2 & 5)

```mermaid
erDiagram
    ingredient_categories ||--o{ ingredients : ""
    ingredient_units ||--o{ ingredients : "satuan dasar"
    ingredients ||--o{ ingredient_unit_conversions : ""
    ingredients ||--o{ ingredient_movements : "ledger"
    users ||--o{ ingredient_movements : ""
    stock_opnames ||--o{ stock_opname_items : ""
    ingredients ||--o{ stock_opname_items : ""
    suppliers ||--o{ purchases : ""
    purchases ||--o{ purchase_items : ""
    purchases ||--o{ purchase_receipts : ""
    purchase_receipts ||--o{ purchase_receipt_items : ""
    purchases ||--o{ supplier_payments : ""
    purchases ||--o{ purchase_returns : ""
    purchase_returns ||--o{ purchase_return_items : ""
    ingredients ||--o{ purchase_items : ""
    ingredient_units { bigint id PK
        string code UK "g, kg, ml, l, pcs"
        string dimension "mass|volume|count"
        decimal factor_to_base }
    ingredients { bigint id PK
        bigint ingredient_category_id FK
        bigint base_unit_id FK
        string code UK
        string name
        decimal current_stock "satuan dasar"
        decimal average_cost "Rp per satuan dasar"
        decimal min_stock
        decimal max_stock
        int lead_time_days
        timestamp deleted_at }
    ingredient_unit_conversions { bigint id PK
        bigint ingredient_id FK
        bigint unit_id FK
        decimal factor_to_base }
    ingredient_movements { bigint id PK
        bigint ingredient_id FK
        string type
        decimal quantity "bertanda +/-"
        decimal unit_cost
        decimal total_cost
        decimal balance_after
        decimal average_cost_after
        string reference_type
        bigint reference_id
        bigint user_id FK
        string reason
        timestamp occurred_at }
    stock_opnames { bigint id PK
        string number UK
        string status "draft|finalized|cancelled"
        date count_date
        bigint finalized_by FK }
    stock_opname_items { bigint id PK
        bigint stock_opname_id FK
        bigint ingredient_id FK
        decimal system_qty
        decimal counted_qty
        decimal difference
        decimal unit_cost
        decimal value_difference }
    suppliers { bigint id PK
        string name
        string phone
        int lead_time_days
        timestamp deleted_at }
    purchases { bigint id PK
        string po_number UK
        bigint supplier_id FK
        string status "draft|ordered|partially_received|received|cancelled"
        string invoice_number
        date due_date
        bigint total_amount
        bigint returned_amount
        bigint paid_amount
        string payment_status "unpaid|partial|paid" }
    purchase_items { bigint id PK
        bigint purchase_id FK
        bigint ingredient_id FK
        bigint unit_id FK
        decimal quantity
        decimal factor_to_base
        bigint unit_price
        decimal received_quantity
        decimal returned_quantity }
    purchase_receipts { bigint id PK
        string receipt_number UK
        bigint purchase_id FK
        string status "draft|validated|cancelled"
        bigint validated_by FK }
    purchase_receipt_items { bigint id PK
        bigint purchase_receipt_id FK
        bigint purchase_item_id FK
        decimal quantity_base
        decimal unit_cost_base
        date expiry_date }
```

Pada modul pembelian (Phase 5), `purchase_items` menyimpan salinan `factor_to_base` saat PO dibuat sehingga perubahan konversi satuan di kemudian hari tidak mengubah arti PO lama. `unit_price` disimpan dalam Rupiah per satuan pembelian (mis. per kg) dan dibagi faktor menjadi `unit_cost_base` (Rupiah per gram) saat barang diterima. Utang supplier dihitung sebagai nilai barang yang sudah diterima dikurangi retur dan pembayaran, bukan dari total PO, sehingga PO yang baru diterima sebagian hanya menimbulkan utang atas barang yang benar-benar datang. Movement dari penerimaan, retur, dan opname merujuk dokumennya melalui `reference_type` (`purchase_receipt`, `purchase_return`, `stock_opname`).

Jenis movement (`type`) yang valid adalah `opening`, `purchase_receipt`, `sale`, `sale_reversal`, `adjustment_in`, `adjustment_out`, `waste`, `expired`, `opname`, dan `purchase_return`. Kolom `current_stock` dan `average_cost` pada `ingredients` adalah saldo turunan yang hanya diperbarui oleh `StockService` dalam transaksi yang sama dengan penulisan movement; nilai saldo harus selalu sama dengan penjumlahan `quantity` ledger, dan pengujian otomatis memverifikasi invarian ini.

## ERD 4 — Penjualan, Meja, Dapur, Shift (Phase 3 & 4)

```mermaid
erDiagram
    dining_tables ||--o{ orders : ""
    dining_tables ||--o{ table_sessions : "riwayat pemakaian"
    customers ||--o{ orders : ""
    cashier_shifts ||--o{ orders : ""
    users ||--o{ cashier_shifts : ""
    cashier_shifts ||--o{ shift_transactions : ""
    orders ||--o{ order_items : ""
    order_items ||--o{ order_item_modifiers : ""
    orders ||--o{ payments : ""
    payment_methods ||--o{ payments : ""
    orders ||--o{ refunds : ""
    orders ||--o| kitchen_orders : ""
    kitchen_orders ||--o{ kitchen_order_items : ""
    orders ||--o{ orders : "split bill (parent)"
    orders { bigint id PK
        string order_number UK
        bigint parent_order_id FK
        string order_type "dine_in|takeaway|delivery"
        string status
        bigint dining_table_id FK
        bigint customer_id FK
        bigint cashier_shift_id FK
        bigint user_id FK
        bigint subtotal
        bigint discount_amount
        bigint service_charge_amount
        bigint tax_amount
        bigint rounding_amount
        bigint grand_total
        bigint paid_total
        decimal tax_rate
        decimal service_charge_rate
        timestamp submitted_at
        timestamp paid_at
        timestamp voided_at
        bigint voided_by FK
        bigint void_authorized_by FK
        string void_reason }
    order_items { bigint id PK
        bigint order_id FK
        bigint product_id FK
        bigint product_variant_id FK
        string name_snapshot
        bigint unit_price
        int quantity
        bigint discount_amount
        bigint line_total
        decimal cost_amount "HPP saat submit"
        bigint recipe_id FK
        string notes }
    payments { bigint id PK
        bigint order_id FK
        bigint payment_method_id FK
        bigint amount
        bigint tendered_amount
        bigint change_amount
        string reference_no
        bigint received_by FK }
    cashier_shifts { bigint id PK
        bigint user_id FK
        timestamp opened_at
        bigint opening_cash
        timestamp closed_at
        bigint expected_cash
        bigint actual_cash
        bigint difference
        string status }
    kitchen_orders { bigint id PK
        bigint order_id FK
        string ticket_number
        string status "pending|cooking|ready|served"
        timestamp cooking_at
        timestamp ready_at
        timestamp served_at }
```

Tabel `authorizations` menyimpan setiap persetujuan atasan (diskon, void, refund) sebagai token sekali pakai berbentuk hash beserta pemberi persetujuan, kasir yang meminta, pesanan, dan waktu dipakai. Kolom `order_items.stock_snapshot` menyimpan kebutuhan bahan per unit dan biaya satuannya saat stok dikurangi, sehingga void, refund, dan split bill dapat mengembalikan stok dengan jumlah dan biaya yang persis sama walaupun resep berubah setelahnya. Tabel pendukung lainnya pada domain ini adalah `payment_methods` (tunai, transfer, QRIS; kolom `is_cash`), `refunds` dan `refund_items`, `shift_transactions` (cash in, cash out, pengeluaran kas), `table_sessions`, serta `document_sequences` (kunci + tanggal + nomor terakhir, dikunci `FOR UPDATE` saat menerbitkan nomor pesanan, PO, atau opname agar tidak ada nomor ganda).

## ERD 5 — Keuangan dan AI (Phase 6–8)

```mermaid
erDiagram
    expense_categories ||--o{ expenses : ""
    users ||--o{ expenses : ""
    ai_models ||--o{ ai_model_metrics : ""
    ai_models ||--o{ ai_forecasts : ""
    products ||--o{ ai_models : ""
    users ||--o{ ai_prediction_logs : ""
    users ||--o{ ai_insights : ""
    expenses { bigint id PK
        string expense_number UK
        bigint expense_category_id FK
        date expense_date
        bigint amount
        string payment_method "cash|transfer|other"
        string description
        bigint shift_transaction_id FK "jika dari kas laci, unik"
        string status "recorded|cancelled"
        string cancel_reason }
    ai_models { bigint id PK
        uuid run_id
        string target "revenue|product:{id}"
        bigint product_id FK
        string status "ok|limited|insufficient"
        string algorithm "naive|seasonal_naive_7|moving_average_28|random_forest|xgboost"
        string algorithm_kind "baseline|ml"
        date data_start
        date data_end
        int n_days
        int folds
        decimal wape
        decimal mae
        decimal skill_vs_seasonal_naive
        json interval "level, n_residuals, holdout_coverage"
        bool is_active }
    ai_model_metrics { bigint id PK
        bigint ai_model_id FK
        string candidate
        decimal mae
        decimal rmse
        decimal wape
        decimal bias }
    ai_forecasts { bigint id PK
        bigint ai_model_id FK
        date forecast_date
        decimal yhat
        decimal lower "null bila data uji kurang"
        decimal upper }
    ai_insights { bigint id PK
        date period_start
        date period_end
        string facts_hash
        json facts "angka agregat saja"
        text local_text
        string route "local|cloud|fallback"
        string provider
        string model
        text cloud_text
        json unverified_numbers
        int input_tokens
        int output_tokens }
    ai_prediction_logs { bigint id PK
        string action
        string status "success|failed"
        int duration_ms
        int series_count
        string error }
```

Tabel `holidays` dan `promotions` menyimpan kalender hari libur dan periode promosi sebagai fitur model. Registri `ai_models` menyimpan satu baris per pelatihan per target; model lama dinonaktifkan, bukan dihapus, dan galat setiap kandidat (baseline maupun ML) disimpan di `ai_model_metrics` agar perbandingannya selalu dapat diperiksa. Penjelasan metode ada di [AI.md](AI.md). Tabel `backup_histories` mencatat setiap backup beserta checksum SHA-256, jumlah tabel dan baris, waktu verifikasi, serta waktu dipulihkan; file backup sendiri disimpan di luar database dan di luar Git (lihat [BACKUP.md](BACKUP.md)).

## Status Implementasi

| Phase | Tabel | Status |
|---|---|---|
| 1 | roles, permissions, role_permissions, users, system_settings, audit_logs, sessions, cache, jobs | Diimplementasikan |
| 2 | categories, products, product_variants, product_modifiers, product_availability_schedules, ingredient_categories, ingredient_units, ingredients, ingredient_unit_conversions, ingredient_movements, recipes, recipe_items, suppliers | Diimplementasikan |
| 3 | dining_tables (dasar), customers (dasar), payment_methods, orders, order_items, order_item_modifiers, payments, refunds, refund_items, cashier_shifts, shift_transactions, document_sequences, authorizations | Diimplementasikan |
| 4 | kitchen_orders, kitchen_order_items, table_sessions (+ orders.merged_into_order_id) | Diimplementasikan |
| 5 | purchases, purchase_items, purchase_receipts, purchase_receipt_items, supplier_payments, purchase_returns, purchase_return_items, stock_opnames, stock_opname_items | Diimplementasikan |
| 6 | expense_categories, expenses | Diimplementasikan |
| 7 | holidays, promotions, ai_models, ai_model_metrics, ai_forecasts, ai_prediction_logs | Diimplementasikan |
| 8 | ai_insights | Diimplementasikan |
| 9 | backup_histories | Diimplementasikan |
