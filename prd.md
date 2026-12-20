# PRD — Menu Owner (Jasa Pengiriman & Kelola Akun) + Persistensi Aturan Save Nomor Google Contacts

**Produk:** Omsetin (`omsetin.my.id`)  
**Versi Dokumen:** 2.0  
**Tanggal:** 21 Desember 2026  
**Status:** Selesai Dieksekusi & Terverifikasi  

---

## 1. Latar Belakang & Masalah

Seiring bertambahnya tim, anggota, dan variasi ekspedisi operasional di Omsetin, terdapat tiga hambatan nyata di produksi:

1. **Daftar Jasa Pengiriman (Ekspedisi) masih hardcoded di seeder (`MasterDataSeeder`):**
   - Saat tim mulai memakai ekspedisi baru (misalnya POS Indonesia, AnterAja, ID Express, Wahana, atau kurir lokal), Owner belum punya menu di aplikasi untuk menambahkannya agar otomatis muncul di dropdown Input Order, Batch Order, AI Import, Edit Order, dan filter Daftar Order.
2. **Owner belum memiliki menu pembuat & pengelola akun internal:**
   - Registrasi publik (`AUTH_ALLOW_PUBLIC_REGISTRATION=false`) sengaja dimatikan di produksi demi keamanan agar pihak luar tidak bisa mendaftar sendiri. Namun saat ini Owner belum punya halaman khusus untuk langsung membuat akun **Advertiser**, **Junior Dealer (JD)**, **CS**, **Finance Tim**, **Ketua Tim/Dealer**, **Akuntansi**, maupun **Owner**, sekaligus menetapkan tim dan perannya dalam satu langkah.
3. **Aturan simpan nomor Google Contacts di `/wa-business` selalu kembali ke aturan lama setelah simpan nomor / muat ulang:**
   - Dari audit kode pada `CsWaGoogleContactsCard.vue`, `CsGoogleContactsController.php`, dan `SyncWaContactsToGoogleAction.php`, ditemukan 4 akar masalah:
     - **Akar Masalah 1:** Ketika user mengubah aturan penamaan/filter (prefix, template nama, filter ID, reset harian, nomor diabaikan) lalu menekan **Simpan ke Google Contacts** (`POST /cs-activity/wa/google-contacts/sync`), backend hanya memakai aturan tersebut untuk 1 kali eksekusi tanpa menyimpannya ke database, lalu mengembalikan objek `account` lama dari DB yang memicu `watch()` di Vue sehingga seluruh aturan langsung ter-reset ke nilai lama.
     - **Akar Masalah 2:** Tombol **Simpan Pengaturan** di modal memanggil `@click="saveSettings(); showSettings = false"` secara sinkron (tanpa `await`), sehingga modal langsung tertutup sebelum request `PATCH` selesai atau jika validasi gagal.
     - **Akar Masalah 3:** Saat akun Google Contacts diputus (`disconnect()`), baris `cs_google_contact_accounts` dihapus permanen (`delete()`), sehingga seluruh aturan save nomor milik CS tersebut ikut lenyap dan kembali ke default (`A1-12Des26`) saat dihubungkan kembali.
     - **Akar Masalah 4:** User belum bisa menyimpan aturan save nomor sebelum akun Google terhubung (`v-if="activeAccount"` menyembunyikan tombol simpan).

---

## 2. Tujuan & Indikator Keberhasilan

| ID | Fitur / Perbaikan | Indikator Keberhasilan |
| :--- | :--- | :--- |
| **G1** | **Menu Owner: Jasa Pengiriman (`/admin/couriers`)** | Owner dapat menambah, mengedit, mengaktifkan/menonaktifkan, dan menghapus (aman) jasa pengiriman; ekspedisi aktif langsung muncul di semua dropdown order dan dikenali parser AI/Excel. |
| **G2** | **Menu Owner: Kelola Akun (`/admin/users`)** | Owner dapat membuat akun baru untuk semua peran (Advertiser, Advertiser+CS Mandiri, JD, CS, Finance Tim, Ketua Tim, Akuntansi, Owner), mengatur tim & peran, edit profil/peran, reset password, dan menonaktifkan akun tanpa akses server/tinker. |
| **G3** | **Persistensi Aturan Save Nomor Google Contacts** | Sekali aturan save nomor diubah pada satu akun CS (baik lewat tombol **Simpan Pengaturan** maupun langsung klik **Simpan ke Google Contacts**), aturan tersimpan permanen di DB per akun CS, bertahan setelah save nomor, refresh halaman, ganti tanggal, maupun putus-sambung akun Google. |

