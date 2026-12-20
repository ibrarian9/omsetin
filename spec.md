# Technical Specification — Owner Admin (Couriers & Users) + Google Contacts Save-Rule Persistence

**Repo:** `/home/moriarty/Documents/report-ads-cs`  
**Stack:** Laravel 13, Inertia.js v2, Vue 3 (TypeScript), Tailwind CSS, MariaDB / SQLite (test), Octane/RoadRunner  
**Tanggal:** 21 Desember 2026  

---

## 1. Arsitektur & Ringkasan Perubahan

| Area | Perubahan Backend | Perubahan Frontend | Migrasi DB |
| :--- | :--- | :--- | :--- |
| **F1: Jasa Pengiriman** | `Admin\CourierController`, rute `/admin/couriers*`, normalisasi dropdown & matcher dinamis di `ImportAccountantReportXlsxAction` | `Pages/Admin/Couriers.vue`, item sidebar `Jasa Pengiriman` (Super Admin) | Tidak perlu (tabel `couriers` sudah lengkap) |
| **F2: Kelola Akun** | `Admin\UserManagementController`, `Admin\UserAccountService`, rute `/admin/users*` | `Pages/Admin/Users.vue`, item sidebar `Kelola Akun` (Super Admin) | Tidak perlu (tabel `users` & `team_user` sudah lengkap) |
| **F3: Persistensi Aturan Save Nomor** | Model `CsContactSavePreference`, update `CsGoogleContactsController`, `SyncWaContactsToGoogleAction`, `CsWaWorkspaceQueryService`, `CsReportController` | Perbaikan `Components/Wa/CsWaGoogleContactsCard.vue` | 1 migrasi baru `cs_contact_save_preferences` + backfill dari `cs_google_contact_accounts` |

---

## 2. Spesifikasi F1 — Master Jasa Pengiriman (`/admin/couriers`)

### 2.1 Skema Eksisting (`couriers`)
Sudah tersedia di `database/migrations/2026_03_01_000003_create_customers_couriers_payments_table.php`:
- `id` (bigint PK)
- `code` (`string(30)`, unique) — disimpan lowercase slug `[a-z0-9_-]`
- `name` (`string(100)`) — nama tampil di seluruh dropdown
- `tracking_url_template` (`string(255)`, nullable) — mendukung placeholder `{tracking_number}`
- `default_return_shipping_multiplier` (`decimal(4,2)`, default `2.00`)
- `is_active` (`boolean`, default `true`)

### 2.2 Routes & Middleware (`routes/web.php`)
Di dalam `Route::middleware(['auth', 'verified'])->group(...)`, hanya dapat diakses `global_role === 'owner'` (cek eksplisit di controller `abort_unless($user && $user->isOwner(), 403)` dan dilindungi prefix `admin/` yang sudah diblokir untuk non-Owner pada `MenuAccessService::canAccessIntendedUrl`):
- `GET /admin/couriers` → `Admin\CourierController@index` → `admin.couriers.index`
- `POST /admin/couriers` → `Admin\CourierController@store` → `admin.couriers.store`
- `PATCH /admin/couriers/{courier}` → `Admin\CourierController@update` → `admin.couriers.update`
- `PATCH /admin/couriers/{courier}/toggle` → `Admin\CourierController@toggle` → `admin.couriers.toggle`
- `DELETE /admin/couriers/{courier}` → `Admin\CourierController@destroy` → `admin.couriers.destroy`

### 2.3 Validasi & Aturan Bisnis
- **Store & Update:**
  - `name`: `required|string|min:2|max:100`
  - `code`: `required|string|min:2|max:30|regex:/^[a-z0-9][a-z0-9_-]*$/` (di-lowercase & trim sebelum validasi `unique:couriers,code,{id}`)
  - `default_return_shipping_multiplier`: `required|numeric|min:0|max:10` (default `2.00`)
  - `tracking_url_template`: `nullable|string|max:255|url:http,https` (boleh memuat `{tracking_number}` — validasi cek prefix `https://` atau `http://` dengan mengganti sementara `{tracking_number}` menjadi `TEST123` sebelum validasi URL agar tidak ditolak kurung kurawal)
  - `is_active`: `boolean`
