# Tasks & Execution Checklist

Daftar tugas terstruktur untuk eksekusi menyeluruh. Setiap item ditandai `[x]` setelah diimplementasikan dan diverifikasi.

## Fase 1: Dokumentasi & Perencanaan
- [x] Menyusun `prd.md`, `Architecture.md`, dan `Tasks.md` di root proyek.

## Fase 2: Advertiser Menggunakan Tagihan JD (Bukan Entry Dealer / Ketua Tim)
- [x] Memperbarui `app/Services/OrderFinancialCalculator.php` (`resolveBundleCogs`) agar seluruh Advertiser & JD non-leader menggunakan `junior_dealer_cogs` (`junior_dealer`), sedangkan hanya Ketua Tim / Upline / tanpa advertiser menggunakan `entry_dealer_cogs` (`entry_dealer`).
- [x] Memperbarui `TeamPerformanceService.php`, `AdDailyAnalysisQueryService.php`, `ProfileController.php`, `TeamController.php`, `MarkJdOrdersTransferredAction.php`, dan `resources/js/utils/performance.ts`.
- [x] Memperbarui label & copy di `Products/Index.vue`, `Orders/Create.vue`, `Orders/Show.vue`, `DailyAnalysisDetailModal.vue`, `Teams/Show.vue`, `DailyAnalysis.vue`, dan `Guide/TutorialFaq.vue`.
- [x] Membuat `RecalculateAdvertiserJdCogsAction`, Artisan command `orders:sync-advertiser-jd-cogs`, dan migration idempoten untuk menyinkronkan data order Advertiser yang sudah ada.
- [x] Memperbarui & menambah test pada `tests/Feature/FinancialSystemTest.php` dan `tests/Feature/AiOrderStressTest.php`.

## Fase 3: Scorecard CS Berbasis Box
- [x] Memperbarui `TeamPerformanceService::getMembersScorecard()` & `TeamPerformanceController::members()` untuk metrik box (`closing_box_breakdown`, `return_box_rate`, `box_closing_rate`, `avg_pv_per_box`, `by_advertiser_box`, `chartData.boxes`, `closing_box_O/F/R`).
- [x] Memperbarui `resources/js/Pages/Performance/MemberScorecard.vue` agar KPI utama, grafik CS, Rekap PV Penjual, CS Card, dan CS Table berorientasi utama pada Box.
- [x] Memverifikasi & memperluas test pada `CsActivityAndAnalyticsTest.php` dan `ReturnTrackerAndPvTest.php`.

## Fase 4: Upload AI pada Tracker Return (`/returns`)
- [x] Membuat `app/Services/NineRouterReturnParserService.php` (AI 9Router + fallback deterministik + parser `.xlsx`/`.csv`/`.txt` + auto-link order + cek duplikat).
- [x] Menambahkan endpoint `POST /returns/ai-parse` dan `POST /returns/batch-store` di `ReturnTrackerController.php` dan `routes/web.php` lengkap dengan validasi RBAC tim & rate limit.
- [x] Membuat komponen `resources/js/Components/Returns/ReturnAiImportModal.vue` dan mengintegrasikannya di `Returns/Index.vue`.
- [x] Menambahkan feature tests menyeluruh di `tests/Feature/ReturnTrackerAndPvTest.php`.

## Fase 5: Penyederhanaan Input Kontak & Alur WA Pemula
- [x] Merombak `resources/js/Components/Wa/CsWaGoogleContactsCard.vue` agar layar utama simpel (status akun + 2 CTA utama, pengaturan dipindah ke modal dengan mode pemula vs lanjutan).
- [x] Menyederhanakan `CsWaConnectionCard.vue`, `CsWaGuideCard.vue`, `CsWhatsappPanel.vue`, dan `CsWaLeadsHistorySection.vue` (sembunyikan opsi teknis `.txt`/AI/riwayat ke kontrol collapsible sekunder).

## Fase 6: Audit & Perbaikan Responsivitas Mobile Menyeluruh
- [x] Memperbaiki `AuthenticatedLayout.vue`, `TeamSwitcher.vue`, `TablePaginationBar.vue`, `OrderInputModeTabs.vue`, dan `resources/css/app.css` untuk ukuran sentuh `>= 44px`, anti-overflow 360px, dan padding aman bottom nav/keyboard.
- [x] Memperbaiki `MetaDateRangePicker.vue` untuk mode mobile sheet dengan 1 kalender bulan aktif dan target sentuh `>= 44px`.
- [x] Menambahkan tampilan Kartu Mobile (`md:hidden`) pada `OrdersDataTable.vue`, `Returns/Index.vue`, `CsWaLeadsHistorySection.vue`, dan memperbaiki grid KPI mikro pada `Dashboard/Index.vue` serta `MemberScorecard.vue`.

## Fase 7: Verifikasi Akhir & Pemutakhiran Status
- [x] Menjalankan `php artisan migrate --force` (jika relevan pada DB lokal) / verifikasi migration di RefreshDatabase tests.
- [x] Menjalankan `npm run build` (`vue-tsc && vite build`) dengan exit code `0`.
- [x] Menjalankan `php artisan test` secara penuh dan memastikan 100% test lulus.
- [x] Memperbarui `Tasks.md` dan checklist akhir sebelum pelaporan.

