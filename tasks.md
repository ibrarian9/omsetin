# Implementation Tasks — Owner Admin (Couriers & Users) + Google Contacts Save-Rule Persistence

**Referensi:** [prd.md](file:///home/moriarty/Documents/report-ads-cs/prd.md) & [spec.md](file:///home/moriarty/Documents/report-ads-cs/spec.md)  
**Status:** Selesai Dieksekusi & Terverifikasi  

---

## Fase 1 — Database & Persistensi Aturan Save Nomor Google Contacts (Bug Fix Kritis)
- [x] Buat migrasi `database/migrations/2026_12_21_000001_create_cs_contact_save_preferences_table.php` beserta backfill otomatis dari `cs_google_contact_accounts`, lalu jalankan `php artisan migrate`.
- [x] Buat model `app/Models/CsContactSavePreference.php` dengan `saveForCs()` yang sinkron dua arah ke `cs_google_contact_accounts`.
- [x] Perbarui `app/Services/CsWaWorkspaceQueryService.php` (`getGoogleContactPreferencesForCsIds`) dan `app/Http/Controllers/CsReportController.php` agar prop `waGoogleContacts.preferences` dikirim ke halaman `/wa-business` dan `/cs-activity`.
- [x] Perbarui `app/Http/Controllers/CsGoogleContactsController.php`:
  - `updateSettings()`: simpan ke `cs_contact_save_preferences` walau akun Google belum terhubung, mirror ke `cs_google_contact_accounts` bila terhubung, kembalikan `preference` & `account`.
  - `sync()` & `downloadVcf()`: auto-persist aturan yang diubah ke DB sebelum eksekusi dan kembalikan `preference` & `account` terbaru.
  - `preview()`: gunakan `CsContactSavePreference` sebagai fallback saat akun Google belum terhubung.
  - `handleOAuthCallback()`: otomatis mewarisi aturan dari `cs_contact_save_preferences` saat connect/reconnect.
  - `disconnect()`: pastikan preferensi terakhir tersimpan di `cs_contact_save_preferences` sebelum menghapus token OAuth.
- [x] Perbarui `resources/js/Components/Wa/CsWaGoogleContactsCard.vue`:
  - Tambahkan `localPreferences` & `activePreference` sebagai sumber aturan.
  - Perbaiki tombol **Simpan Pengaturan** agar `await saveSettings()` terlebih dahulu dan hanya menutup modal bila sukses, serta tampilkan tombol simpan walau akun Google belum terhubung.
  - Jaga watcher agar tidak menimpa input saat modal Pengaturan sedang terbuka.
  - Sinkronkan `localPreferences` & `localAccounts` setelah `saveSettings()` dan `runSyncToGoogle()`.

## Fase 2 — Menu Owner: Master Jasa Pengiriman (`/admin/couriers`)
- [x] Buat `app/Http/Controllers/Admin/CourierController.php` (`index`, `store`, `update`, `toggle`, `destroy`) dengan guard khusus Owner (`403`), validasi unik `code`, proteksi hapus ekspedisi yang sudah terpakai order, proteksi ekspedisi aktif terakhir, dan pencatatan `ActivityLogger`.
- [x] Daftarkan route `admin.couriers.*` di `routes/web.php`.
- [x] Pastikan seluruh query dropdown ekspedisi (`OrderController`, `OrdersIndexQueryService`, `AiOrderImportController`, `NineRouterOrderParserService`) mengambil `Courier::where('is_active', true)->orderBy('name')` dan `ImportAccountantReportXlsxAction::matchCourier()` mendukung pencocokan dinamis terhadap ekspedisi baru di DB.
- [x] Buat halaman `resources/js/Pages/Admin/Couriers.vue` (KPI ringkas, filter/cari, tabel desktop + kartu mobile otomatis, modal tambah/edit dengan `Escape` close, konfirmasi hapus aman, target sentuh `>= 44px`).

## Fase 3 — Menu Owner: Kelola Akun & Peran (`/admin/users`)
- [x] Buat `app/Services/Admin/UserAccountService.php` untuk pemetaan preset peran (`advertiser`, `advertiser_cs`, `junior_dealer`, `cs`, `finance`, `leader`, `accounting`, `owner`), transaksi create/update `User` + `TeamUser`, pencabutan sesi pada tabel `sessions`, serta guard self-lockout & last-owner.
- [x] Buat `app/Http/Controllers/Admin/UserManagementController.php` (`index`, `store`, `update`, `updatePassword`, `toggleActive`) dengan guard khusus Owner (`403`), validasi ketat, dan `ActivityLogger` tanpa log password.
- [x] Daftarkan route `admin.users.*` di `routes/web.php`.
- [x] Buat halaman `resources/js/Pages/Admin/Users.vue` (KPI ringkas, filter peran/tim/status & cari, tabel desktop + kartu mobile otomatis, modal buat/edit akun dengan pemilihan preset peran + generate/salin password acak + opsi lanjutan tim/multi-role, modal reset password, dan tautan cepat ke Hak Akses Menu).

## Fase 4 — Integrasi Sidebar Super Admin
- [x] Tambahkan menu **Kelola Akun** (`admin.users.index`) dan **Jasa Pengiriman** (`admin.couriers.index`) di kelompok sidebar **Super Admin** pada `resources/js/Layouts/AuthenticatedLayout.vue` (khusus `isSuperAdmin`).

## Fase 5 — Pengujian Otomatis & Verifikasi Akhir
- [x] Tambah `tests/Feature/AdminCouriersTest.php` (RBAC Owner-only, CRUD, dropdown propagation, proteksi hapus & last-active, matcher Excel dinamis).
- [x] Tambah `tests/Feature/AdminUsersTest.php` (RBAC Owner-only, create semua peran + login, edit tim/peran, reset password + cek audit log tanpa password, toggle aktif/nonaktif, guard self-lockout & last-owner).
- [x] Perluas `tests/Feature/CsGoogleContactsSyncTest.php` (simpan aturan sebelum connect, auto-persist saat sync tanpa reset ke default, retensi aturan setelah disconnect & reconnect, isolasi antar akun CS).
- [x] Jalankan UI hygiene grep (`—`, `Sparkles`, `animate-ping`) pada semua file Vue baru & terubah.
- [x] Jalankan `npm run build` (`vue-tsc && vite build`) hingga exit code `0`.
- [x] Jalankan seluruh suite `php artisan test` hingga 100% lulus tanpa regresi.