---

## 3. Aktor & Hak Akses

- **Super Admin (Owner — `global_role === 'owner'`):**
  - Satu-satunya peran yang dapat mengakses `/admin/couriers` dan `/admin/users` (seluruh peran non-Owner mendapat `403 Forbidden`).
  - Dapat mengelola aturan save nomor untuk CS yang ada dalam cakupan timnya.
- **Ketua Tim / Finance / CS (pada menu `/wa-business`):**
  - Mengubah dan menyimpan aturan save nomor pada akun CS yang berhak dikelolanya secara persisten (per akun CS).
- **Semua Peran Pengguna Order:**
  - Otomatis melihat daftar jasa pengiriman aktif terbaru pada seluruh dropdown order tanpa perlu deploy/edit kode.

---

## 4. Kebutuhan Fungsional

### F1 — Menu Owner: Master Jasa Pengiriman (`/admin/couriers`)
1. **Akses & Navigasi:**
   - Menu baru **Jasa Pengiriman** di bawah grup sidebar **Super Admin** (hanya tampil untuk Owner).
2. **Daftar & Filter Ekspedisi:**
   - Tabel (desktop) & kartu otomatis (mobile) menampilkan: Nama Ekspedisi, Kode (`code`), Multiplier Ongkir Return (`default_return_shipping_multiplier`), Template URL Lacak Resi, Jumlah Order Historis (`orders_count`), dan Status (`Aktif` / `Nonaktif`).
   - Pencarian cepat berdasarkan nama/kode serta filter status (Semua / Aktif / Nonaktif).
3. **Tambah & Edit Ekspedisi:**
   - Form modal untuk menambah/mengubah:
     - **Nama Jasa Pengiriman** (wajib, mis. `POS Indonesia`, `AnterAja`)
     - **Kode Singkat** (wajib, unik, otomatis lowercase alfanumerik/strip, mis. `pos`, `anteraja`)
     - **Pengali Ongkir Return** (default `2.00` sesuai aturan return COD 2x ongkir; fleksibel diubah mis. `1.00` untuk instant courier)
     - **Template URL Tracking** (opsional, placeholder `{tracking_number}`)
     - **Status Aktif** (toggle, default `true`)
4. **Nonaktifkan & Hapus Aman:**
   - Ekspedisi yang sudah pernah dipakai pada order (`orders_count > 0`) **tidak boleh dihapus permanen** (hanya boleh dinonaktifkan) agar data order & laporan historis tetap utuh.
   - Ekspedisi yang belum dipakai order (`orders_count === 0`) boleh dihapus permanen dengan modal konfirmasi.
5. **Sinkronisasi Otomatis Dropdown & Parser:**
   - Seluruh dropdown order (`Create`, `BatchCreate`, `AiImport`, `OrderEditModal`, filter `Orders/Index`) hanya menampilkan ekspedisi berstatus `is_active = true` terurut rapi secara alfabetis (order lama tetap menampilkan nama ekspedisinya walau sudah dinonaktifkan).
   - Parser AI (`NineRouterOrderParserService`) dan Import Excel (`ImportAccountantReportXlsxAction`) mengenali nama/kode ekspedisi baru secara dinamis dari tabel `couriers`.

### F2 — Menu Owner: Kelola Akun (`/admin/users`)
1. **Akses & Navigasi:**
   - Menu baru **Kelola Akun** di bawah grup sidebar **Super Admin** (hanya tampil untuk Owner).
2. **Daftar, Cari, & Filter Akun:**
   - Menampilkan seluruh akun user dengan: Nama, Email, Kode CS (`cs_code`), Peran Efektif (badge jelas), Daftar Tim & Peran Tim, Status (`Aktif` / `Nonaktif`), status koneksi Google, serta tombol aksi (**Edit**, **Reset Password**, **Aktif/Nonaktif**, dan tautan cepat ke **Hak Akses Menu**).
   - Filter pencarian teks (nama/email/kode), filter peran, filter tim, dan filter status.
