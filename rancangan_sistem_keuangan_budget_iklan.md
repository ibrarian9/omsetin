# Rancangan Sistem Pencatatan Keuangan, Orderan, dan Budget Iklan (Multi-Tim)

Dokumen ini merancang arsitektur aplikasi web pencatatan barang/paket, keuangan, budget iklan harian, serta analisa performa dan untung-buntung berdasarkan studi langsung terhadap workbook **`Salinan dari Orderan Closing Aziz 2025.xlsx`** (21 sheet, periode **Maret 2025 – Agustus 2026**, total **4.437 transaksi**). Workbook tersebut merepresentasikan pola kerja **1 tim operasional (Tim Aziz)**, sehingga sistem ini dirancang secara **multi-tim** untuk mendukung banyak tim sekaligus (**2–10 orang per tim**) di mana **Team Leader** dan **Akuntansi** dapat menginput serta memantau **budget harian**, **paket/orderan**, dan **performa** baik di level individu, tim, maupun konsolidasi perusahaan.

Teknologi inti yang digunakan: **Laravel 13**, **Laravel Boost**, **Vue 3 (Inertia.js)**, **Tailwind CSS**, dan **MariaDB**.

## 1. Analisis Domain & Audit Spreadsheet Eksisting

### 1.1 Struktur Workbook Eksisting (Baseline 1 Tim)

Workbook eksisting terdiri dari 21 sheet yang mencatat operasional satu tim (Tim Aziz) dengan pembagian fungsi sebagai berikut:

| Kelompok Sheet | Nama Sheet | Fungsi Aktual | Catatan & Volume Data |
| :--- | :--- | :--- | :--- |
| Master Produk & Harga | `Produk` | Katalog 14 paket/SKU beserta `Omset` (harga jual), `Tagihan` (HPP/modal supplier), dan `Total Box` | Harga statis; tidak menyimpan riwayat perubahan harga/HPP |
| Pelacakan Bonus | `tumbler` | Daftar penerima bonus tumbler (`Daftar Tumbler Aziz`: nama, HP, resi, ID, metode `tf`/`cod`, alamat lengkap) | 40 entri penerima bonus yang terpisah dari tabel order |
| Template / Eksperimen | `exp` | Duplikat format bulanan dengan tanggal berurutan (Mei–Juli 2025) dan 1 baris uji coba | Tidak dipakai untuk produksi; mencerminkan cara tim membuat template baru |
| Transaksi & Analisa Bulanan | `MARET 2025` s/d `agustus 2026` (18 sheet) | Pencatatan orderan harian (kolom `A–AH`) berdampingan dengan `LAPORAN ANALISA CHAT & CLOSING` (kolom `AI–AT`) | 4.437 transaksi (puncak 419 order di November 2025 dan 393 order di Desember 2025) |

### 1.2 Pemetaan Master Produk Eksisting (`Produk`)

Dari sheet `Produk`, produk inti yang dijual terdiri dari 5 merek/SKU dasar (**DVN**, **Sglow**, **Erojan**, **Novia**, **Coffiy**) yang dikemas ke dalam 14 paket utama:

| Nama Paket (`Produk`) | Omset (Rp) | Tagihan / HPP (Rp) | Margin Kotor Awal (Rp) | Total Box |
| :--- | ---: | ---: | ---: | ---: |
| 1 Box DVN | 999.000 | 481.000 | 518.000 | 1,0 |
| 2 Box DVN | 1.998.000 | 962.000 | 1.036.000 | 2,0 |
| 3 Box DVN | 2.997.000 | 1.560.000 | 1.437.000 | 3,0 |
| 1 Box DVN + 1 Box Erojan | 1.768.000 | 854.800 | 913.200 | 2,0 |
| 1 Erojan | 769.000 | 403.800 | 365.200 | 1,0 |
| 1 Box DVN + 1 Box Sglow | 1.989.000 | 1.022.000 | 967.000 | 2,0 |
| 2 Box DVN + 1 Box Sglow | 2.838.000 | 1.533.000 | 1.305.000 | 3,0 |
| 1 Box DVN + 1 Box Novia | 1.989.000 | 1.022.000 | 967.000 | 2,0 |
| 2 Box Sglow | 1.805.000 | 1.022.000 | 783.000 | 2,0 |
| 1 Box Sglow | 990.000 | 481.000 | 509.000 | 1,0 |
| 3 Box Sglow | 2.614.500 | 1.503.000 | 1.111.500 | 3,0 |
| 1 Box Coffiy | 659.000 | 384.000 | 275.000 | 1,0 |
| 1 Box Novia | 990.000 | 496.000 | 494.000 | 1,0 |
| 5S Coffiy | 359.000 | 202.500 | 156.500 | 0,5 |

### 1.3 Profil Data Operasional & Skala Multi-Tim

Hasil agregasi 4.437 order pada workbook contoh menunjukkan pola operasional berikut:

* **Status Pengiriman**: `Terkirim` (3.946), `Return` (83), `Bermasalah` (33), `Dalam Proses` (25), dan `Proses CAir` (3).
* **Ekspedisi**: `JNE` (4.041), `J&T` (314), `lion` / Lion Parcel (49), `SPX` (12), `Someday` (11), `Ninjavan` (2), dan `Sicepat` (2).
* **Metode Pembayaran**: `COD` (2.913), `TRANSFER` (1.520), `Tiktok` (2), serta skema `CC` yang sudah disiapkan pada rumus biaya.
* **Kategori Closing CS**: `R` / Repeat (1.579), `O` / On The Spot (1.518), `F` / Follow Up (1.266), `R DB` / Repeat Database (47), dan `F DB` / Follow Up Database (23).
* **Checklist CRM & Fulfillment**: 7 penanda boolean per transaksi (`Resi Sudah dikirim`, `Paket sampai di cust`, `Paket sudah sampai di apk`, `Fu minggu 1`, `Fu minggu 2`, `Fu minggu 3`, `Fu minggu 4`).
* **Biaya Promo / Tagihan Lain**: Nilai dominan Rp 5.000 (310 order — biaya packing/admin awal 2025), Rp 113.000 (167 order), Rp 130.000 (74 order), Rp 99.000 (63 order), Rp 30.000 (40 order), Rp 140.000 (22 order), dan Rp 135.000 (15 order) yang berkorelasi dengan promo bonus seperti tumbler/scarf untuk pembelian 2+ box.
* **Kebutuhan Skala Organisasi Multi-Tim**:
  * Pada satu tim operasional saja sudah terdapat 7–8 CS aktif (Nabilla/Billa, Vio, Vira, Yolan, Ega, Aziz, Mela). Saat perusahaan memiliki beberapa tim (masing-masing **2–10 orang** berisi Leader, CS, dan/atau Advertiser), pengelolaan dengan spreadsheet terpisah menyulitkan konsolidasi keuangan, kontrol budget iklan harian antar tim, serta evaluasi performa per tim dan per orang.
  * Diperlukan isolasi akses di mana **Team Leader** fokus mengontrol budget harian, paket, dan performa anggota timnya sendiri, sementara **Akuntansi** dan **Owner** dapat menginput dan memantau seluruh tim dalam satu sistem terpadu.

### 1.4 Masalah Kritis Spreadsheet yang Harus Diselesaikan Sistem