- **Toggle (`PATCH /admin/couriers/{courier}/toggle`):**
  - Mencegah menonaktifkan satu-satunya ekspedisi aktif tersisa (`Courier::where('is_active', true)->count() <= 1` dan `$courier->is_active === true` → tolak dengan error validasi).
- **Delete (`DELETE /admin/couriers/{courier}`):**
  - Cek `$courier->orders()->withTrashed()->exists()` → jika `true`, tolak dengan flash/validation error: *"Ekspedisi ini sudah digunakan pada order historis. Nonaktifkan saja agar data lama tetap aman."*
  - Juga tolak jika merupakan satu-satunya ekspedisi aktif tersisa.
- **Audit Log:**
  - `category = 'master_data'`, `action` = `courier_created` | `courier_updated` | `courier_toggled` | `courier_deleted`, menyertakan `before` dan `after`.

### 2.4 Konsistensi Dropdown & Parser
1. Semua query dropdown ekspedisi (`OrderController@create`, `OrderController@batchCreate`, `OrderController@index`, `OrdersIndexQueryService`, `AiOrderImportController@index`) mengurutkan `Courier::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])`.
2. Pada `OrderEditModal` / edit order (`OrderController@show` / `OrdersIndexQueryService`), bila suatu order lama menggunakan ekspedisi yang sekarang berstatus `is_active = false`, ekspedisi tersebut tetap disertakan pada daftar opsi modal edit atau tampil aman di detail order.
3. Pada `ImportAccountantReportXlsxAction::matchCourier(string $rawCourier, $couriers)`:
   - Tambahkan pencocokan dinamis terlebih dahulu terhadap seluruh `$couriers` dari DB (cocokkan exact/substring pada `strtolower($c->code)` dan `strtolower($c->name)`), baru fallback ke alias lama (`j&t`, `gosend`, dll.) dan `jne`.

### 2.5 Kontrak Props `Pages/Admin/Couriers.vue`
```ts
interface AdminCouriersProps {
    couriers: Array<{
        id: number;
        code: string;
        name: string;
        tracking_url_template: string | null;
        default_return_shipping_multiplier: number;
        is_active: boolean;
        orders_count: number;
        created_at: string | null;
    }>;
    summary: {
        total: number;
        active: number;
        inactive: number;
    };
}
```

---

## 3. Spesifikasi F2 — Kelola Akun & Peran (`/admin/users`)

### 3.1 Routes & Middleware (`routes/web.php`)
Di bawah prefix `admin/users` (`auth`, `verified`, guard Owner `403` di controller):
- `GET /admin/users` → `Admin\UserManagementController@index` → `admin.users.index`
- `POST /admin/users` → `Admin\UserManagementController@store` → `admin.users.store`
- `PATCH /admin/users/{user}` → `Admin\UserManagementController@update` → `admin.users.update`
- `PATCH /admin/users/{user}/password` → `Admin\UserManagementController@updatePassword` → `admin.users.password.update`
- `PATCH /admin/users/{user}/toggle-active` → `Admin\UserManagementController@toggleActive` → `admin.users.toggle-active`

### 3.2 Pemetaan Preset Peran (`Admin\UserAccountService`)
Mendukung `role_preset` yang memetakan bersih ke skema `users` + `team_user`:

| `role_preset` | `users.global_role` | `team_id` Wajib? | `team_role` | `is_advertiser` | `is_junior_dealer` | `is_cs` | `is_finance` | Default `handling_mode` |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `advertiser` | `member` | Ya | `advertiser` | `true` | `false` | `false` | `false` | `shared_cs` |
| `advertiser_cs` | `member` | Ya | `advertiser` | `true` | `false` | `true` | `false` | `self_cs` |
| `junior_dealer` | `member` | Ya | `advertiser` | `true` | `true` | opsional (`false`) | `false` | `shared_cs` |
| `cs` | `member` | Ya | `cs` | `false` | `false` | `true` | `false` | `shared_cs` |
| `finance` | `member` | Ya | `finance` | `false` | `false` | `false` | `true` | `null` |
| `leader` | `member` | Ya | `leader` | opsional (`true`) | `false` | opsional (`false`) | `false` | `shared_cs` |
| `accounting` | `accounting` | Tidak | — | — | — | — | — | — |
| `owner` | `owner` | Tidak | — | — | — | — | — | — |

