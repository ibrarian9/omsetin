# Product Requirements Document (PRD): Perhitungan Berbasis Box pada Produk & Wilayah serta Penyederhanaan UI Seluruh Menu

**Produk:** Omsetin (Sistem Keuangan, Order, Iklan & Operasional CS)
**Tanggal:** 16 Desember 2026
**Status:** Selesai Dieksekusi & Terverifikasi

---

## 1. Latar Belakang & Tujuan

Sistem Omsetin saat ini memiliki **17 menu aktif** (16 menu operasional yang diatur melalui `MenuAccessService` dan 1 menu khusus Super Admin). Setelah fitur operasional bertambah secara bertahap (WA Business, Google Contacts, Tracker Return AI, Excel Import, PV Penjual, dan Scorecard CS berbasis Box), muncul dua masalah utama di lapangan:

1. **Inkonsistensi Satuan pada Menu Produk & Wilayah (`/analytics/products-regions`):**
   Menu `Scorecard CS` dan `Tracker Return` sudah menjadikan **Box** sebagai metrik utama, namun menu **Produk & Wilayah** masih menghitung peringkat produk terlaris, peringkat provinsi/kota/kecamatan, persentase porsi (`share`), tingkat repeat (`repeat_rate`), tingkat retur (`return_rate`), produk terlaris per daerah, opsi urut default, dan kedua grafik berdasarkan **jumlah Order**, bukan **jumlah Box**. Akibatnya, 2 order paket kecil (total 2 Box) mengalahkan 1 order paket grosir (5 Box), dan pembacaan performa antar menu menjadi tidak konsisten.
2. **Kepadatan Tampilan (UI Clutter) di Sebagian Besar Menu:**
   Banyak halaman menumpuk 4 hingga 11 blok angka KPI sekaligus sebelum isi utama, menampilkan 2 hingga 4 tombol CTA berwarna sejajar di header, menduplikasi filter status (dropdown sekaligus tombol pil), menumpuk 2 daftar besar dalam 1 halaman panjang (700 hingga 1.350 baris per file), masih memakai grafik selalu terbuka di atas tabel, dan belum menyediakan tampilan kartu mobile (`md:hidden`) untuk seluruh tabel. Ditemukan juga beberapa bug teks lama (label hardcoded `Tim Aziz` dan label harga lama di `Katalog Produk`).

**Tujuan Inisiatif Ini:**
- Menjadikan **Box** sebagai satuan perhitungan, pengurutan, persentase, dan grafik utama pada menu **Produk & Wilayah** (dan menyelaraskan label volume di menu terkait).
- Mengidentifikasi seluruh **17 menu** dalam sistem dan menyederhanakan tata letak, hierarki tombol, filter, tab, serta responsivitas mobile agar cepat dipahami pemula maupun tim harian.

---

## 2. Persona & Dampak Pengguna

- **Owner & Ketua Tim (Dealer):** Membutuhkan angka penjualan produk dan sebaran wilayah yang akurat berdasarkan **Box** aktual, bukan bias jumlah transaksi, serta tampilan ringkas tanpa harus menggulir terlalu panjang.
- **Advertiser & Junior Dealer:** Membutuhkan layar `Spend Iklan`, `Komparasi Tim`, dan `Produk & Wilayah` yang bersih untuk membaca daerah dan produk penghasil Box tertinggi serta mengecek margin dan ROAS.
- **Finance Tim & Akuntansi:** Membutuhkan layar `Rekon COD`, `Pengiriman Bonus`, `Tracker Return`, dan `Katalog Produk` yang bebas dari filter ganda, bebas label harga lama, dan mudah diakses di desktop maupun ponsel.
- **Customer Service (CS):** Membutuhkan alur harian (`Input Order`, `Daftar Order`, `Report Chat CS`, `WA Business`) yang minim tombol membingungkan dan nyaman dibuka dari HP.

---

## 3. Inventaris & Hasil Audit Seluruh Menu Sistem (17 Menu)

Audit dilakukan terhadap seluruh menu yang terdaftar pada `app/Services/MenuAccessService.php`, `resources/js/Layouts/AuthenticatedLayout.vue`, dan `routes/web.php`.