Audit rumus pada 18 sheet bulanan menemukan sejumlah kegagalan struktural yang membuat angka laba-rugi di spreadsheet sering tidak akurat:

1. **Pergeseran & Pemotongan Range `SUM` / `SUMIF`**: Pada `MARET 2025` hingga `JULI 2025`, rumus total `Tagihan` berhenti di `AD105` atau `AD122` padahal transaksi mencapai baris 200+. Selain itu, `SUMIF` pada tabel analisa harian tidak mengunci baris awal (`B5:B1011`, `B6:B1012`, dst.) sehingga transaksi awal bulan terlewat di baris tanggal berikutnya.
2. **Gagal Copy-Paste Template Bulanan**: Pada `Oktober 2025`, `November 2025`, `Maret2026`, `mei2026`, `juni2026`, `Juli2026`, dan `agustus 2026`, kolom tanggal pada `LAPORAN ANALISA CHAT & CLOSING` masih menggunakan tanggal bulan lama (`2025-09-01` atau `2026-01-01`), sementara tanggal order diketik sebagai teks (`"1 Nove 2025"`, `"01 Maret 2026"`). Akibatnya `SUMIF` menghasilkan `0` dan `Profit Bersih` tercatat minus puluhan juta.
3. **Pergeseran Kolom Antar Bulan**: Di `November 2025` kolom berkurang 1 sehingga rumus link resi menempelkan nama customer (`?code=SUKRIYATI`). Mulai `Maret2026`, urutan kolom `Nama CS`, `Nama Customer`, `Nomer Telfon`, dan `Nomor Resi` berubah lagi.
4. **Cacat Logika Keuangan pada Return & CC**:
   * Order berstatus `Return` tetap ikut terjumlah pada total `Omset` dan `Tagihan` bulanan, padahal paket batal terjual (seharusnya hanya mencatat kerugian ongkir PP `-2 × Ongkir`).
   * Rumus `Profit` tidak memiliki cabang untuk pembayaran `CC`, sehingga order kartu kredit tidak dihitung profitnya.
5. **Link Cek Resi Tidak Mendukung Multi-Ekspedisi**: Rumus hanya membedakan `JNE` vs `J&T`; pengiriman `lion`, `SPX`, `Ninjavan`, dan `Sicepat` otomatis diarahkan ke URL J&T.
6. **Inkonsistensi Input & Harga Override**: Nama CS tidak seragam (`Nabilla`/`Nabila`/`billa`/`Billa`/`bi;`), produk memiliki spasi tersembunyi (`"1 Box Sglow "`) dan variasi ad-hoc (`"1 SGLOW 1 BIO"`, `"2 Box DVN + Scarf"`), serta override harga promo manual di `November 2025` (Rp 949.000/box) merusak konsistensi `VLOOKUP`.
7. **Tidak Ada Kontrol Multi-Tim**: Spreadsheet tidak memisahkan hak akses antar tim, sehingga sulit membagi budget iklan harian per tim atau membandingkan performa antar Leader dan anggota tim secara real-time.

## 2. Arsitektur Sistem & Tech Stack

### 2.1 Spesifikasi Tech Stack