### 3.3 Validasi & Aturan Bisnis
- **Create (`POST /admin/users`):**
  - `name`: `required|string|min:2|max:120`
  - `email`: `required|string|email|max:150` (dinormalisasi `strtolower(trim(...))`, cek unik case-insensitive termasuk memeriksa agar tidak bentrok dengan user aktif)
  - `password`: `required|string|min:8|max:100`
  - `role_preset`: `required|in:advertiser,advertiser_cs,junior_dealer,cs,finance,leader,accounting,owner`
  - `team_id`: wajib (`required|integer|exists:teams,id`) bila `role_preset` bukan `owner`/`accounting`; opsional (`nullable|integer|exists:teams,id`) bila `owner`/`accounting`
  - `cs_code`: `nullable|string|max:30`
  - `aliases`: `nullable|string|max:500` (diparse pisah koma ke `aliases_json`, trim, unik)
  - `handling_mode`: `nullable|in:shared_cs,dedicated_cs,self_cs`
  - `is_cs`, `is_advertiser`, `is_junior_dealer`, `is_finance`: boolean opsional (override lanjutan untuk preset tingkat tim)
  - `daily_box_target`: `nullable|numeric|min:0|max:10000`
  - `is_active`: `boolean` (default `true`)
  - Set `email_verified_at = now()` saat create; bungkus dalam `DB::transaction()` (create `User` + create `TeamUser` + jika `role_preset === 'leader'` dan tim belum punya `leader_user_id`, tidak otomatis menimpa leader yang sudah ada kecuali diminta, tetap tercatat sebagai `team_role = 'leader'` pada `team_user`).
- **Update (`PATCH /admin/users/{user}`):**
  - Validasi sama tanpa `password`.
  - **Self-lockout guard:**
    - Jika `$targetUser->id === $actor->id` dan (`$isActive === false` atau `$globalRole !== 'owner'`) → throw `ValidationException`.
    - Jika `$targetUser->isOwner()` diturunkan/dinonaktifkan dan jumlah Owner aktif lainnya `=== 0` → throw `ValidationException`.
  - **Sinkronisasi `team_user`:**
    - Bila peran berubah menjadi `owner`/`accounting` tanpa `team_id`, nonaktifkan keanggotaan `team_user` lama atau pertahankan sesuai pilihan `team_id`.
    - Bila `team_id` diberikan untuk peran tim: `updateOrCreate` baris `team_user` untuk `(team_id, user_id)` dengan `is_active = true` dan flag peran terbaru; baris tim lama yang tidak lagi dipilih diset `is_active = false` + `left_at = now()` (menjaga histori relasi tanpa menghapus paksa).
  - Bila `$isActive` berubah dari `true` ke `false`, hapus seluruh baris di tabel `sessions` untuk `user_id = $targetUser->id`.
- **Reset Password (`PATCH /admin/users/{user}/password`):**
  - `password`: `required|string|min:8|max:100|confirmed` (atau konfirmasi di UI + `password_confirmation`)
  - Update `$user->password` (di-hash otomatis lewat cast `'password' => 'hashed'`), hapus sesi lama user di tabel `sessions` (kecuali sesi saat ini bila Owner mereset dirinya sendiri — atau arahkan ubah password sendiri lewat Profil).
- **Toggle Active (`PATCH /admin/users/{user}/toggle-active`):**
  - Guard self-lockout & last-owner guard.
  - Hapus sesi user dari tabel `sessions` saat dinonaktifkan.
- **Audit Log:**
  - `category = 'user_management'`, `action` = `user_created` | `user_updated` | `user_password_reset` | `user_status_toggled`. **Field `password` dilarang masuk ke `before`/`after`.**

