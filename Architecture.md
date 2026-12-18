# Architecture Document: Omsetin Platform Updates

Dokumen ini menjelaskan arsitektur teknis untuk implementasi 5 inisiatif utama pada aplikasi Omsetin (Laravel 13 + Inertia.js + Vue 3 TypeScript + Tailwind CSS + MariaDB + Octane/RoadRunner).

---

## 1. Prinsip Arsitektur Inti
1. **Stateless & Octane-Safe:** Seluruh service dan action tidak menyimpan state request pada properti singleton yang bertahan lintas-request. Konfigurasi AI dan Google OAuth dibaca per eksekusi.
2. **Isolasi Multi-Tim & RBAC Ketat:** Setiap query maupun mutasi melewati `resolveScopedTeamId()` / `resolveAuthorizedTeamIdForWrite()` dan pengecekan `MenuAccessService` + `TeamScope`. User tim A dilarang keras membaca atau menulis data tim B (`HTTP 403`).
3. **SSRF & Payload Hardening:** Integrasi 9Router AI mewarisi trait `InteractsWithNineRouter` (`validateExternalBaseUrl` + `allow_redirects => false`), pembatasan ukuran file upload, serta XML bomb guard via `XlsxWorkbookReader`.
4. **Database & Transaksional:** Seluruh penyimpanan batch (`returns.batch-store`, `orders:sync-advertiser-jd-cogs`) dibungkus `DB::transaction()` dan diikuti `ActivityLogger` serta `RebuildDailySnapshotAction` bila menyentuh metrik order.

---

## 2. Desain Per Komponen & Perubahan Lapisan

### A. Billing Tier Engine (Advertiser Tagihan JD vs Ketua Tim Entry Dealer)
- **Backend Core (`app/Services/OrderFinancialCalculator.php`):**
  - Method `resolveBundleCogs(ProductBundle $bundle, ?Team $team = null, ?int $advertiserUserId = null): array`:
    - Resolusi peran `$isLeader` & `$isJuniorDealer` melalui `team.leader_user_id` dan `team_user`.
    - Aturan baru:
      - Jika `!$advertiserUserId` atau `$isLeader === true` -> `tier = 'entry_dealer'`, `cogs = entry_dealer_cogs`.
      - Jika `$advertiserUserId` ada dan `$isLeader === false` (mencakup Advertiser biasa maupun Junior Dealer) -> `tier = 'junior_dealer'`, `cogs = junior_dealer_cogs`.
    - Label tetap membedakan keterangan peran (`Ketua Tim / Upline (Entry Dealer)` vs `Advertiser (Tagihan JD)` vs `Junior Dealer • Modal Sendiri`).
- **Query & Performance Services (`AdDailyAnalysisQueryService`, `TeamPerformanceService`):**
  - Menyetel `cogs_tier => $isLeader ? 'entry_dealer' : 'junior_dealer'` dan menangani konsolidasi lintas tim tanpa mengasumsikan semua non-JD adalah `entry_dealer`.
- **Pencairan Dana JD (`OrderJdPayoutSyncAction`, `MarkJdOrdersTransferredAction`):**
  - Tetap mengacu pada `is_junior_dealer === true` (non-leader) sebagai syarat pencairan profit order `terkirim`.
- **Sinkronisasi Order Eksisting (`app/Actions/Orders/RecalculateAdvertiserJdCogsAction.php` + Command `orders:sync-advertiser-jd-cogs` + Migration):**
  - Memindai order dengan `advertiser_user_id` non-leader yang masih `cogs_tier = 'entry_dealer'`, memperbarui `cogs_tier`, `cogs_total`, `order_items.unit_cogs_price`, `order_items.subtotal_cogs`, `gross_profit` (khusus status non-return; status `return` tetap `-2 * shipping_cost`), lalu memperbarui `DailyFinancialSnapshot` dan pengajuan JD terbuka.
- **Frontend (`resources/js/utils/performance.ts` & Pages):**
  - `resolveAdvertiserCogsInfo()`, `modalRoleLabel()`, `cogsTierLabel()`, `cogsTierBadgeClass()` disinkronkan 1:1 dengan `OrderFinancialCalculator` agar estimasi real-time di form order identik dengan backend.

### B. Scorecard CS Berbasis Box
- **Data Aggregation (`app/Services/TeamPerformanceService.php::getMembersScorecard`):**
  - Menghitung tambahan metrik per CS:
    - `all_box`: total seluruh box termasuk return.
    - `all_box`: total seluruh box termasuk return (`delivered_box + in_process_box + return_box`).
    - `return_box_rate`: rasio `return_box / all_box * 100`.
    - `avg_pv_per_box`: `total_pv / total_box`.
    - `box_closing_rate`: `total_box / incoming_chats * 100`.
    - `closing_box_breakdown`: akumulasi `total_box` per `closing_type` (`O`, `F`, `R`, `F_DB`, `R_DB`).
    - `by_advertiser_box`: akumulasi `total_box` aktif per sumber Advertiser.
  - Tetap menyertakan `total_orders`, `cs_closing_rate`, dan `closing_breakdown` untuk kompatibilitas backward pada laporan/test.
