# Tasks & Execution Checklist (`tasks.md`)

Daftar tugas terstruktur untuk eksekusi spesifikasi pada [prd.md](file:///home/moriarty/Documents/report-ads-cs/prd.md) dan [spec.md](file:///home/moriarty/Documents/report-ads-cs/spec.md).

---

## Fase 1 (P0): Menu Produk & Wilayah Berbasis Box

- [x] **Backend `AnalyticsService` berbasis Box (`app/Services/AnalyticsService.php`):**
  - [x] Tambahkan akumulasi Box di `getProductsAndRegionsReport()`: `all_box`, `new_box`, `followup_box`, `repeat_box`, `repeat_box_rate`, `return_box_rate`, `province_box_coverage_rate`, serta `top_product_box`, `top_repeat_product_box`, `top_return_product_box`, `top_province_box`.
  - [x] Perbarui `aggregateProducts()` untuk menghitung `all_box`, `box_share`, `closing_box_O/F/R`, `active_closing_box_O/F/R`, `repeat_box_rate`, `return_box_rate`, dan urutkan default berdasarkan `box_qty` DESC (tie-break `all_box` DESC, `gross_revenue` DESC).
  - [x] Perbarui `aggregateRegions()` untuk menghitung `all_box`, `box_share`, `closing_box_O/F/R`, `active_closing_box_O/F/R`, `repeat_box_rate`, `return_box_rate`, `top_product_box`, memperbaiki perhitungan `top_product` agar menjumlahkan `box_qty` seluruh item order, dan urutkan default berdasarkan `box_qty` DESC.
  - [x] Perbarui `buildChartsPayload()` untuk mengirim dataset grafik berbasis Box (`productNewAndFuBox`, `productRepeatBox`, `productReturnBox`, `provinceBox`, `provinceRepeatBox`, `provinceReturnBox`) dengan tetap mempertahankan key lama untuk kompatibilitas.
  - [x] Perbarui `emptyReport()` agar menyertakan seluruh key Box baru dengan nilai default `0` / `[]`.
- [x] **Frontend `ProductsRegions.vue` berbasis Box & disederhanakan (`resources/js/Pages/Analytics/ProductsRegions.vue`):**
  - [x] Ubah 4 Kartu KPI agar menampilkan **Box** sebagai metrik utama (`Produk Terlaris`, `Repeat Tertinggi (Box)`, `Wilayah Terbanyak`, `Omset & Retur Box`).
  - [x] Sederhanakan layout ke **2 Tab (`Analisa Produk` | `Persebaran Wilayah`)** dengan **1 grafik kontekstual collapsible (`Lihat Grafik`)** berlabel sumbu Y `box` dan tooltip `Box`.
  - [x] Ubah default sort menjadi `box_qty` pada Produk & Wilayah, perbarui opsi sort ke basis Box, dan hapus em dash di filter tipe closing.
  - [x] Tambahkan filter drawer mobile (`md:hidden`) dan tampilan kartu mobile otomatis (`md:hidden`) + tabel desktop bersih 6 kolom (`hidden md:block`); hapus `ViewModeToggle` manual.
- [x] **Tests Produk & Wilayah (`tests/Feature/CsActivityAndAnalyticsTest.php`):**
  - [x] Tambahkan test ranking berbasis Box (1 order x 3 Box mengalahkan 2 order x 1 Box untuk produk & provinsi), verifikasi `box_share`, `repeat_box_rate`, `return_box_rate`, `top_product_box` multi-item, dan payload grafik Box.

---

## Fase 2 (P0): Perbaikan Bug Copy, Hardcoded Team & Akses Sub-Menu

- [x] **Hapus teks hardcoded `Tim Aziz`:**
  - [x] `resources/js/Pages/Ads/DailyAnalysis.vue` (baris 267 & 549): gunakan nama tim aktif atau `Semua Tim`.
  - [x] `resources/js/Pages/Performance/MemberScorecard.vue` (baris 152): ganti `CS Pool Tim Aziz` menjadi `CS Pool Tim`.
- [x] **Perbaiki label stale Tagihan JD pada Katalog Produk (`resources/js/Pages/Products/Index.vue`):**
  - [x] Ubah `Tarif JD • Modal Sendiri` -> `Tarif Advertiser & JD`.
  - [x] Ubah `Tarif Ketua & Adv Tim` -> `Khusus Ketua Tim / Upline`.
  - [x] Ubah label margin `JD:` / `Tim:` -> `Adv/JD:` / `Ketua:`.
- [x] **Tambahkan tab navigasi antara `Rekon COD` dan `Pengiriman Bonus`:**
  - [x] `resources/js/Pages/Finance/CodReconciliation.vue` dan `resources/js/Pages/Finance/BonusShipments.vue`.
- [x] **Perbarui deskripsi katalog menu di `app/Services/MenuAccessService.php`** agar mencerminkan perhitungan berbasis Box pada `Produk & Wilayah` dan `Scorecard CS`.

---

## Fase 3 (P1): Komponen & Standar Kebersihan UI Bersama

- [x] Buat komponen `resources/js/Components/ActionMenuDropdown.vue` (tombol `Opsi Lain` yang aksesibel, tap target `44px` di mobile, mendukung `Escape` & outside-click).
- [x] Rapikan `resources/js/Layouts/AuthenticatedLayout.vue`:
  - [x] Pastikan tombol tutup sidebar mobile & tombol profil/logout memenuhi `44 x 44 px` dan mendukung tombol `Escape` untuk menutup mobile drawer / menu akun.
  - [x] Rapikan label/badge sidebar Pure CS agar lebih tenang dan konsisten.
- [x] Bersihkan seluruh karakter em dash (`—`) dan ikon dekoratif `Sparkles` di seluruh halaman & komponen Vue target (`Dashboard`, `Orders/*`, `Ads/*`, `Returns/*`, `Analytics/*`, `Guide/TutorialFaq.vue`, `Profile/Partials/DeleteUserForm.vue`, `Orders/OrderEditModal.vue`).

---

## Fase 4 (P1): Penyederhanaan Menu Utama & Order (6 Menu)

- [x] **Dashboard (`resources/js/Pages/Dashboard/Index.vue`):**
  - [x] Hapus `animate-ping` pada badge banner profit.
  - [x] Ringkas 11 blok angka atas menjadi 1 Banner Profit + 4 Kartu KPI terpadu (integrasikan `BoxStatusPills` di kartu Box dan biaya operasional secara ringkas).
  - [x] Tambahkan tampilan kartu mobile (`md:hidden`) untuk `Daftar Transaksi Terbaru`.
- [x] **Daftar Order (`resources/js/Pages/Orders/Index.vue`, `app/Http/Controllers/OrderController.php`):**
  - [x] Sisakan 1 CTA utama (`Input Order`) di header; hapus tombol duplikat `Upload Excel`.
  - [x] Hapus dropdown status ganda (pertahankan 1-Click Status Pills lengkap termasuk `Bermasalah` & `Proses Cair`).
  - [x] Ringkas 5 kartu KPI menjadi 4 kartu dengan **Total Box** sebagai angka utama di KPI #1.
  - [x] Ubah seri grafik tren harian dari `Paket` ke `Box` dan tambahkan tampilan kartu mobile untuk tab `Rekap Harian`.
- [x] **Input Order (`Orders/AiImport.vue`, `ExcelImport.vue`, `BatchCreate.vue`, `Create.vue`):**
  - [x] Pada `AiImport.vue`, pindahkan pengaturan teknis 9Router ke tombol sekunder/modal khusus pengelola agar CS langsung melihat area tempel chat.
  - [x] Pada `BatchCreate.vue`, lipat bar Default Otomatis secara default (`showDefaultBar = false`).
  - [x] Pastikan seluruh tombol & input di ke-4 mode memenuhi standar tap target mobile.
- [x] **Tracker Return (`resources/js/Pages/Returns/Index.vue`):**
  - [x] Sederhanakan 4 tombol header menjadi 1 Primary CTA (`Catat Return`) + 1 Secondary (`Upload / AI`) + `ActionMenuDropdown` (`Tarik Order Return`, `Ekspor CSV`).
- [x] **Report Chat CS & WA Business (`resources/js/Pages/Cs/Activity.vue`, `CsWhatsappPanel.vue`):**
  - [x] Hapus tab switcher duplikat dengan sidebar antara `Report Chat CS` dan `WA Business`.
  - [x] Pada `/wa-business`, sembunyikan filter tanggal & CS global milik `Report Chat CS` di header.
  - [x] Pada `Report Chat CS`, tampilkan **Box Closing** secara jelas di KPI & daftar, serta ganti tabel mobile ke kartu otomatis (`md:hidden`) tanpa `ViewModeToggle` manual.

---

## Fase 5 (P1): Penyederhanaan Menu Iklan, Keuangan & Performa (4 Menu)

- [x] **Spend Iklan (`resources/js/Pages/Ads/DailyAnalysis.vue`):**
  - [x] Sederhanakan 3 tombol header menjadi 1 Primary CTA (`Catat Spend`) + `ActionMenuDropdown` (`Paste AI`, `Input Batch`).
  - [x] Bungkus filter 3 kolom dalam mobile collapsible drawer.
  - [x] Kurangi tumpukan badge baris advertiser maksimal 2 badge jelas dan buat grafik collapsible (`Lihat Grafik`).
  - [x] Tambahkan tampilan kartu mobile (`md:hidden`) untuk `Rekap Advertiser` (termasuk expand CS) dan `Log Harian Spend Iklan`.
- [x] **Rekon COD & Pengiriman Bonus (`Finance/CodReconciliation.vue`, `Finance/BonusShipments.vue`):**
  - [x] Hapus baris pil status duplikat di `CodReconciliation.vue` (gunakan 4 kartu KPI interaktif dengan indikator `Dipilih` yang jelas).
  - [x] Tambahkan tampilan kartu mobile (`md:hidden`) untuk tabel `Daftar Tagihan COD` dan tabel `Daftar Antrian Bonus`.
- [x] **Komparasi Tim (`Performance/TeamsComparison.vue`, `app/Http/Controllers/TeamPerformanceController.php`):**
  - [x] Ringkas 5 kartu KPI menjadi 4 kartu dengan **Total Box** sebagai angka utama.
  - [x] Pisahkan `Peringkat Advertiser` dan `Ringkasan Tim` ke dalam **2 Tab**, buat grafik collapsible (`Lihat Grafik`), dan ubah grafik volume ke **Box**.
  - [x] Kurangi badge mini per baris advertiser maks. 2 badge & ganti bar gradien kartu tim #1 ke solid.
- [x] **Scorecard CS (`Performance/MemberScorecard.vue`):**
  - [x] Ringkas 5 kartu KPI menjadi 4 kartu dengan breakdown `O/F/R` Box terintegrasi ringkas.
  - [x] Pisahkan `Peringkat CS` dan `Rekap PV Penjual` ke dalam **2 Tab** serta buat 2 grafik CS collapsible (`Lihat Grafik`).
  - [x] Tambahkan tampilan kartu mobile (`md:hidden`) untuk tabel `Rekap PV Penjual`.

---

## Fase 6 (P2): Penyederhanaan Menu Master, Bantuan, Akun & Admin (6 Menu)

- [x] **Kelola Tim (`Teams/Index.vue`, `Teams/Show.vue`, `TeamController.php`):**
  - [x] Ganti bar gradien kartu tim ke warna solid status & tampilkan `total_box` di `Teams/Index.vue`.
  - [x] Persingkat badge peran dan tambahkan kartu mobile (`md:hidden`) pada `Teams/Show.vue`.
- [x] **Katalog Produk (`Products/Index.vue`):**
  - [x] Pisahkan `Paket Bundling` dan `Base SKU Gudang` ke dalam **2 Tab** dan tambahkan kartu mobile (`md:hidden`) termasuk edit PV.
- [x] **Log Aktivitas (`ActivityLogs/Index.vue`):**
  - [x] Terapkan filter bar mobile collapsible + pencarian debounced, pindahkan kode `action` teknis ke modal Detail, dan tambahkan kartu mobile (`md:hidden`).
- [x] **Tutorial & FAQ (`Guide/TutorialFaq.vue`):**
  - [x] Sinkronkan konten panduan & FAQ dengan perhitungan Box dan navigasi tab terbaru.
- [x] **Profil & Keamanan (`Profile/Edit.vue`, `DeleteUserForm.vue`):**
  - [x] Sederhanakan banner atas & kelompokkan 5 form ke dalam **2 Tab (`Profil & Tim` | `Keamanan & Sesi`)**.
- [x] **Hak Akses Menu (`Admin/MenuAccess.vue`):**
  - [x] Persingkat label tab (`Per Peran` | `Per User`) dan tambahkan kartu mobile (`md:hidden`) pada daftar user.

---

## Fase 7: Verifikasi Akhir & Delivery Gate

- [x] Jalankan grep audit kebersihan UI (pastikan 0 em dash `—`, 0 `Tim Aziz` hardcoded, 0 `animate-ping`, 0 `Sparkles` dekoratif, 0 label `Tarif Ketua & Adv Tim`).
- [x] Jalankan `npm run build` (`vue-tsc && vite build`) dan pastikan exit code `0`.
- [x] Jalankan seluruh test suite `php artisan test` dan pastikan 100% lulus tanpa gagal/skip.
- [x] Periksa ulang keterbacaan dan kelayakan layout di breakpoint mobile (`360px`), tablet (`768px`), dan desktop (`1280px`) serta aksesibilitas keyboard (`Tab`, `Escape`).
- [x] Perbarui status seluruh checklist pada `tasks.md` sebelum pelaporan akhir.