### 3.4 Kontrak Props `Pages/Admin/Users.vue`
```ts
interface AdminUsersProps {
    users: Array<{
        id: number;
        name: string;
        email: string;
        global_role: 'owner' | 'accounting' | 'member';
        cs_code: string | null;
        aliases: string[];
        is_active: boolean;
        has_google: boolean;
        has_password: boolean;
        effective_role_key: string;
        effective_role_label: string;
        role_preset: string;
        primary_membership: {
            team_id: number;
            team_name: string;
            team_code: string;
            team_role: string;
            is_advertiser: boolean;
            is_junior_dealer: boolean;
            is_cs: boolean;
            is_finance: boolean;
            handling_mode: string | null;
            daily_box_target: number;
        } | null;
        teams_summary: Array<{ team_id: number; name: string; code: string; team_role: string }>;
        created_at: string | null;
    }>;
    teams: Array<{ id: number; code: string; name: string }>;
    rolePresets: Array<{ key: string; label: string; description: string; requires_team: boolean }>;
    summary: {
        total: number;
        active: number;
        inactive: number;
        advertisers: number;
        cs: number;
    };
}
```

---

## 4. Spesifikasi F3 — Persistensi Permanen Aturan Save Nomor Google Contacts

### 4.1 Akar Masalah Teknis yang Diperbaiki
1. **`CsGoogleContactsController::sync()` & `SyncWaContactsToGoogleAction::sync()`:** Sebelumnya menerima payload opsi (`only_promo_leads`, `reset_per_day`, `name_prefix`, `name_template`, `start_counter`, `ignore_phones`), memakainya sekali saja tanpa menyimpan ke DB, lalu merespons `'account' => $account->fresh()->toFrontendArray()`. Frontend lalu memicu watcher `activeAccount` yang **menimpa balik seluruh field aturan di UI dengan nilai lama dari DB**.
2. **`CsWaGoogleContactsCard.vue` baris 1214:** `@click="saveSettings(); showSettings = false"` menutup modal sebelum `PATCH` selesai / sebelum cek error, serta menyembunyikan tombol simpan saat `!activeAccount`.
3. **`CsGoogleContactsController::disconnect()`:** Menghapus record `cs_google_contact_accounts`, ikut memusnahkan seluruh preferensi aturan simpan nomor milik CS tersebut.
4. **Inertia prop staleness:** Saat `saveSettings()` atau `sync()` selesai, jika user memicu partial reload halaman (mis. ubah tanggal capture), `props.googleContactsConfig` bisa membawa nilai lama jika tidak memuat sumber preferensi terpadu.

### 4.2 Migrasi Database Baru (`2026_12_21_000001_create_cs_contact_save_preferences_table.php`)
Buat tabel **`cs_contact_save_preferences`** sebagai sumber kebenaran permanen untuk aturan simpan nomor per `cs_user_id`:
- `id` (bigint PK)
- `team_id` (`foreignId -> teams`, cascadeOnDelete)
- `cs_user_id` (`foreignId -> users`, **unique**, cascadeOnDelete)
- `auto_sync_enabled` (`boolean`, default `false`)
- `auto_sync_interval_minutes` (`unsignedSmallInteger`, default `1440`)
- `only_promo_leads` (`boolean`, default `true`)
- `reset_per_day` (`boolean`, default `true`)
- `name_prefix` (`string(16)`, default `'A'`)
- `name_template` (`string(100)`, default `'{PREFIX}{NO}-{D}{MMM}{YY}'`)
- `start_counter` (`unsignedInteger`, default `1`)
- `ignore_phones_json` (`json`, nullable)
- `updated_by_user_id` (`foreignId -> users`, nullable, nullOnDelete)
- `timestamps`
- **Backfill otomatis di `up()`:** Menyalin seluruh record yang sudah ada di `cs_google_contact_accounts` ke `cs_contact_save_preferences` secara idempoten (`upsert` / `insertOrIgnore`), sehingga tidak ada aturan akun yang hilang saat migrasi produksi!

### 4.3 Model & Sinkronisasi Dua Arah (`CsContactSavePreference`)
- Buat model `App\Models\CsContactSavePreference` dengan helper `toFrontendArray()` dan method statis `saveForCs(int $teamId, int $csUserId, array $settings, ?int $actorId = null): self`:
  1. Melakukan `updateOrCreate(['cs_user_id' => $csUserId], [...])` pada `cs_contact_save_preferences`.
  2. Jika baris `CsGoogleContactAccount` untuk `$csUserId` ada, **langsung mirror** kolom pengaturan yang sama (`auto_sync_enabled`, `auto_sync_interval_minutes`, `only_promo_leads`, `reset_per_day`, `name_prefix`, `name_template`, `start_counter`, `ignore_phones_json`) ke `cs_google_contact_accounts` dalam satu transaksi.