3. **Buat Akun Baru (1 Form untuk Semua Peran):**
   - Owner memilih **Preset Peran** yang mudah dipahami pemula:
     - `Advertiser (Adv)`
     - `Advertiser + CS Mandiri`
     - `Junior Dealer (JD)`
     - `Customer Service (CS)`
     - `Finance Tim`
     - `Ketua Tim / Dealer`
     - `Akuntansi (Lintas Tim)`
     - `Super Admin (Owner)`
   - Input identitas: Nama Lengkap, Email (unik case-insensitive), Password (min 8 karakter + tombol **Generate Password** & **Salin**), Kode CS/Panggilan singkat (opsional), Alias AI/Excel (opsional), Status Aktif (default aktif).
   - Penugasan Tim: wajib pilih minimal 1 tim untuk peran tingkat tim (`Advertiser`, `JD`, `CS`, `Finance Tim`, `Ketua Tim`), opsional untuk `Owner`/`Akuntansi`; mendukung opsi lanjutan (mode handling `shared_cs`/`dedicated_cs`/`self_cs`, flag multi-peran seperti JD yang juga CS mandiri, dan target box harian).
   - Akun buatan Owner otomatis terverifikasi (`email_verified_at = now()`) agar langsung bisa login.
4. **Edit Akun, Peran, & Keanggotaan Tim:**
   - Owner dapat mengubah identitas, mengganti peran/preset, memindahkan atau menambah tim anggota, serta menonaktifkan/mengaktifkan kembali akun.
   - **Proteksi Self-Lockout:** Owner tidak dapat menonaktifkan akun dirinya sendiri atau menurunkan `global_role` dirinya sendiri; sistem selalu menjaga minimal 1 akun Owner aktif.
5. **Reset Password & Pencabutan Sesi:**
   - Owner dapat mengganti password akun lain; sesi login lama milik user target pada tabel `sessions` otomatis dibersihkan saat password di-reset atau saat akun dinonaktifkan.

### F3 — Persistensi Permanen Aturan Save Nomor Google Contacts
1. **Simpan Permanen per Akun CS (Tahan Disconnect & Sebelum Connect):**
   - Aturan save nomor (`name_template`, `name_prefix`, `only_promo_leads`, `reset_per_day`, `start_counter`, `auto_sync_enabled`, `auto_sync_interval_minutes`, `ignore_phones`) disimpan permanen per `cs_user_id` di database, **terpisah dari siklus hidup token OAuth**.
   - Aturan dapat diubah dan disimpan **meskipun akun Google belum dihubungkan**, dan **tetap utuh** apabila akun Google diputus lalu dihubungkan kembali atau diganti dengan Gmail lain.
2. **Auto-Persist Saat Klik "Simpan ke Google Contacts":**
   - Saat user menekan **Simpan ke Google Contacts** (`sync`) setelah mengubah aturan, backend otomatis menyimpan aturan terbaru tersebut ke database sebelum menjalankan sinkronisasi, lalu mengembalikan data terbaru agar UI tidak pernah menimpa balik ke nilai lama.
3. **Perbaikan Alur Modal Pengaturan & Sinkronisasi State Frontend:**
   - Tombol **Simpan Pengaturan** menunggu (`await`) respons sukses dari server sebelum menutup modal. Jika gagal validasi/jaringan, modal tetap terbuka menampilkan pesan error yang jelas.
   - Setelah aturan tersimpan, `localAccounts` / `localPreferences` di frontend selalu sinkron dan tidak tertimpa balik oleh prop lama atau respons `sync` berikutnya.
   - Indikator jelas pada header kartu menampilkan format aktif yang sudah tersimpan (mis. `Format tersimpan: K1-15/12/26`).

---

## 5. Kebutuhan Non-Fungsional
- **Keamanan & Audit:** Seluruh aksi pada `/admin/couriers`, `/admin/users`, dan perubahan aturan save nomor tercatat pada `activity_logs` (dengan larangan keras mencatat nilai password di log).
- **Stateless Laravel Octane:** Tidak ada static/in-memory cache yang bocor antar request pada RoadRunner workers.
- **Standar UI (Antislop):** Tampilan responsif desktop & mobile (kartu mobile otomatis `md:hidden`, target sentuh `>= 44px`, tutup modal dengan `Escape`), kontras WCAG AA (`>= 4.5:1`), tanpa em dash dekoratif / `Sparkles` / `animate-ping`, serta state kosong, loading, dan error yang jelas.
- **Kompatibilitas Produksi:** Migrasi bersifat aditif (zero destructive drop pada data operasional yang ada), aman dijalankan via `php artisan migrate --force`.

---

## 6. Di Luar Ruang Lingkup (Out of Scope)
- Integrasi API cek ongkir/booking resi otomatis ke server ekspedisi eksternal (hanya master dropdown + template link tracking).
- Pengiriman email undangan otomatis via SMTP saat Owner membuat akun (Owner diberikan tombol salin kredensial sekali pakai).
- Perubahan logika parsing teks AI untuk nomor rekening atau format WhatsApp Bridge.