| No | Grup | Menu & Route | File Utama (Ukuran) | Temuan Masalah UI & Data Saat Ini | Arah Penyederhanaan | Prioritas |
|---|---|---|---|---|---|---|
| 1 | Performa & Master | **Produk & Wilayah** (`/analytics/products-regions`) | `Analytics/ProductsRegions.vue` (856 baris), `AnalyticsService.php` (769 baris) | Seluruh ranking, share, repeat rate, return rate, top product per daerah, sort default, dan 2 grafik masih pakai **Order**, bukan **Box**. 5 filter menumpuk di header, 2 grafik besar selalu terbuka di atas tabel, 2 tabel panjang (Produk + Wilayah) ditumpuk vertikal, belum ada kartu mobile otomatis, dan masih ada em dash di dropdown tipe closing. | Ubah seluruh perhitungan & grafik ke **Box**. Pisahkan daftar menjadi **2 Tab (`Produk` \| `Wilayah`)** dengan 1 grafik kontekstual yang dapat dibuka/tutup. Lipat filter sekunder di mobile, tampilkan kartu otomatis di mobile (`md:hidden`), hapus toggle manual tabel/kartu. | **P0** |
| 2 | Iklan & Keuangan | **Spend Iklan** (`/ads/daily-analysis`) | `Ads/DailyAnalysis.vue` (1.008 baris) + 4 modal | Bug teks hardcoded **`Tim Aziz`** pada judul panel (baris 549) & fallback modal (baris 267). Header punya **3 tombol CTA berwarna sejajar** (termasuk gradien indigo-violet + ikon `Sparkles`). Baris advertiser menumpuk 4 badge mini (`9px`). Kedua tabel (Advertiser + sub-tabel CS & Log Harian) belum punya kartu mobile. Filter 3 kolom belum dilipat di mobile. | Perbaiki judul dinamis sesuai tim aktif. Sederhanakan header menjadi **1 CTA utama (`Catat Spend`) + dropdown/aksi sekunder (`Paste AI`, `Input Batch`)**. Gabungkan badge advertiser maks. 2 badge terbaca. Tambahkan kartu mobile untuk kedua tabel & buat grafik bisa dilipat. | **P0 / P1** |
| 3 | Performa & Master | **Katalog Produk** (`/products`) | `Products/Index.vue` (316 baris) | Bug label stale pada tabel paket: baris kolom `Junior Dealer` masih tertulis `Tarif JD • Modal Sendiri` (baris 197) dan `Entry Dealer` masih tertulis `Tarif Ketua & Adv Tim` (baris 201), bertentangan dengan aturan baru bahwa Advertiser memakai Tagihan JD. Dua tabel besar (`Paket Bundling` & `Base SKU`) ditumpuk sekaligus tanpa kartu mobile. | Perbaiki label kolom harga (`Tagihan JD: Advertiser & JD` vs `Entry Dealer: Ketua Tim`). Pisahkan ke **2 Tab (`Paket Bundling` \| `Base SKU Gudang`)** dan tambahkan kartu mobile. | **P0 / P2** |
| 4 | Utama & Order | **Dashboard** (`/dashboard`) | `Dashboard/Index.vue` (473 baris) | Terdapat **11 blok angka** bertumpuk sebelum grafik (banner profit + 4 KPI + 3 strip status Box + 3 bar biaya operasional). Badge banner memakai animasi `animate-ping` terus-menerus. Tabel `Transaksi Terbaru` (9 kolom) belum punya kartu mobile dan mengulang informasi `Daftar Order`. | Ringkas ringkasan atas menjadi **1 Banner Laba Bersih + 4 Kartu KPI terpadu** (Status Box masuk ringkas ke kartu Box & biaya operasional dilipat dalam strip ringkas sekunder). Hapus `animate-ping`. Tambahkan kartu mobile ringkas untuk transaksi terbaru (maks. 5-10 baris) dengan tautan jelas ke `Daftar Order`. | **P1** |
| 5 | Utama & Order | **Daftar Order** (`/orders`, `/orders/{order}`) | `Orders/Index.vue` (1.296 baris), `Orders/Show.vue` (277 baris), `OrdersDataTable.vue` (653 baris) | Header menampilkan 2 tombol (`Upload Excel` + `Input Order`) padahal Excel sudah ada di dalam tab `Input Order`. Filter status ganda (dropdown Status + 5 pil status cepat). 5 kartu KPI memanjang, KPI #1 masih menonjolkan `Paket` daripada `Box`. Tab `Rekap Harian` belum punya kartu mobile. Grafik tren masih menampilkan jumlah `Paket`, bukan `Box`. | Sisakan **1 CTA utama (`Input Order`)** di header. Hapus dropdown status ganda (cukup pil status cepat + dropdown khusus Pencairan). Ringkas ke **4 Kartu KPI** dengan **Total Box** sebagai angka utama di KPI #1. Tambahkan kartu mobile untuk tab `Rekap Harian`. Ubah seri volume grafik ke **Box**. | **P1** |
| 6 | Utama & Order | **Input Order** (`/orders/ai-import`, `/orders/excel-import`, `/orders/batch-create`, `/orders/create`) | 4 halaman Vue (total 3.223 baris) + `OrderInputModeTabs.vue` | Pada `AiImport.vue`, panel koneksi 9Router + tombol `Muat Model` + `Pengaturan AI` tampil besar di atas kolom tempel chat sehingga mengintimidasi CS pemula. `BatchCreate.vue` menampilkan bar preset 8 kolom sekaligus dan ikon `Sparkles`. `Create.vue`, `BatchCreate.vue`, `ExcelImport.vue`, dan `AiImport.vue` masih mengandung em dash (`—`). | Pada `AiImport.vue`, sembunyikan pengaturan teknis 9Router ke tombol ikon kecil `"Pengaturan AI"` (khusus Owner/Finance/Manager) sehingga CS langsung melihat kotak tempel chat & 1 tombol utama (`Analisa Chat`) + opsi cepat `Ekstrak Instan`. Pada `BatchCreate.vue`, lipat bar Default Otomatis secara default. Bersihkan em dash & `Sparkles`. | **P1** |
| 7 | Utama & Order | **Tracker Return** (`/returns`) | `Returns/Index.vue` (1.352 baris) + `ReturnAiImportModal.vue` (554 baris) | Header menampilkan **4 tombol aksi sejajar** (`Tarik Order Return`, `Ekspor CSV`, `Upload / AI Return`, `Catat Return`) dengan 4 warna berbeda, plus ikon `Sparkles`. Halaman sangat panjang karena 4 KPI, panel tab rekap, dan filter padat. | Sederhanakan header menjadi **1 CTA utama (`Catat Return`)** + **1 CTA sekunder (`Upload / AI`)** + dropdown **`Opsi Lain`** berisi `Tarik Order Return` (dengan badge jumlah bila >0) dan `Ekspor CSV`. Hapus ikon `Sparkles`. | **P1** |
| 8 | Utama & Order | **Report Chat CS** (`/cs-activity`) | `Cs/Activity.vue` (754 baris) | Memiliki tab switcher ganda (`Report Chat Harian CS` vs `WA Business & ID Chat AI`) padahal keduanya sudah menjadi menu terpisah di sidebar. KPI & tabel masih menekankan `Total Closing Order` bukan Box. Belum otomatis menjadi kartu di layar ponsel (`md:hidden`). | Hapus tab switcher ganda saat diakses lewat route masing-masing agar layar lebih bersih dan langsung fokus. Tampilkan **Box Closing** sejajar dengan Order dan CR (%). Jadikan kartu otomatis di mobile, hilangkan `ViewModeToggle` manual. | **P1** |
| 9 | Utama & Order | **WA Business** (`/wa-business`) | `CsWhatsappPanel.vue` (1.119 baris) + 5 subkomponen WA | Struktur utama sudah disederhanakan pada iterasi sebelumnya, namun masih terbungkus dalam `Cs/Activity.vue` yang menampilkan tab ganda ke `Report Chat CS` dan header filter tanggal global yang tidak dipakai langsung oleh kartu koneksi WA/Google Contacts. | Pisahkan tampilan header `/wa-business` agar tidak menampilkan filter tanggal & tab duplikat milik `Report Chat CS`, sehingga fokus murni pada 3 langkah: Koneksi WA, Ambil ID Chat, dan Simpan Kontak Google. | **P2** |
| 10 | Iklan & Keuangan | **Rekon COD & Bonus** (`/finance/cod-reconciliation`, `/finance/bonus-shipments`) | `Finance/CodReconciliation.vue` (731 baris), `Finance/BonusShipments.vue` (177 baris) | Filter status digandakan: 4 kartu KPI dapat diklik sebagai filter **sekaligus** 4 pil filter status identik di bawahnya. Sub-halaman `Pengiriman Bonus` (`/finance/bonus-shipments`) tidak memiliki tombol/tab navigasi dari `Rekon COD` meskipun sidebar mengelompokkannya di bawah `Rekon COD`. Tabel 8 kolom COD & 5 kolom Bonus belum punya kartu mobile. | Tambahkan **Tab Navigasi (`Rekonsiliasi COD` \| `Pengiriman Bonus`)** di bagian atas agar halaman Bonus mudah dijangkau. Hapus baris pil status duplikat (pertahankan 4 kartu KPI interaktif sebagai filter status + indikator aktif yang jelas). Tambahkan tampilan kartu mobile pada kedua halaman. | **P1** |
| 11 | Performa & Master | **Komparasi Tim** (`/performance/teams`) | `Performance/TeamsComparison.vue` (935 baris) + 2 modal | 5 kartu KPI + 2 grafik besar + 2 daftar panjang (`Peringkat Advertiser` dan `Ringkasan Agregat Tim`) ditumpuk dalam satu halaman. Grafik volume masih berjudul `Closing Order` dan baris masih menonjolkan Order di atas Box. Tabel advertiser menumpuk 4 badge mini. | Ringkas ke **4 Kartu KPI** (gabung Top Advertiser ke peringkat #1). Jadikan **2 Tab (`Peringkat Advertiser` \| `Ringkasan Tim`)**, buat grafik collapsible (`Lihat Grafik`), ubah fokus volume & grafik ke **Box**, dan sederhanakan badge per baris maksimal 2 buah. | **P1** |
| 12 | Performa & Master | **Scorecard CS** (`/performance/members`) | `Performance/MemberScorecard.vue` (1.158 baris) | Sudah berbasis Box, namun halaman masih sangat panjang (5 KPI + tabel Rekap PV + 2 grafik besar selalu terbuka + daftar CS). Terdapat teks hardcoded **`CS Pool Tim Aziz`** (baris 152). Tabel `Rekap PV Penjual` belum punya kartu mobile. | Ganti teks hardcoded `CS Pool Tim Aziz` menjadi `CS Pool Tim`. Ringkas ke **4 Kartu KPI** (gabungkan tipe closing O/F/R Box secara ringkas atau dalam tab), jadikan grafik collapsible (`Lihat Grafik`), susun panel utama menjadi **2 Tab (`Peringkat CS` \| `Rekap PV Penjual`)**, dan lengkapi kartu mobile untuk Rekap PV. | **P1** |
| 13 | Performa & Master | **Kelola Tim** (`/teams`, `/teams/{team}`) | `Teams/Index.vue` (76 baris), `Teams/Show.vue` (132 baris) | `Teams/Index.vue` sudah cukup bersih, namun memakai bar gradien dekoratif di atas kartu dan hanya menampilkan jumlah Order (belum Box). `Teams/Show.vue` memakai tabel 7 kolom tanpa kartu mobile dan teks badge peran sangat panjang (`Advertiser • Tagihan JD • Tdk Cair`). | Rapikan kartu `Teams/Index.vue` (warna solid bermakna status aktif/nonaktif, tampilkan Box & Order). Pada `Teams/Show.vue`, persingkat teks badge peran (`Ketua Tim`, `Finance`, `JD Aktif`, `Advertiser`, `CS`) + kolom keterangan tarif ringkas, serta tambahkan kartu mobile. | **P2** |
| 14 | Performa & Master | **Log Aktivitas** (`/activity-logs`) | `ActivityLogs/Index.vue` (405 baris) | Filter 5 kolom selalu terbuka termasuk tombol `Terapkan` terpisah meski dropdown sudah otomatis memuat ulang. Tabel 6 kolom belum punya kartu mobile. Kode teknis snake_case (`role_menu_permissions_updated`) tampil mentah di setiap baris. | Gunakan pola filter bar ringkas (pencarian + tombol Filter mobile drawer, auto-apply dengan debounce pada pencarian). Sembunyikan kode `action` teknis ke dalam modal Detail saja. Tambahkan kartu mobile untuk daftar log. | **P2** |
| 15 | Bantuan & Akun | **Tutorial & FAQ** (`/tutorial`) | `Guide/TutorialFaq.vue` (682 baris) | Banyak penggunaan em dash (`—`) dan ikon `Sparkles`. Penjelasan FAQ untuk `Produk & Wilayah` dan `Scorecard CS` perlu disinkronkan agar mencerminkan perhitungan berbasis **Box**. | Bersihkan em dash & `Sparkles`, perbarui FAQ dan panduan peran agar konsisten dengan metrik Box serta tata letak baru. | **P2** |
| 16 | Bantuan & Akun | **Profil & Keamanan** (`/profile`) | `Profile/Edit.vue` (137 baris) + 5 partial | Banner header gelap gradien + 2 tautan anchor + 5 kartu form panjang bertumpuk ke bawah. `DeleteUserForm.vue` masih mengandung em dash (`—`). | Sederhanakan menjadi header profil ringkas + **2 Tab (`Profil & Tim` \| `Keamanan & Sesi`)** agar pengguna tidak perlu menggulir jauh, serta bersihkan em dash. | **P2** |
| 17 | Super Admin | **Hak Akses Menu** (`/admin/menu-access`) | `Admin/MenuAccess.vue` (651 baris) | Label tab cukup panjang; tabel `Per User` belum punya tampilan kartu mobile; deskripsi menu `Produk & Wilayah` dan `Scorecard CS` perlu mencerminkan basis Box. | Persingkat label tab (`Per Peran` \| `Per User`), tambahkan kartu mobile untuk daftar user, dan perbarui deskripsi katalog menu di `MenuAccessService`. | **P2** |

---

## 4. Ruang Lingkup Fungsional

### F1. Menu Produk & Wilayah Berbasis Box (`/analytics/products-regions`)
1. **Perhitungan Utama Berbasis Box (`AnalyticsService`):**
   - Peringkat produk terlaris diurutkan berdasarkan **`box_qty` (Box Aktif Non-Return)** menurun, bukan `orders_count`.
   - Peringkat wilayah (`Provinsi`, `Kota/Kabupaten`, `Kecamatan`) diurutkan berdasarkan **`box_qty`** menurun (entri `Belum Diisi` tetap di posisi terakhir).
   - **Porsi (`box_share`):** persentase kontribusi Box masing-masing produk/wilayah terhadap total Box aktif periode filter.
   - **Tipe Closing per Box (`closing_box_O`, `closing_box_F`, `closing_box_R`):** seluruh pemecahan O (Baru), F (Follow Up + F-DB), dan R (Repeat + R-DB) dihitung dalam satuan **Box**.
   - **Repeat Rate Berbasis Box (`repeat_box_rate`):** `(closing_box_R / all_box) * 100%` (dengan `all_box = box_qty + return_box`).
   - **Return Rate Berbasis Box (`return_box_rate`):** `(return_box / all_box) * 100%`.
   - **Produk Terlaris di Setiap Daerah (`top_product` & `top_product_box`):** dihitung dari akumulasi `box_qty` seluruh item produk pada order di wilayah tersebut (bukan hanya item pertama `+1` per order seperti sebelumnya).
   - **KPI Summary Berbasis Box:**
     - **Produk Terlaris:** menampilkan nama produk + jumlah **Box terjual** (serta jumlah varian & Total PV).
     - **Juara Repeat (Box):** menampilkan produk dengan **`closing_box_R`** tertinggi + total **Box Repeat** dan `% dari total Box`.
     - **Wilayah Terbanyak (Box):** menampilkan provinsi dengan **`box_qty`** tertinggi + jumlah **Box** dan `% cakupan Box berprovinsi`.
     - **Omset & Status Box:** menampilkan Omset produk, total **Box Return** & `% retur Box`, serta rincian `Terkirim / Proses / Return` dalam satuan Box.
   - **Grafik Berbasis Box:**
     - Grafik Top 10 Produk menampilkan perbandingan **Baru + FU (Box)**, **Repeat (Box)**, dan **Return (Box)** tanpa menghitung ganda paket return.
     - Grafik Top 10 Provinsi menampilkan **Box Aktif**, **Repeat (Box)**, dan **Return (Box)**.
     - Label sumbu Y dan tooltip memakai satuan **`Box`**.
2. **Kompatibilitas Data:**
   - Field lama berbasis order (`total_orders`, `orders_count`, `closing_O/F/R`, `return_orders`, `top_product_orders`, `top_province_orders`) tetap dikirim di payload sebagai data sekunder/kompatibilitas agar tidak memutus kontrak data atau pengujian eksisting.

### F2. Perbaikan Bug Copy & Konsistensi Lintas Menu
1. Menghapus seluruh string hardcoded **`Tim Aziz`** pada `Ads/DailyAnalysis.vue` dan `Performance/MemberScorecard.vue`, diganti label dinamis sesuai tim terpilih (`Semua Tim` atau nama tim aktif).
2. Memperbaiki sub-label kolom harga pada `Products/Index.vue` agar secara konsisten mencerminkan aturan **Tagihan JD berlaku untuk Advertiser & JD**, sedangkan **Entry Dealer khusus Ketua Tim / Upline**.
3. Membuka akses langsung ke sub-halaman **`Pengiriman Bonus`** (`/finance/bonus-shipments`) melalui tab navigasi bersama pada menu `Rekon COD`.

### F3. Standar Penyederhanaan UI Global (Semua 17 Menu)
1. **Maksimal 1 Primary CTA di Header:** Aksi sekunder dikelompokkan dalam tombol netral atau menu `"Opsi Lain"`.
2. **Maksimal 4 Kartu KPI per Layar:** Menghilangkan kartu KPI baris ke-5 atau tumpukan 2 lapis ringkasan angka sebelum konten utama.
3. **Tab Kontekstual untuk Halaman Panjang:** Halaman dengan 2 entitas besar yang sebelumnya ditumpuk vertikal (`Produk & Wilayah`, `Komparasi Tim`, `Scorecard CS`, `Katalog Produk`, `Rekon COD & Bonus`, `Profil & Keamanan`) disederhanakan menjadi 2 tab yang tenang.
4. **Grafik Opsional / Kontekstual:** Halaman operasional bertabel (`Daftar Order`, `Rekon COD`, `Produk & Wilayah`, `Komparasi Tim`, `Scorecard CS`, `Spend Iklan`) menyediakan tombol `"Lihat Grafik"` (atau menampilkan hanya 1 grafik sesuai tab aktif) agar pengguna langsung melihat data inti di layar pertama.
5. **Bebas Duplikasi Kontrol:** Menghilangkan filter ganda dan tab navigasi yang menduplikasi menu sidebar (`Report Chat CS` vs `WA Business`).
6. **Kartu Mobile Otomatis (`md:hidden`):** Seluruh tabel pada ke-17 menu memiliki tampilan kartu mobile responsif tanpa scroll horizontal dengan tap target minimal `44 x 44 px`.
7. **Kebersihan Visual & Copywriting:** Nol em dash (`—`), nol ikon dekoratif `Sparkles`, nol animasi `animate-ping`, maksimal 2 badge bermakna per baris, dan kontras teks memenuhi standar WCAG AA.

---

## 5. Kriteria Keberhasilan (Acceptance Criteria)

1. **Akurasi Box Produk & Wilayah:** Pengujian otomatis membuktikan bahwa jika Produk/Provinsi A memiliki 1 order berisi 5 Box dan Produk/Provinsi B memiliki 2 order masing-masing 1 Box (total 2 Box), maka **Produk/Provinsi A menempati peringkat #1**, `box_share` dan `repeat_box_rate` serta `return_box_rate` dihitung dari Box, dan `top_product` per wilayah dihitung dari akumulasi Box seluruh item.
2. **Nol Bug Teks Lama:** Pencarian kode pada `resources/js/` mengembalikan `0` temuan untuk `Tim Aziz` hardcoded, `0` temuan untuk `Tarif Ketua & Adv Tim`, `0` temuan untuk em dash (`—`) pada teks UI, `0` temuan `animate-ping`, dan `0` temuan ikon dekoratif `Sparkles`.
3. **Penyederhanaan & Mobile-First:** Seluruh 17 menu memenuhi standar maksimal 1 Primary CTA di header, maksimal 4 kartu KPI, tanpa duplikasi filter/tab sidebar, memiliki kartu mobile (`md:hidden`) untuk setiap tabel utama, dan bebas overflow horizontal pada lebar `360px` dan `390px`.
4. **Verifikasi Teknis:** `npm run build` (`vue-tsc && vite build`) selesai dengan exit code `0`, dan seluruh test suite `php artisan test` lulus 100% tanpa kegagalan maupun test yang dilewati.