- **Saat OAuth Callback (`CsGoogleContactsController::handleOAuthCallback`):**
  - Sebelum `CsGoogleContactAccount::updateOrCreate(...)`, baca `CsContactSavePreference::where('cs_user_id', $csUserId)->first()`.
  - Jika ada, otomatis terapkan nilai preferensi tersebut ke record `CsGoogleContactAccount` (sehingga meskipun sebelumnya di-disconnect atau baru pertama kali connect setelah atur preferensi, seluruh aturan tetap aktif!).
  - Jika belum ada (dan `$existing` account juga belum ada), buat record `CsContactSavePreference` default.
- **Saat `disconnect()`:**
  - Sebelum menghapus `CsGoogleContactAccount`, pastikan snapshot preferensi terakhir sudah tersimpan di `cs_contact_save_preferences` (agar 100% aman untuk reconnect di masa depan).
- **Saat `updateSettings()` (`PATCH /cs-activity/wa/google-contacts/settings`):**
  - **Tidak lagi mewajibkan akun Google sudah terhubung!** Selalu simpan ke `cs_contact_save_preferences` (dan mirror ke `cs_google_contact_accounts` bila sudah terhubung).
  - Kembalikan JSON:
    ```json
    {
      "ok": true,
      "message": "Pengaturan Simpan Kontak berhasil disimpan permanen.",
      "preference": { ... },
      "account": { ... } // atau null jika belum terhubung Google
    }
    ```
- **Saat `sync()` (`POST /cs-activity/wa/google-contacts/sync`) & `downloadVcf()`:**
  - Bila payload menyertakan field aturan (`only_promo_leads`, `reset_per_day`, `name_prefix`, `name_template`, `start_counter`, `ignore_phones`), **persist otomatis** ke `cs_contact_save_preferences` + `cs_google_contact_accounts` terlebih dahulu (menggabungkan dengan `auto_sync_enabled` & `auto_sync_interval_minutes` yang sudah tersimpan) sebelum menjalankan `SyncWaContactsToGoogleAction::sync()`.
  - Kembalikan `preference` dan `account` terbaru yang sudah menyimpan aturan tersebut!
- **Saat `preview()` (`POST /cs-activity/wa/google-contacts/preview`):**
  - Baca fallback dari `CsContactSavePreference` apabila `$account === null`, sehingga preview tanpa koneksi Google pun mengikuti preferensi tersimpan CS.
- **Payload `CsReportController` & `CsWaWorkspaceQueryService`:**
  - Tambahkan `preferences => $waQuery->getGoogleContactPreferencesForCsIds($allScopedCsIds)` pada prop `waGoogleContacts`.

### 4.4 Perbaikan Frontend (`CsWaGoogleContactsCard.vue`)
1. Tambahkan `localPreferences` yang diisi dari `props.googleContactsConfig.preferences` (dan fallback ke `activeAccount` bila ada).
2. `activePreference` = `localPreferences[csId] || activeAccount || defaults`.
3. Perbaiki watcher:
   - Sinkronkan input form ketika `selectedCsUserId` berganti, ATAU saat `activePreference` / `activeAccount` berubah **hanya bila modal Pengaturan sedang tertutup (`!showSettings.value`)** agar tidak pernah menginterupsi input user yang sedang mengetik.
4. Perbaiki `saveSettings()`:
   - Mengembalikan `Promise<boolean>`.
   - Di tombol modal: `async function handleSaveSettingsClick() { const ok = await saveSettings(); if (ok) showSettings.value = false; }`.
   - Tombol **Simpan Pengaturan** tampil selalu (tidak lagi dibatasi `v-if="activeAccount"`).
   - Update `localPreferences[csId] = data.preference` dan (bila ada) `localAccounts[csId] = data.account`.