| Layer | Teknologi | Versi & Ketentuan Teknis | Peran dalam Sistem |
| :--- | :--- | :--- | :--- |
| Backend Framework | [Laravel 13](https://laravel-news.com/laravel-13-released) | Membutuhkan **PHP 8.3+** (mendukung PHP 8.3, 8.4, 8.5; PHP 8.2 tidak lagi didukung) ([Laravel 13 Deployment](https://laravel.com/framework/docs/deployment), [Release Notes](https://laravel.com/framework/docs/releases)) | Core REST/Inertia backend, Eloquent ORM, Multi-Team Scoping, Queue/Jobs, Scheduler, Policy & RBAC |
| Developer Tooling (AI-Assisted Dev) | [Laravel Boost (`laravel/boost`)](https://laravel.com/framework/docs/boost) | Paket dev resmi Laravel ([GitHub `laravel/boost`](https://github.com/laravel/boost)) — **bukan** fitur runtime produksi | Mempercepat pengembangan & pemeliharaan lewat MCP Server (15+ tools), Documentation API (17.000+ entri), AI Guidelines, Agent Skills, dan Project Rules |
| Frontend & Bridge | Vue 3 + Inertia.js + TypeScript | Vue 3 Composition API (`<script setup>`), Vite, Pinia (untuk state filter tim & periode) | SPA modern tanpa kompleksitas API terpisah, Team Switcher, form input paket/budget cepat, dan grafik performa |
| Styling & UI | Tailwind CSS v4 | Utility-first CSS + komponen headless (Reka UI / Headless UI) + Chart.js / ApexCharts | Desain responsif untuk CS, Team Leader, Akuntansi, dan Owner |
| Database | MariaDB | **MariaDB 10.10+ / 11.x** (Laravel 13 mensyaratkan minimal MariaDB 10.6+/10.10+) ([Laravel 13 Requirements](https://softcrony.com/blog/laravel-13-new-features-2026/)) | Penyimpanan relasional ACID dengan `DECIMAL(15,2)` dan composite index `(team_id, date)` untuk performa query multi-tim |
| Real-time & Auth | Laravel Reverb (DB Driver), Teams & Passkey | Fitur [Laravel 13](https://polash.link/blog/laravel-13-new-features/): Reverb Database Driver, [Teams support & Passkey Authentication](https://laracopilot.com/blog/laravel-13/) | Struktur multi-tim bawaan starter kit, notifikasi real-time batas budget/status resi, dan login aman |

### 2.2 Pemanfaatan Fitur Spesifik Laravel 13 & Pola Multi-Tim

* **Multi-Team Architecture (`teams` + `team_user` + `TeamScope`)**: Mengadaptasi pola **Teams** pada [Laravel 13](https://laracopilot.com/blog/laravel-13/) yang dilengkapi trait `BelongsToTeam` dan middleware `SetActiveTeamContext`.
  * Pengguna dengan role `owner` dan `accounting` dapat memilih konteks **"Semua Tim (Konsolidasi)"** atau berpindah ke tim spesifik via *Team Switcher* di header.
  * Pengguna dengan role `leader`, `advertiser`, dan `cs` otomatis terkunci pada `team_id` tempat mereka ditugaskan (validasi di level Policy dan Query Scope).
* **PHP Attributes (`#[Attribute]`)**: Konfigurasi Eloquent Model (`#[Table]`, `#[Fillable]`, `#[Casts]`, `#[ScopedBy]`), Queue Jobs (`#[Tries]`, `#[Timeout]`), dan Console Commands (`#[Signature]`) menggunakan atribut PHP native di [Laravel 13](https://polash.link/blog/laravel-13-new-features/).
* **Middleware `PreventRequestForgery`**: Mengikuti penamaan baru CSRF middleware di [Laravel 13](https://laracopilot.com/blog/laravel-13/) untuk seluruh request Inertia/form.
* **`Cache::touch()`**: Memperpanjang TTL cache ringkasan dashboard per tim dan konsolidasi bulanan yang sering diakses Leader, Akuntansi, dan Owner ([Laravel 13 Features](https://polash.link/blog/laravel-13-new-features/)).
* **Arsitektur Layer (Thin Controller + Action/Service)**:
  * `Controllers`: Validasi (`FormRequest`), otorisasi (`Gate`/`Policy`), dan respons Inertia.
  * `Actions` (`app/Actions/`): Satu kelas per operasi bisnis (mis. `CreateOrderAction`, `UpsertDailyAdBudgetAction`, `AssignTeamMemberAction`, `RebuildDailySnapshotAction`).
  * `Services` (`app/Services/`): Kalkulasi finansial dan performa (`OrderFinancialCalculator`, `ProfitLossService`, `TeamPerformanceService`, `CourierTrackingService`).

### 2.3 Peran Laravel Boost dalam Workflow Pengembangan

Penting dibedakan secara arsitektural bahwa [**Laravel Boost**](https://laravel.com/blog/laravel-ai-sdk-boost-or-mcp-which-tool-do-you-need) **adalah perangkat bantu developer (*dev-dependency*)**, bukan modul runtime di server produksi. Dalam proyek ini, Laravel Boost dipakai untuk:

1. **Laravel MCP Server**: Menghubungkan editor/AI coding agent langsung ke aplikasi lokal melalui 15+ tool bawaan seperti `database-schema`, `database-query`, `tinker`, `list-routes`, `last-error`, `read-log-entries`, `browser-logs`, dan `search-docs` ([Announcing Laravel Boost](https://laravel.com/blog/announcing-laravel-boost)).
2. **Documentation API Versi-Spesifik**: Pencarian semantik ke 17.000+ dokumentasi ekosistem Laravel 13, Inertia, dan Tailwind agar kode yang dihasilkan bebas dari sintaks usang ([Laravel Boost Docs](https://laravel.com/framework/docs/boost)).
3. **Custom AI Guidelines & Project Rules**: Menyimpan aturan domain keuangan dan isolasi multi-tim di `.ai/guidelines/` (wajib `DECIMAL(15,2)`, wajib `team_id` scope pada query operasional, rumus COD `3% + PPN 11%`, perlakuan `Return = -2 * ongkir`, dan *soft delete* + *audit log*) sehingga setiap migrasi, controller, dan test otomatis konsisten.

## 3. Perancangan Database (MariaDB)

### 3.1 Ringkasan Entitas & Relasi (ERD Konseptual Multi-Tim)

```text
teams (Tim Aziz, Tim B, Tim C — masing-masing 2–10 anggota)
  |--< team_user >-- users (Owner / Accounting / Leader / Advertiser / CS)
  |--< orders (team_id, cs_user_id, created_by_user_id)
  |--< ad_budgets (team_id, plafon bulanan)
  |--< ad_daily_metrics (team_id, budget harian, spend + PPN, total chat)
  |--< bonus_shipments (team_id)
  |--< operational_expenses (team_id NULLABLE: per tim atau overhead perusahaan)
  |--< daily_financial_snapshots (UNIQUE: team_id + snapshot_date)

customers
  |--< orders (customer_id)
  |--< bonus_shipments (customer_id)

products (Base SKU: DVN, Sglow, Erojan, Novia, Coffiy, Tumbler, Scarf)
  |--< product_bundle_items >-- product_bundles (14 paket + paket baru)
  |--< stock_movements (product_id, team_id NULLABLE)
  |--< product_price_histories (product_id / bundle_id)

couriers (JNE, J&T, Lion Parcel, SPX, Ninja, SiCepat, SameDay)
  |--< orders (courier_id)

payment_methods (COD, TRANSFER, CC, TIKTOK)
  |--< orders (payment_method_id)

orders
  |--< order_items (order_id, product_id, bundle_id)
  |--< order_checklists (order_id)
  |--< bonus_shipments (order_id)
```

### 3.2 Spesifikasi Skema Tabel MariaDB

Semua tabel menggunakan `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`. Seluruh nilai uang menggunakan `DECIMAL(15,2)` dan kuantitas box menggunakan `DECIMAL(8,2)` (karena terdapat produk `5S Coffiy` bernilai `0.5` box).

#### A. Organisasi Multi-Tim & Pengguna

**1. `users`**

| Kolom | Tipe MariaDB | Constraint / Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, Auto Increment |
| `name` | `VARCHAR(120)` | Nama lengkap anggota |
| `email` | `VARCHAR(150)` | UNIQUE |
| `password` | `VARCHAR(255)` | Hash password (mendukung Passkey/WebAuthn di Laravel 13) |
| `global_role` | `ENUM('owner','accounting','member')` | `owner` & `accounting` memiliki akses lintas semua tim; `member` mengikuti peran di `team_user` |
| `cs_code` | `VARCHAR(30) NULL` | Kode singkat/inisial untuk pelaporan cepat |
| `aliases_json` | `JSON NULL` | Peta alias nama di Excel lama untuk keperluan migrasi |
| `is_active` | `BOOLEAN` | Default `1` |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Audit & Soft Deletes |

**2. `teams` (Master Tim Operasional — 2 s/d 10 Orang per Tim)**

| Kolom | Tipe MariaDB | Constraint / Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `code` | `VARCHAR(30)` | UNIQUE (mis. `TIM-AZIZ`, `TIM-B`, `TIM-C`) |
| `name` | `VARCHAR(120)` | Nama tim |
| `leader_user_id` | `BIGINT UNSIGNED NULL` | FK ke `users.id` (penanggung jawab utama tim) |
| `min_members` | `TINYINT UNSIGNED` | Default `2` |
| `max_members` | `TINYINT UNSIGNED` | Default `10` (validasi saat menambah anggota baru) |
| `default_daily_ad_budget` | `DECIMAL(15,2) DEFAULT 0.00` | Acuan budget iklan harian default tim |
| `monthly_revenue_target` | `DECIMAL(15,2) DEFAULT 0.00` | Target omset bulanan tim |
| `monthly_box_target` | `DECIMAL(10,2) DEFAULT 0.00` | Target box bulanan tim |
| `is_active` | `BOOLEAN` | Default `1` |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Audit & Soft Deletes |

**3. `team_user` (Keanggotaan & Peran dalam Tim)**

| Kolom | Tipe MariaDB | Constraint / Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `team_id` | `BIGINT UNSIGNED` | FK ke `teams.id` |
| `user_id` | `BIGINT UNSIGNED` | FK ke `users.id` |
| `team_role` | `ENUM('leader','cs','advertiser')` | Peran anggota di tim tersebut (satu tim memiliki 1+ Leader dan 1–9 CS/Advertiser) |
| `daily_order_target` | `INT UNSIGNED DEFAULT 0` | Target closing/paket harian individu (untuk scorecard performa) |
| `daily_box_target` | `DECIMAL(8,2) DEFAULT 0.00` | Target box harian individu |
| `joined_at` | `DATE` | Tanggal mulai bergabung di tim |
| `left_at` | `DATE NULL` | Diisi saat rotasi tim agar histori transaksi di tim lama tetap akurat |
| `is_active` | `BOOLEAN` | Default `1` (UNIQUE active index pada `team_id, user_id`) |

#### B. Master Produk, Paket, Harga, & Stok

**4. `products` (Master Barang Satuan / Base SKU)**

| Kolom | Tipe MariaDB | Constraint / Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `sku` | `VARCHAR(50)` | UNIQUE (`DVN-BOX`, `SGLOW-BOX`, `EROJAN-BOX`, `NOVIA-BOX`, `COFFIY-BOX`, `COFFIY-5S`, `MERCH-TUMBLER`, `MERCH-SCARF`) |
| `name` | `VARCHAR(150)` | Nama produk bersih |
| `type` | `ENUM('main','merchandise','packaging')` | Membedakan barang jual utama vs bonus tumbler/scarf |
| `box_equivalent` | `DECIMAL(8,2)` | Nilai setara box (`1.00`, `0.50`, `0.00` untuk tumbler) |
| `base_selling_price` | `DECIMAL(15,2)` | Harga jual standar |
| `base_cogs_price` | `DECIMAL(15,2)` | HPP / Tagihan supplier standar |
| `current_stock` | `INT` | Saldo stok gudang pusat (diperbarui via `stock_movements`) |
| `min_stock_alert` | `INT` | Ambang batas peringatan stok menipis |
| `is_active` | `BOOLEAN` | Default `1` |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Audit & Soft Deletes |

**5. `product_bundles`, `product_bundle_items`, & `product_price_histories`**

| Tabel | Kolom Utama | Keterangan |
| :--- | :--- | :--- |
| `product_bundles` | `id`, `code`, `name`, `selling_price DECIMAL(15,2)`, `cogs_price DECIMAL(15,2)`, `total_box DECIMAL(8,2)`, `default_promo_cost DECIMAL(15,2)`, `eligible_bonus_product_id BIGINT NULL`, `is_active BOOLEAN` | Memetakan 14 paket di sheet `Produk` & aturan default bonus (mis. pembelian 2 box berhak tumbler) |
| `product_bundle_items` | `id`, `product_bundle_id FK`, `product_id FK`, `qty INT` | Komposisi SKU dasar (mis. `2 Box DVN + 1 Box Sglow` = 2× DVN + 1× Sglow) |
| `product_price_histories` | `id`, `priceable_type VARCHAR(100)`, `priceable_id BIGINT`, `selling_price DECIMAL(15,2)`, `cogs_price DECIMAL(15,2)`, `effective_from DATE`, `effective_to DATE NULL`, `changed_by FK` | Menjamin perubahan harga/HPP (seperti promo Rp 949.000 di Nov 2025) tidak mengubah laporan bulan sebelumnya |

**6. `stock_movements` (Kartu Stok Barang)**
* `id`, `product_id FK`, `team_id BIGINT UNSIGNED NULL` (melacak tim mana yang mengeluarkan/mengembalikan barang), `movement_type ENUM('restock','order_out','return_in','damage','adjustment')`, `quantity INT`, `unit_cost DECIMAL(15,2)`, `reference_type`, `reference_id`, `notes TEXT NULL`, `created_by FK`, `created_at`.

#### C. Master Pelanggan, Ekspedisi, & Pembayaran

**7. `customers`**
* `id`, `name`, `phone_normalized VARCHAR(25)` (INDEX, format `628xxx`), `secondary_phone VARCHAR(25) NULL`, `age TINYINT UNSIGNED NULL`, `address_detail TEXT NULL`, `subdistrict VARCHAR(100) NULL`, `city VARCHAR(100) NULL`, `province VARCHAR(100) NULL`, `postal_code VARCHAR(10) NULL`, `first_lead_source VARCHAR(100) NULL`, `owned_by_team_id BIGINT UNSIGNED NULL` (tim pertama yang mengakuisisi pelanggan), `total_orders_count INT DEFAULT 0`.

**8. `couriers`**
* `id`, `code VARCHAR(30) UNIQUE` (`jne`, `jnt`, `lion`, `spx`, `ninja`, `sicepat`, `sameday`), `name VARCHAR(100)`, `tracking_url_template VARCHAR(255)`, `default_return_shipping_multiplier DECIMAL(4,2) DEFAULT 2.00`, `is_active BOOLEAN`.

**9. `payment_methods`**
* `id`, `code VARCHAR(30) UNIQUE` (`COD`, `TRANSFER`, `CC`, `TIKTOK`), `name VARCHAR(100)`, `fee_percent DECIMAL(6,4)` (`0.0300`), `tax_on_fee_percent DECIMAL(6,4)` (`0.1100` untuk COD, `0.0000` untuk CC/Transfer), `requires_payout_reconciliation BOOLEAN`.

#### D. Transaksi Paket/Orderan, CRM & Bonus (Scoped per Tim)

**10. `orders` (Tabel Inti Pencatatan Paket & Keuangan Transaksi)**

| Kolom | Tipe MariaDB | Constraint / Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `team_id` | `BIGINT UNSIGNED` | FK ke `teams.id`, INDEX `(team_id, order_date)` — mengikat transaksi ke tim |
| `order_number` | `VARCHAR(40)` | UNIQUE (mis. `AZIZ-202608-0001`) |
| `order_date` | `DATE` | INDEX |
| `customer_id` | `BIGINT UNSIGNED` | FK ke `customers.id` |
| `cs_user_id` | `BIGINT UNSIGNED` | FK ke `users.id` — CS pemilik closing (untuk perhitungan performa individu) |
| `created_by_user_id` | `BIGINT UNSIGNED` | FK ke `users.id` — pencatat aktual (CS sendiri, Leader, atau Akuntansi) |
| `closing_type` | `ENUM('O','F','R','F_DB','R_DB')` | On The Spot, Follow Up, Repeat, FU Database, Repeat Database |
| `lead_source_code` | `VARCHAR(100) NULL` | Kolom `ID` di Excel (kode campaign/IKLAN/DM IG/DB/gid) |
| `courier_id` | `BIGINT UNSIGNED` | FK ke `couriers.id` |
| `tracking_number` | `VARCHAR(100) NULL` | INDEX — Nomor Resi |
| `shipping_status` | `ENUM('dalam_proses','terkirim','return','bermasalah','proses_cair')` | INDEX |
| `shipping_notes` | `VARCHAR(255) NULL` | Keterangan pengiriman / alasan return |
| `delivered_date` | `DATE NULL` | Tanggal paket sampai |
| `payment_method_id` | `BIGINT UNSIGNED` | FK ke `payment_methods.id` |
| `gross_revenue` | `DECIMAL(15,2)` | Kolom `Omset` (snapshot harga saat transaksi) |
| `cogs_total` | `DECIMAL(15,2)` | Kolom `Tagihan` (snapshot HPP) |
| `shipping_cost` | `DECIMAL(15,2)` | Kolom `Ongkir` |
| `payment_fee_amount` | `DECIMAL(15,2)` | Kolom `Biaya COD/CC` (hitung otomatis) |
| `promo_other_cost` | `DECIMAL(15,2)` | Kolom `Tagihan Lain (Promo)` (tumbler/scarf/packing) |
| `total_box` | `DECIMAL(8,2)` | Kolom `Total Box` |
| `gross_profit` | `DECIMAL(15,2)` | Kolom `Profit` per paket |
| `pending_payout_amount` | `DECIMAL(15,2)` | Dana tertahan COD selama `dalam_proses`/`proses_cair` |
| `reconciliation_status` | `ENUM('unreconciled','matched','discrepancy')` | Status pencocokan dana cair oleh Akuntansi |
| `reconciliation_diff` | `DECIMAL(15,2) DEFAULT 0.00` | Selisih pencairan aktual COD vs ekspektasi |
| `reconciliation_notes` | `TEXT NULL` | Catatan selisih pencairan |
| `verified_by_accounting_at` | `DATETIME NULL` | Timestamp verifikasi Akuntansi (mencegah edit sepihak setelah tutup buku) |
| `created_at` / `updated_at` / `deleted_at` | `TIMESTAMP` | Audit & Soft Deletes |

**11. `order_items`, `order_checklists`, & `bonus_shipments`**
* `order_items`: `id`, `order_id FK`, `product_id FK`, `product_bundle_id FK NULL`, `item_label`, `qty`, `box_qty`, `unit_selling_price`, `unit_cogs_price`, `subtotal_revenue`, `subtotal_cogs`.
* `order_checklists`: `id`, `order_id FK UNIQUE`, `resi_sent_at`, `delivered_to_cust_at`, `delivered_in_app_at`, `fu_week_1_at` s/d `fu_week_4_at`, `updated_by_user_id FK NULL`, `fu_notes`.
* `bonus_shipments`: `id`, `team_id FK`, `order_id FK NULL`, `customer_id FK`, `product_id FK`, `quantity`, `tracking_number`, `external_ref_id`, `shipping_address`, `status ENUM('pending','packed','shipped','delivered')`, `unit_cost`, `shipped_at`.

#### E. Budget Harian, Analisa Iklan, Operasional, & Snapshot Multi-Tim

**12. `ad_platforms` & `ad_budgets` (Plafon Bulanan per Tim)**
* `ad_platforms`: `id`, `code` (`meta_ads`, `tiktok_ads`, `google_ads`), `name`, `default_tax_percent DECIMAL(5,2) DEFAULT 11.00`, `is_active`.
* `ad_budgets`: `id`, `team_id FK`, `ad_platform_id FK NULL`, `period_year SMALLINT`, `period_month TINYINT`, `planned_monthly_budget DECIMAL(15,2)`, `default_daily_budget DECIMAL(15,2)`, `target_cpl DECIMAL(15,2) NULL`, `target_roas DECIMAL(6,2) NULL`, `alert_threshold_percent TINYINT DEFAULT 80`, `approved_by_user_id FK NULL`, `notes TEXT NULL`.

**13. `ad_daily_metrics` (Input Budget Harian, Realisasi Iklan + PPN, & Leads per Tim)**

| Kolom | Tipe MariaDB | Constraint / Keterangan |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `team_id` | `BIGINT UNSIGNED` | FK ke `teams.id` — Composite UNIQUE `(team_id, metric_date, ad_platform_id, advertiser_user_id, campaign_name)` |
| `metric_date` | `DATE` | INDEX |
| `ad_platform_id` | `BIGINT UNSIGNED` | FK ke `ad_platforms.id` |
| `advertiser_user_id` | `BIGINT UNSIGNED NULL` | FK ke `users.id` (opsional jika ingin melacak performa per advertiser di dalam tim) |
| `campaign_name` | `VARCHAR(150) DEFAULT 'ALL'` | Mendukung input agregat harian tim atau per campaign |
| `planned_daily_budget` | `DECIMAL(15,2) DEFAULT 0.00` | **Budget Harian** yang diinput/diatur oleh Leader atau Akuntansi |
| `spend_before_tax` | `DECIMAL(15,2) DEFAULT 0.00` | Realisasi iklan sebelum PPN |
| `tax_percent` | `DECIMAL(5,2) DEFAULT 11.00` | Tarif PPN iklan |
| `tax_amount` | `DECIMAL(15,2) DEFAULT 0.00` | Nilai PPN iklan |
| `total_spend_with_tax` | `DECIMAL(15,2) DEFAULT 0.00` | Realisasi `Iklan Harian + PPN` |
| `budget_variance` | `DECIMAL(15,2) DEFAULT 0.00` | Sisa/lebih budget harian (`planned_daily_budget - total_spend_with_tax`) |
| `total_chats` | `INT UNSIGNED DEFAULT 0` | Jumlah chat masuk (leads) tim hari itu |
| `cost_per_chat` | `DECIMAL(15,2) DEFAULT 0.00` | `total_spend_with_tax / total_chats` |
| `input_by_user_id` | `BIGINT UNSIGNED` | FK ke `users.id` (Leader, Akuntansi, atau Advertiser) |
| `verified_by_accounting_at` | `DATETIME NULL` | Timestamp verifikasi Akuntansi terhadap tagihan kartu/top-up iklan |
| `created_at` / `updated_at` | `TIMESTAMP` | Audit |

**14. `operational_expenses` (Biaya Operasional Per Tim & Overhead Perusahaan)**
* `id`, `team_id BIGINT UNSIGNED NULL` (`NULL` = biaya overhead kantor pusat; terisi = biaya langsung tim seperti gaji/komisi CS tim tersebut), `expense_date DATE`, `category ENUM('gaji_komisi_cs','packing_gudang','operasional_kantor','software_tools','pajak_admin','lainnya')`, `description`, `amount DECIMAL(15,2)`, `payment_source`, `receipt_path`, `created_by FK`.

**15. `daily_financial_snapshots` (Cache Materialized Multi-Tim)**
* Composite UNIQUE **`(team_id, snapshot_date)`** agar laporan harian/bulanan per tim maupun konsolidasi seluruh tim (`SUM` lintas `team_id`) terbuka instan:
* `team_id FK`, `snapshot_date DATE`, `total_orders INT`, `delivered_orders INT`, `return_orders INT`, `total_box DECIMAL(10,2)`, `gross_revenue DECIMAL(15,2)`, `cogs_total DECIMAL(15,2)`, `shipping_total DECIMAL(15,2)`, `cod_cc_fee_total DECIMAL(15,2)`, `promo_cost_total DECIMAL(15,2)`, `return_loss_total DECIMAL(15,2)`, `gross_profit DECIMAL(15,2)`, `planned_daily_budget_total DECIMAL(15,2)`, `ad_spend_total DECIMAL(15,2)`, `total_chats INT`, `operational_expense_total DECIMAL(15,2)`, `net_profit_after_ads DECIMAL(15,2)` (**Untung/Buntung Harian Tim**), `net_profit_final DECIMAL(15,2)`, `updated_at`.

## 4. Logika Bisnis & Rumus Perhitungan Keuangan

Seluruh rumus Excel dimigrasikan ke `App\Services\OrderFinancialCalculator`, `App\Services\ProfitLossService`, dan `App\Services\TeamPerformanceService` (dengan *unit test* Pest/PHPUnit).

### 4.1 Perhitungan Tingkat Transaksi (Per Paket / Order)

1. **Biaya Pembayaran (`payment_fee_amount`)**:
   * **COD**: `fee = 0.03 × Omset`, `ppn_fee = 0.11 × fee`, sehingga `payment_fee_amount = 0.0333 × Omset` (identik dengan `11%*(3%*AA)+(3%*AA)`).
   * **CC**: `payment_fee_amount = 0.03 × Omset`.
   * **TRANSFER**: `payment_fee_amount = 0`.
   * Persentase dibaca dinamis dari tabel `payment_methods`.
2. **Gross Profit per Paket (`gross_profit`)**:
   * Jika `shipping_status == 'return'`:
     * `gross_profit = -(shipping_cost × courier.default_return_shipping_multiplier)` (default `-2 × Ongkir`).
     * Pada agregasi laporan, order `return` **tidak** dimasukkan ke `gross_revenue` dan `cogs_total`, melainkan dicatat pada `return_loss_total`. Stok barang kembali via `stock_movements` (`return_in`) saat paket diterima gudang.
   * Jika `shipping_status` selain `return` (berlaku untuk `COD`, `TRANSFER`, `CC`, `TIKTOK`):
     * `gross_profit = gross_revenue - cogs_total - shipping_cost - payment_fee_amount - promo_other_cost`.
3. **Estimasi Dana Tertahan / Piutang COD (`pending_payout_amount`)**:
   * Jika `payment_method.requires_payout_reconciliation == true` DAN `shipping_status IN ('dalam_proses', 'proses_cair')`: `pending_payout_amount = gross_revenue - shipping_cost - payment_fee_amount`. Menjadi `0` setelah `reconciliation_status == 'matched'`.

### 4.2 Perhitungan Budget Harian, Untung-Buntung, & Performa Multi-Level

| Metrik | Rumus Sistem | Level Evaluasi |
| :--- | :--- | :--- |
| Serapan Budget Harian (%) | `(total_spend_with_tax / planned_daily_budget) × 100%` | Per Tim & Konsolidasi (peringatan jika `> 100%` / over-budget) |
| Biaya per Chat (CPL) | `ad_spend_total / total_chats` (0 jika `total_chats = 0`) | Per Advertiser, Per Tim, & Konsolidasi |
| Closing Rate (%) | `(total_orders / total_chats) × 100%` | Per Tim (dan per CS bila chat dibagi per CS) |
| Cost per Acquisition (CPA) | `ad_spend_total / total_orders` | Per Tim & Konsolidasi |
| ROAS | `gross_revenue / ad_spend_total` | Per Advertiser, Per Tim, & Konsolidasi |
| **Profit Setelah Iklan (Untung / Buntung)** | `gross_profit - ad_spend_total` | Per Tim (`> 0` **UNTUNG**, `< 0` **BUNTUNG**) & Konsolidasi |
| **Laba Bersih Bisnis (Net Profit Final)** | `gross_profit - ad_spend_total - operational_expense_total` | Per Tim & Konsolidasi (setelah overhead pusat) |
| Rasio Return (%) | `(return_orders / total_orders) × 100%` | Per CS, Per Tim, Per Ekspedisi, & Per Provinsi |
| Pencapaian Target Individu (%) | `(actual_orders / daily_order_target) × 100%` | Per Anggota (2–10 orang di dalam tim) |

## 5. Rancangan Modul, Hak Akses Multi-Tim, & Antarmuka (Vue 3 + Tailwind CSS)

### 5.1 Matriks Hak Akses (RBAC) Multi-Tim

| Fitur / Aksi | Owner | Akuntansi (`accounting`) | Team Leader (`leader`) | Advertiser (`advertiser`) | Admin CS (`cs`) |
| :--- | :---: | :---: | :---: | :---: | :---: |
| **Cakupan Data** | Semua Tim | Semua Tim | **Hanya Tim Sendiri** | **Hanya Tim Sendiri** | **Hanya Data Pribadi** |
| Input & Edit Budget Harian (`planned_daily_budget`) | Ya | Ya (Semua Tim) | Ya (Tim Sendiri) | Lihat Saja | Tidak |
| Input Realisasi Iklan + PPN & Total Chat | Ya | Ya (Semua Tim + Verifikasi) | Ya (Tim Sendiri) | Ya (Tim Sendiri) | Tidak |
| Input, Edit & Monitor Paket / Orderan | Ya | Ya (Semua Tim + Verifikasi) | Ya (Semua Anggota Timnya) | Lihat Ringkasan | Ya (Order Pribadi) |
| Update Resi, Status Kirim & Checklist FU 1–4 | Ya | Ya | Ya (Tim Sendiri) | Tidak | Ya (Order Pribadi) |
| Lihat Performa Tim & Anggota (2–10 Orang) | Semua Tim | Semua Tim | Tim Sendiri (Semua Anggota) | Metrik Iklan Tim | Performa Pribadi |
| Lihat HPP (`Tagihan`) & Profit Bersih (Untung/Buntung) | Semua Tim | Semua Tim | Tim Sendiri (opsional toggle Owner) | Tidak (hanya ROAS/CPL) | Tidak |
| Rekonsiliasi COD & Pengeluaran Operasional | Ya | Ya (Penuh) | Lihat Status COD Timnya | Tidak | Tidak |
| Kelola Master Produk, Harga & HPP | Ya | Ya | Lihat Saja | Lihat Saja | Lihat Harga Jual |
| Kelola Tim & Anggota (2–10 Orang/Tim) | Ya (Semua Tim) | Lihat Saja | Atur Target Anggota Timnya | Tidak | Tidak |

### 5.2 Daftar Modul & Tampilan Utama

1. **Team Switcher & Dashboard Eksekutif (Untung vs Buntung)**
   * **Header Team Switcher**: Owner dan Akuntansi dapat memilih **"Semua Tim (Konsolidasi)"** atau masuk ke tampilan satu tim tertentu (mis. *Tim Aziz*, *Tim B*). Team Leader otomatis melihat dashboard timnya.
   * **Kartu KPI Utama**: Total Omset, Gross Profit, **Budget Harian vs Realisasi Iklan (+PPN)**, Profit Bersih (Untung/Buntung), Total Paket/Box Terjual, ROAS, dan Rasio Return.
   * **Grafik Interaktif (Vue + Chart.js)**: Tren harian *Gross Profit vs Spend Iklan* (area hijau saat untung, merah saat buntung) serta grafik perbandingan performa antar tim (untuk Owner & Akuntansi).
2. **Modul Budget Harian & Analisa Iklan (`Ads & Daily Budget`)**
   * Tabel kalender harian (1 baris per tanggal per tim) yang dapat diinput langsung oleh **Leader** maupun **Akuntansi**:
     * Kolom input: **Budget Harian (Plafon)**, **Realisasi Iklan (+PPN)**, dan **Total Chat**.
     * Kolom otomatis: **Sisa/Over Budget**, **Biaya per Chat (CPL)**, **Jumlah Paket/Transaksi**, **Total Box**, **Omset**, **Tagihan/HPP**, **Ongkir**, **Biaya COD**, **Gross Profit**, dan **Profit Bersih (Untung/Buntung)**.
   * Indikator status verifikasi Akuntansi (*Verified Badge*) agar angka iklan yang sudah dicocokkan dengan mutasi bank/kartu iklan terkunci dari perubahan tidak sengaja.
3. **Modul Paket & Orderan (`Packages & Orders`)**
   * Form input paket cepat 1 layar: bisa digunakan CS untuk transaksi sendiri, maupun oleh **Leader** dan **Akuntansi** (dengan pilihan dropdown **Nama CS pemilik closing** dari daftar 2–10 anggota tim).
   * Autocomplete pelanggan via nomor HP (otomatis menandai `R` / Repeat), kalkulasi otomatis Omset, Ongkir, Biaya COD (`3,33%`), dan tombol **Cek Resi** dinamis untuk JNE, J&T, Lion Parcel, SPX, Ninja, dan SiCepat.
   * Filter lengkap per Tim, per Anggota CS, Status Paket (`Terkirim`, `Dalam Proses`, `Proses Cair`, `Return`, `Bermasalah`), dan tab **Antrean Follow-Up Minggu 1–4** serta **Antrean Bonus Tumbler**.
4. **Modul Performa Tim & Anggota (`Performance Scorecard`)**
   * **Komparasi Antar Tim** (Owner & Akuntansi): Tabel peringkat seluruh tim berdasarkan Omset, Total Paket/Box, Spend Iklan, ROAS, Rasio Return, dan Profit Bersih (Untung/Buntung).
   * **Performa Individu Anggota (2–10 Orang/Tim)** (Leader, Akuntansi, Owner): Scorecard per CS (Jumlah Paket, Total Box, Omset, Rasio `O` vs `F` vs `R`, Rasio Return, Kepatuhan FU Minggu 1–4, dan % Pencapaian Target Harian) serta per Advertiser (Total Spend, CPL, ROAS, dan Akurasi Budget Harian).
5. **Modul Inventaris, Harga & Kartu Stok (`Inventory`)**
   * CRUD produk satuan, 14+ paket bundling, riwayat harga/HPP, dan kartu stok pusat yang mencatat mutasi keluar/retur berdasarkan tim.
6. **Modul Akuntansi: Rekonsiliasi COD & Operasional (`Accounting`)**
   * Daftar paket COD yang dananya belum cair (`Dalam Proses` / `Proses Cair`) lintas semua tim dengan fitur verifikasi massal (*batch settlement*) dan pencatatan selisih pencairan.
   * Buku kas pengeluaran operasional (dipisah antara biaya langsung per tim dan biaya overhead perusahaan) serta fitur **Tutup Buku Bulanan** (*Period Lock*) agar data bulan lalu yang sudah diaudit Akuntansi tidak bisa diubah.

## 6. Struktur Direktori Laravel 13, Routing, & Setup Laravel Boost

### 6.1 Struktur Direktori Aplikasi

```text
app/
├── Actions/
│   ├── Ads/
│   │   ├── UpsertDailyAdBudgetAction.php
│   │   ├── VerifyDailyAdMetricAction.php
│   │   └── CheckBudgetThresholdAction.php
│   ├── Orders/
│   │   ├── CreateOrderAction.php
│   │   ├── UpdateOrderShippingStatusAction.php
│   │   ├── ReconcileCodPayoutAction.php
│   │   └── ImportLegacySpreadsheetAction.php
│   ├── Teams/
│   │   ├── CreateTeamAction.php
│   │   └── ManageTeamMemberAction.php       # Validasi kapasitas 2–10 orang/tim
│   └── Reports/
│       └── RebuildDailySnapshotAction.php
├── Concerns/
│   └── BelongsToTeam.php                    # Trait + Global Scope isolasi data tim
├── Enums/
│   ├── GlobalRole.php                       # owner, accounting, member
│   ├── TeamRole.php                         # leader, cs, advertiser
│   ├── ClosingType.php                      # O, F, R, F_DB, R_DB
│   ├── ShippingStatus.php                   # dalam_proses, terkirim, return, bermasalah, proses_cair
│   └── ReconciliationStatus.php             # unreconciled, matched, discrepancy
├── Http/
│   ├── Controllers/
│   │   ├── DashboardController.php
│   │   ├── TeamController.php
│   │   ├── TeamPerformanceController.php
│   │   ├── OrderController.php
│   │   ├── ProductController.php
│   │   ├── ProductBundleController.php
│   │   ├── AdBudgetController.php
│   │   ├── AdDailyMetricController.php
│   │   ├── BonusShipmentController.php
│   │   ├── OperationalExpenseController.php
│   │   └── ReportController.php
│   ├── Middleware/
│   │   └── SetActiveTeamContext.php         # Mengatur team_id aktif untuk Owner/Accounting/Leader
│   └── Requests/
├── Models/
│   ├── Team.php                             # PHP Attributes Laravel 13 (#[Fillable], #[Casts])
│   ├── TeamUser.php
│   ├── Order.php                            # Uses BelongsToTeam
│   ├── OrderItem.php
│   ├── Product.php
│   ├── ProductBundle.php
│   ├── StockMovement.php
│   ├── Customer.php
│   ├── Courier.php
│   ├── PaymentMethod.php
│   ├── AdBudget.php                         # Uses BelongsToTeam
│   ├── AdDailyMetric.php                    # Uses BelongsToTeam
│   ├── BonusShipment.php                    # Uses BelongsToTeam
│   ├── OperationalExpense.php
│   └── DailyFinancialSnapshot.php
├── Policies/
│   ├── TeamPolicy.php
│   ├── OrderPolicy.php
│   └── AdDailyMetricPolicy.php
├── Observers/
│   └── OrderObserver.php                    # Trigger Queue rebuild snapshot per (team_id, date)
└── Services/
    ├── OrderFinancialCalculator.php
    ├── ProfitLossService.php
    ├── TeamPerformanceService.php
    └── CourierTrackingService.php

resources/js/
├── Layouts/
│   └── AppLayout.vue                        # Memuat Team Switcher untuk Owner & Akuntansi
├── Pages/
│   ├── Dashboard/Index.vue
│   ├── Teams/{Index,Show,Members}.vue
│   ├── Performance/{TeamsComparison,MemberScorecard}.vue
│   ├── Orders/{Index,Create,Edit,FollowUpQueue}.vue
│   ├── Products/{Index,Bundles,StockMovements}.vue
│   ├── Ads/{Budgets,DailyAnalysis}.vue
│   ├── Finance/{CodReconciliation,Expenses,BonusShipments}.vue
│   └── Reports/{MonthlyPnl,ImportExcel}.vue
└── Components/
    ├── TeamSwitcher.vue
    ├── KpiCard.vue
    ├── ProfitLossChart.vue
    ├── BudgetPacingBar.vue
    └── StatusBadge.vue

.ai/
└── guidelines/
    └── finance-domain-rules.md              # Custom guidelines untuk Laravel Boost
```

### 6.2 Ringkasan Route Inertia Utama (`routes/web.php`)

| Method & URI | Controller & Action | Middleware / Akses |
| :--- | :--- | :--- |
| `POST /team-context/switch` | `TeamController@switchContext` | `auth`, khusus `owner` & `accounting` (pilih 1 tim atau `all`) |
| `GET /dashboard` | `DashboardController@index` | `auth`, `team.context` (ter-scope otomatis sesuai role) |
| `RESOURCE /teams` & `/teams/{team}/members` | `TeamController` | `auth`, kelola tim & anggota 2–10 orang (`owner` penuh, `leader` atur target timnya) |
| `GET /performance/teams` | `TeamPerformanceController@teams` | `auth`, `owner` & `accounting` (komparasi antar tim) |
| `GET /performance/members` | `TeamPerformanceController@members` | `auth`, `owner`, `accounting`, `leader` (scorecard 2–10 anggota tim) |
| `RESOURCE /orders` | `OrderController` | `auth`, `team.context` (`owner`, `accounting`, `leader`, `cs`) |
| `PATCH /orders/{order}/status` | `OrderController@updateStatus` | `auth`, update status paket & hitung ulang retur/stok |
| `PATCH /orders/{order}/checklist` | `OrderController@updateChecklist` | `auth`, update 7 tahap CRM/FU |
| `GET/POST /ads/daily-analysis` | `AdDailyMetricController` | `auth`, input **budget harian**, spend + PPN, & total chat (`owner`, `accounting`, `leader`, `advertiser`) |
| `PATCH /ads/daily-analysis/{metric}/verify` | `AdDailyMetricController@verify` | `auth`, khusus `accounting` & `owner` |
| `RESOURCE /ads/budgets` | `AdBudgetController` | `auth`, plafon bulanan tim (`owner`, `accounting`, `leader`) |
| `RESOURCE /products` & `/bundles` | `ProductController`, `ProductBundleController` | `auth`, kelola oleh `owner` & `accounting` |
| `GET/PATCH /finance/cod-reconciliation` | `CodReconciliationController` | `auth`, `owner` & `accounting` (baca-saja untuk `leader` pada timnya) |
| `RESOURCE /finance/expenses` | `OperationalExpenseController` | `auth`, `owner` & `accounting` |
| `RESOURCE /bonus-shipments` | `BonusShipmentController` | `auth`, `owner`, `accounting`, `leader`, `cs` |
| `GET /reports/monthly-pnl` | `ReportController@monthlyPnl` | `auth`, laporan P&L per tim & konsolidasi (`owner`, `accounting`, `leader`) |
| `POST /reports/import-excel` | `ReportController@importExcel` | `auth`, `owner` & `accounting` (memilih target `team_id` saat impor) |

### 6.3 Konfigurasi & Pemanfaatan Laravel Boost

1. **Instalasi Proyek**:
   ```bash
   composer create-project laravel/laravel:^13.0 keuangan-iklan-app
   cd keuangan-iklan-app
   composer require laravel/boost --dev
   php artisan boost:install
   ```
   Perintah `php artisan boost:install` secara otomatis mengonfigurasi MCP Server dan guideline versi Laravel 13, Inertia, Vue 3, serta Tailwind CSS sesuai paket yang terpasang di `composer.json` dan `package.json` ([Laravel Boost Docs](https://laravel.com/framework/docs/boost)).
2. **Custom Guideline Domain (`.ai/guidelines/finance-domain-rules.md`)**:
   * Setiap kolom nominal uang di migrasi MariaDB **wajib** `decimal(..., 15, 2)` — dilarang menggunakan `float` atau `double`.
   * **Isolasi Multi-Tim**: Semua tabel transaksi (`orders`, `ad_budgets`, `ad_daily_metrics`, `bonus_shipments`, `daily_financial_snapshots`) wajib memiliki `team_id` dan menerapkan `BelongsToTeam` serta Laravel Policy agar `leader`/`cs`/`advertiser` tidak pernah mengakses data tim lain.
   * **Kapasitas Tim**: Validasi bisnis pada `ManageTeamMemberAction` memastikan jumlah anggota aktif per tim berada dalam batas yang dikonfigurasi (default **2–10 orang**).
   * **Kalkulasi Terpusat**: Perhitungan `payment_fee_amount` dan `gross_profit` wajib melalui `OrderFinancialCalculator`; order `return` memiliki `gross_profit = -(shipping_cost * multiplier)` dan dikecualikan dari `gross_revenue` serta `cogs_total`.
   * **Snapshot Otomatis**: Setiap perubahan pada `orders`, `ad_daily_metrics`, dan `operational_expenses` wajib memicu `RebuildDailySnapshotJob($teamId, $date)` secara asinkron.

## 7. Strategi Migrasi Data Excel (Maret 2025 – Agustus 2026)

Proses migrasi historis 4.437 transaksi dijalankan melalui Artisan Command `php artisan app:import-legacy-workbook {path} --team=TIM-AZIZ` (memakai `maatwebsite/excel` / `openspout`) sehingga seluruh data eksisting otomatis masuk ke **Tim Aziz**, sementara tim-tim baru dapat langsung dibuat berdampingan:

1. **Inisialisasi Tim Awal & Anggota**: Command otomatis membuat tim `TIM-AZIZ` dan mendaftarkan seluruh CS eksisting (`Nabilla`, `Vio`, `Vira`, `Yolan`, `Ega`, `Aziz`, `Mela`) sebagai anggota aktif di tabel `team_user` lengkap dengan peta alias penulisan nama.
2. **Deteksi Header Dinamis per Sheet**: Parser membaca baris 2 dan baris 3 setiap sheet bulanan untuk memetakan nama kolom sehingga pergeseran kolom pada `November 2025` dan `Maret2026–agustus 2026` tertangani otomatis.
3. **Normalisasi Tanggal, Produk, & Nomor HP**: Mengonversi tanggal campuran teks/serial ke `YYYY-MM-DD`, membersihkan spasi berlebih pada nama paket (`trim()`), memecah paket ad-hoc ke `order_items`, dan menormalisasi nomor HP ke format `628xxx`.
4. **Impor Analisa Iklan & Chat Harian**: Mengimpor `Iklan Harian + PPN` dan `Total Chat` yang tanggalnya valid sesuai bulan sheet ke `ad_daily_metrics` dengan `team_id = TIM-AZIZ` (menghindari duplikasi data copy-paste September 2025 / Januari 2026).
5. **Rekalkulasi Snapshot & Laporan Selisih**: Menjalankan `RebuildDailySnapshotAction` untuk rentang Maret 2025 – Agustus 2026 dan menghasilkan laporan *diff* antara total Excel lama (yang terdampak bug `SUM`/`SUMIF`) vs angka bersih sistem untuk diverifikasi oleh Akuntansi.

## 8. Roadmap Implementasi

| Fase | Estimasi | Ruang Lingkup & Output |
| :--- | :--- | :--- |
| **Fase 1: Fondasi Multi-Tim & Master Data** | Minggu 1 | Inisialisasi Laravel 13 + Inertia Vue 3 + Tailwind CSS + MariaDB, setup Laravel Boost & custom guidelines, autentikasi + RBAC (`owner`, `accounting`, `leader`, `advertiser`, `cs`), modul `teams` & `team_user` (2–10 orang/tim), Team Switcher, serta CRUD Master Produk, Paket, Ekspedisi, dan Metode Pembayaran |
| **Fase 2: Core Paket/Orderan & Inventaris** | Minggu 2 | Input paket cepat (bisa diinput CS, Leader, maupun Akuntansi dengan pilihan CS closing), auto-deteksi repeat customer, `OrderFinancialCalculator`, kartu stok pusat (`stock_movements`), link cek resi multi-ekspedisi, dan antrean `BonusShipment` (tumbler) |
| **Fase 3: Budget Harian, Iklan & Performa** | Minggu 3 | Modul input & verifikasi **Budget Harian + Spend Iklan (+PPN) + Total Chat** per tim, `DailyFinancialSnapshot` per `(team_id, date)`, Dashboard Untung-Buntung (per tim & konsolidasi), serta **Performance Scorecard** (komparasi antar tim & performa 2–10 anggota per tim) |
| **Fase 4: Akuntansi, CRM & Migrasi Excel** | Minggu 4 | Modul Rekonsiliasi COD lintas tim, buku kas operasional (per tim & overhead pusat), fitur Tutup Buku Bulanan, antrean Follow-Up Minggu 1–4, ekspor Excel/PDF, jalankan migrasi historis ke `TIM-AZIZ`, serta UAT & deployment |