- **Controller (`TeamPerformanceController::members`):**
  - Menambahkan `closingBoxBreakdown`, `avgReturnBoxRate`, `avgBoxClosingRate` ke `summary`, serta `boxes`, `closing_box_O`, `closing_box_F`, `closing_box_R` ke `chartData`.
- **View (`resources/js/Pages/Performance/MemberScorecard.vue`):**
  - Mengubah KPI cards, 2 chart CS, Leaderboard PV Penjual, CS Cards, dan CS Table ke orientasi utama **Box** (`formatBox()`), dengan jumlah order tampil sebagai keterangan pendamping.

### C. Upload AI pada Tracker Return (`/returns`)
- **Parser Service (`app/Services/NineRouterReturnParserService.php`):**
  - Menerapkan `InteractsWithNineRouter`.
  - **Jalur 1 (Spreadsheet `.xlsx` via `XlsxWorkbookReader`):** Membaca sheet data retur (melewati sheet rekap seperti `REKAP`), memetakan kolom header secara dinamis (`Order ID`, `Tracking Number` / `Resi`, `Tgl Order`, `Tgl Return` / `Info Akuntan`, `Nama Customer`, `Produk`, `Box`, `Sachet`, `PIC`, `Divisi`, `Tipe`, `Ongkos Kirim`, `Ongkos Balik`, `Alasan Return`, `Status Return`), serta menormalisasi nilai angka/tanggal Excel.
  - **Jalur 2 (Teks / `.csv` / `.txt`):** Mengirim prompt terstruktur ke 9Router AI (`/v1/chat/completions`) atau menjalankan parser deterministik lokal (mendukung TSV/CSV, format key-value WA, maupun baris bebas satu baris per paket).
  - **Enrichment & Deduplikasi:**
    - Mencocokkan `tracking_number` / `order_ref` terhadap tabel `orders` pada `team_id` aktif untuk melengkapi data yang kosong (`order_id`, `order_date`, `shipping_cost`, `customer_name`, `pic`).
    - Mengecek tabel `return_shipments` pada `team_id` aktif untuk menandai duplikat (`already_exists = true`).
- **Controller & Routes (`ReturnTrackerController`, `routes/web.php`):**
  - `POST /returns/ai-parse` (`returns.ai-parse`, middleware `menu:return_tracker` + `throttle:ai-parse`).
  - `POST /returns/batch-store` (`returns.batch-store`, middleware `menu:return_tracker`).
- **Frontend Modal (`resources/js/Components/Returns/ReturnAiImportModal.vue`):**
  - Mendukung paste teks dan upload file (`.xlsx`, `.csv`, `.txt`), toggle model AI, tombol Ekstrak Otomatis vs Analisa AI, preview editabel dengan tampilan kartu di mobile + tabel di desktop, dan simpan batch terproteksi loading/error state.

### D. Penyederhanaan UI Kontak & WA Business
- **`resources/js/Components/Wa/CsWaGoogleContactsCard.vue`:**
  - Merestrukturisasi menjadi 3 lapisan progresif:
    1. **Kartu Utama Ringkas:** Status akun Google (`Hubungkan Google` vs info email terhubung) + 2 CTA utama (`Cek Kontak Baru` dan `Simpan ke Google Contacts`) + tautan ringan ke `Pengaturan`, `Opsi .txt / .vcf`, dan `Riwayat`.
    2. **Modal Pengaturan Format & Auto-Save:** Pemilih gaya format berbasis contoh hasil + jadwal Auto-Save di bagian atas; lipatan **Mode Lanjutan** untuk token custom dan daftar abaikan.
    3. **Panel Preview & Riwayat Responsif:** Kartu ringkas di mobile + tabel di desktop.
- **`CsWaConnectionCard.vue`, `CsWhatsappPanel.vue`, `CsWaLeadsHistorySection.vue`:**
  - Mengurangi kepadatan tombol tingkat atas, mengelompokkan aksi sekunder (`.txt`/paste, tarik riwayat, unduh mentah, pengaturan AI) ke lipatan **"Opsi & Sumber Lain"**, serta merapikan kontrol filter di mobile.

### E. Desain Sistem Mobile-First & Aksesibilitas
- **Layout & Navigasi (`AuthenticatedLayout.vue`, `TeamSwitcher.vue`):** Ukuran sentuh >= 44px pada hamburger mobile, penyusutan lebar switcher tim pada viewport 360px, bottom navigation dengan ruang aman (`scroll-padding-bottom: 5.5rem`).
- **Date Range Picker (`MetaDateRangePicker.vue`):** Rendering modal bottom-sheet di `< md` dengan navigasi 1 bulan aktif dan sel tanggal `h-11`, serta dual-month popover di `md:`.
- **Mobile Cards untuk Tabel Operasional:** `OrdersDataTable.vue`, `Returns/Index.vue`, `CsWaLeadsHistorySection.vue`, dan `CsWaGoogleContactsCard.vue` menggunakan layout kartu terstruktur pada `< md` dan tabel penuh pada `md:`.
- **Typographic & Grid Reflow:** Menghindari grid 2-3 kolom mikro untuk nilai mata uang di layar kecil (`Dashboard/Index.vue`, `MemberScorecard.vue`, `OrderInputModeTabs.vue`).