5. Pada `runSyncToGoogle()` dan `downloadVcfFallback()`:
   - Jika backend mengembalikan `data.preference` dan `data.account`, perbarui keduanya ke state lokal; aturan yang baru dipakai otomatis tetap bertahan untuk pemakaian berikutnya dan tidak pernah kembali ke default!

---

## 5. Navigasi Sidebar (`AuthenticatedLayout.vue`)

Pada blok `if (isSuperAdmin.value)` di `AuthenticatedLayout.vue`:
```ts
{
    label: 'Super Admin',
    items: [
        {
            label: 'Kelola Akun',
            routeName: 'admin.users.index',
            title: 'Buat dan kelola akun Advertiser, CS, JD, Finance, Ketua Tim & Akuntansi',
            active: () => route().current('admin.users.*'),
            icon: UserPlus,
        },
        {
            label: 'Jasa Pengiriman',
            routeName: 'admin.couriers.index',
            title: 'Kelola daftar ekspedisi untuk dropdown pengiriman order',
            active: () => route().current('admin.couriers.*'),
            icon: Truck,
        },
        {
            label: 'Hak Akses Menu',
            routeName: 'admin.menu-access.index',
            title: 'Batasi akses menu untuk User, Ketua Tim, Adv, JD, CS & Akuntansi',
            active: () => route().current('admin.menu-access.*'),
            icon: ShieldCheck,
            badgeText: 'Admin',
            badgeTone: 'edit',
        },
    ],
}
```

---

## 6. Rencana Pengujian Otomatis

1. **`tests/Feature/AdminCouriersTest.php`:**
   - Non-Owner (`accounting`, `leader`, `finance`, `advertiser`, `cs`) ditolak `403` pada seluruh endpoint `/admin/couriers*`.
   - Owner dapat membuat ekspedisi baru (mis. `POS Indonesia`, kode `pos`) → langsung muncul di dropdown `/orders/create`, `/orders/batch-create`, dan `/orders/ai-import`.
   - Owner dapat mengedit nama/multiplier/URL tracking dan toggle aktif/nonaktif; ekspedisi nonaktif tidak muncul di dropdown input order.
   - Menghapus ekspedisi tanpa order berhasil; menghapus ekspedisi yang sudah terpakai order ditolak dengan pesan aman.
   - Menonaktifkan ekspedisi aktif terakhir ditolak.
   - `ImportAccountantReportXlsxAction` mencocokkan ekspedisi baru dari DB secara dinamis.
2. **`tests/Feature/AdminUsersTest.php`:**
   - Non-Owner ditolak `403` pada seluruh endpoint `/admin/users*`.
   - Owner membuat akun `Advertiser`, `Advertiser + CS Mandiri`, `Junior Dealer`, `CS`, `Finance Tim`, `Ketua Tim`, dan `Akuntansi` → verifikasi `users.global_role`, `email_verified_at`, dan flag `team_user` sesuai spesifikasi, serta akun langsung bisa login.
   - Owner mengedit akun & memindahkan peran/tim; guard self-lockout dan last-owner menolak penonaktifan/penurunan Owner terakhir.
   - Owner reset password → password baru berfungsi login, password lama gagal, dan log aktivitas tidak mencatat teks password.
   - Owner menonaktifkan akun → login akun tersebut ditolak.
3. **`tests/Feature/CsGoogleContactsSyncTest.php` (tambahan skenario regresi F3):**
   - Simpan aturan save nomor **sebelum** akun Google terhubung → berhasil tersimpan ke `cs_contact_save_preferences`; saat Google dihubungkan, aturan otomatis terbawa.
   - Ubah aturan lalu langsung jalankan `POST /cs-activity/wa/google-contacts/sync` tanpa memanggil `PATCH /settings` terlebih dahulu → aturan baru tersimpan permanen di DB dan dikembalikan pada `response.account` & `response.preference` (tidak reset ke default!).
   - Putuskan koneksi Google Contacts (`disconnect`) lalu hubungkan ulang (`handleOAuthCallback`) → aturan penamaan & filter milik CS tersebut tetap utuh (tidak reset ke `A1-12Des26`).
   - Perubahan aturan pada CS A tidak memengaruhi aturan CS B.
