# Technical & UI Simplification Specification (`spec.md`)

**Produk:** Omsetin (Laravel 13 + Inertia.js + Vue 3 TypeScript + Tailwind CSS + Octane/RoadRunner)
**Referensi:** [prd.md](file:///home/moriarty/Documents/report-ads-cs/prd.md)
**Tanggal:** 16 Desember 2026

---

## 1. Prinsip Arsitektur & Batasan Sistem

1. **Octane / RoadRunner Statelessness:** Seluruh cache memoization di service (`AnalyticsService::$localProvinceMemo`, `$localGenericRegionMemo`) wajib dikosongkan pada awal dan akhir setiap eksekusi metode agar tidak terjadi kebocoran memori antar request.
2. **Isolasi Multi-Tim & RBAC:** Tidak ada perubahan yang melonggarkan `TeamScope`, `Controller::resolveScopedTeamId()`, maupun middleware `menu:*` dari `MenuAccessService`.
3. **Kompatibilitas Payload (Additive First):** Penambahan field berbasis Box pada `AnalyticsService` dan controller lain dilakukan secara aditif. Field lama berbasis order tetap dipertahankan agar kompatibel dengan fitur sekunder dan seluruh pengujian eksisting.
4. **Standar Kebersihan UI & Aksesibilitas:**
   - Nol karakter em dash (`—`) di teks UI.
   - Nol ikon dekoratif `Sparkles` dan nol dot animasi `animate-ping`.
   - Tap target interaktif pada layar mobile (`< 768px`) minimal `44 x 44 px`.
   - Kontras warna teks normal minimal WCAG AA `4.5:1` (gunakan minimal `text-slate-600` pada latar putih, hindari `text-slate-400` untuk label penting).
   - Setiap modal mendukung penutupan dengan tombol `Escape` dan fokus tetap terlihat (`:focus-visible`).

---

## 2. Spesifikasi Teknis: Produk & Wilayah Berbasis Box

### 2.1 Definisi Rumus Metrik Box (`app/Services/AnalyticsService.php`)

Seluruh rumus diselaraskan dengan `App\Services\TeamPerformanceService::getMembersScorecard()` agar angka lintas halaman konsisten:

| Metrik | Rumus | Keterangan |
|---|---|---|
| `box_qty` | $\sum \text{box}$ untuk order dengan `shipping_status != 'return'` | Volume Box aktif (terjual & berjalan). Dipakai sebagai dasar ranking utama. |
| `delivered_box` | $\sum \text{box}$ untuk `shipping_status === 'terkirim'` | Box yang sudah diterima pembeli. |
| `in_process_box` | $\sum \text{box}$ untuk `shipping_status` selain `'terkirim'` dan `'return'` | Box masih dalam pengiriman / proses cair / bermasalah. |
| `return_box` | $\sum \text{box}$ untuk `shipping_status === 'return'` | Box yang kembali (retur). |
| `all_box` | `round(box_qty + return_box, 2)` | Total seluruh Box yang tercatat dalam periode filter. |
| `closing_box_O` | $\sum \text{box}$ untuk `closing_type === 'O'` (semua status) | Total Box dari order baru. |
| `closing_box_F` | $\sum \text{box}$ untuk `closing_type` dalam `['F', 'F_DB']` (semua status) | Total Box dari follow up. |
| `closing_box_R` | $\sum \text{box}$ untuk `closing_type` dalam `['R', 'R_DB']` (semua status) | Total Box dari repeat order. |
| `active_closing_box_O/F/R` | Sama seperti di atas khusus `shipping_status != 'return'` | Dipakai pada grafik stacked/grouped agar Box return tidak terhitung dua kali di bar Baru/Repeat dan bar Return. |
| `box_share` | `totalActiveBox > 0 ? round((row.box_qty / totalActiveBox) * 100, 1) : (totalAllBox > 0 ? round((row.all_box / totalAllBox) * 100, 1) : 0.0)` | Kontribusi Box produk/wilayah terhadap keseluruhan periode. |
| `repeat_box_rate` | `all_box > 0 ? round((closing_box_R / all_box) * 100, 1) : 0.0` | Persentase Box Repeat terhadap seluruh Box. |
| `return_box_rate` | `all_box > 0 ? round((return_box / all_box) * 100, 1) : 0.0` | Persentase Box Return terhadap seluruh Box. |
| `province_box_coverage_rate` | `totalAllBox > 0 ? round((filledProvinceBox / totalAllBox) * 100, 1) : 0.0` | Persentase Box yang sudah memiliki data provinsi terisi. |

### 2.2 Kontrak Payload `AnalyticsService::getProductsAndRegionsReport()`

1. **`summary` (penambahan field Box, field order lama tetap dipertahankan):**
   - Baru:
     - `all_box` (`float`), `new_box` (`float`), `followup_box` (`float`), `repeat_box` (`float`)
     - `repeat_box_rate` (`float`), `return_box_rate` (`float`)
     - `province_box_coverage_rate` (`float`)
     - `top_product_box` (`float`, dari produk #1 berdasarkan `box_qty` DESC)
     - `top_repeat_product_box` (`float`, dari produk dengan `closing_box_R` DESC)
     - `top_return_product_box` (`float`, dari produk dengan `return_box` DESC)
     - `top_province_box` (`float`, dari provinsi non-missing #1 berdasarkan `box_qty` DESC)
   - Penyelarasan pemilihan pemenang (`top_*_name`):
     - `top_product_name`: dipilih berdasarkan `box_qty` DESC, tie-break `all_box` DESC, lalu `gross_revenue` DESC.
     - `top_repeat_product_name`: dipilih berdasarkan `closing_box_R` DESC (bila `> 0`), tie-break `gross_revenue` DESC.
     - `top_return_product_name`: dipilih berdasarkan `return_box` DESC (bila `> 0`), tie-break `return_orders` DESC.
     - `top_province_name`: dipilih dari provinsi non-missing berdasarkan `box_qty` DESC, tie-break `all_box` DESC, lalu `gross_revenue` DESC.

2. **`products[]` (per baris produk):**
   - Urutan default (`usort`): `box_qty` DESC -> `all_box` DESC -> `gross_revenue` DESC.
   - Field tambahan: `all_box`, `box_share`, `closing_box_O`, `closing_box_F`, `closing_box_R`, `active_closing_box_O`, `active_closing_box_F`, `active_closing_box_R`, `repeat_box_rate`, `return_box_rate`.
   - Pada kasus order multi-item, tiap item menyumbang `(float) $item->box_qty` ke baris produknya masing-masing. Bila `$order->items` kosong, fallback ke `'Paket Lainnya'` dengan `(float) $order->total_box`.

3. **`regions.{province|city|subdistrict}[]` (per baris wilayah):**
   - Urutan default (`usort`): `is_missing` ASC -> `box_qty` DESC -> `all_box` DESC -> `gross_revenue` DESC.
   - Field tambahan: `all_box`, `box_share`, `closing_box_O`, `closing_box_F`, `closing_box_R`, `active_closing_box_O`, `active_closing_box_F`, `active_closing_box_R`, `repeat_box_rate`, `return_box_rate`, `top_product_box`.
   - Perbaikan `top_product` per wilayah:
     - Akumulasi `$map[$key]['product_boxes'][$label] += (float) $item->box_qty` untuk **semua** `$order->items` non-return (dan fallback `$map[$key]['product_boxes_all'][$label]` jika semua order di wilayah tersebut return).
     - `arsort` berdasarkan total Box sehingga `top_product` dan `top_product_box` merepresentasikan produk dengan Box terbanyak di wilayah tersebut, bukan sekadar item pertama per order.

4. **`charts` (`AnalyticsService::buildChartsPayload()`):**
   - Tambahan array berbasis Box (dipakai langsung oleh `ProductsRegions.vue`):
     - `productLabels` (Top 10 produk berdasarkan `box_qty`)
     - `productNewAndFuBox`: `round(active_closing_box_O + active_closing_box_F, 2)`
     - `productRepeatBox`: `round(active_closing_box_R, 2)`
     - `productReturnBox`: `round(return_box, 2)`
     - `provinceLabels` (Top 10 provinsi non-missing berdasarkan `box_qty`)
     - `provinceBox`: `round(box_qty, 2)` (Box aktif)
     - `provinceRepeatBox`: `round(active_closing_box_R, 2)`
     - `provinceReturnBox`: `round(return_box, 2)`
   - Key lama (`productNewAndFu`, `productRepeat`, `productReturn`, `provinceOrders`, `provinceRepeat`, `provinceReturn`) tetap disertakan untuk kompatibilitas mundur.

### 2.3 Rancangan UI Baru `resources/js/Pages/Analytics/ProductsRegions.vue`

1. **Header & Filter Ringkas:**
   - Judul: `Produk & Wilayah`, subjudul 1 baris: `Peringkat penjualan produk, repeat, retur, dan sebaran daerah dalam satuan Box.`
   - Mobile (`< md`): tampilkan `MetaDateRangePicker` + tombol `Filter` (`min-h-[44px]`) dengan badge jumlah filter aktif yang membuka panel filter collapsible (Tim, Advertiser, CS, Tipe Closing).
   - Desktop (`>= md`): filter rapi dalam 1 baris. Hapus karakter em dash pada opsi tipe closing (`O: Order Baru`, `F: Follow Up`, `R: Repeat`, `F-DB: FU Database`, `R-DB: Repeat DB`).
2. **4 Kartu KPI Berbasis Box:**
   - Kartu 1: **Produk Terlaris** (`top_product_name`, angka utama `formatBox(top_product_box) Box`, sekunder: `unique_products_count varian · formatPv(total_pv) PV`).
   - Kartu 2: **Repeat Tertinggi (Box)** (`top_repeat_product_name`, angka utama `formatBox(repeat_box) Box`, sekunder: `repeat_box_rate% dari total Box`).
   - Kartu 3: **Wilayah Terbanyak** (`top_province_name`, angka utama `formatBox(top_province_box) Box`, sekunder: `unique_provinces_count provinsi · province_box_coverage_rate% Box terisi`).
   - Kartu 4: **Omset & Retur Box** (angka utama `formatFullCurrency(gross_revenue)`, sekunder: `Retur formatBox(return_box) Box (return_box_rate%)` + `BoxStatusPills` ringkas).
3. **2 Tab Utama + 1 Grafik Kontekstual Collapsible:**
   - Bar tab: **`Analisa Produk (N)`** | **`Persebaran Wilayah (N)`**, di sisi kanan terdapat tombol toggle **`Lihat Grafik` / `Tutup Grafik`** (default tertutup di mobile agar daftar langsung terlihat, dapat dibuka dengan 1 klik).
   - Saat grafik dibuka:
     - Di tab `Produk`: tampilkan grafik **Top 10 Produk (Box: Baru/FU vs Repeat vs Return)** dengan sumbu Y `box` dan tooltip `X Box`.
     - Di tab `Wilayah`: tampilkan grafik **Top 10 Provinsi (Box Aktif vs Repeat vs Return)** dengan sumbu Y `box` dan tooltip `X Box`.
4. **Tabel Desktop (`hidden md:block`) + Kartu Mobile Otomatis (`md:hidden`):**
   - Hapus `ViewModeToggle` manual agar antarmuka tidak membingungkan.
   - Default `productSort = 'box_qty'`, `regionSort = 'box_qty'`.
   - Opsi urut Produk: `Box Terbanyak`, `Total PV`, `Omset Tertinggi`, `Repeat (Box)`, `Return (Box)`, `Gross Profit`.
   - Opsi urut Wilayah: `Box Terbanyak`, `Repeat (Box)`, `Return (Box)`, `Omset Tertinggi`.
   - Kolom tabel Produk (6 kolom bersih): `#`, `Produk / Paket`, `Box & PV` (angka utama `X Box (Y%)`, sekunder `Z PV · N order` + `BoxStatusPills`), `O / F / R (Box)`, `Repeat & Return (%)`, `Omset & Profit`.
   - Kolom tabel Wilayah (6 kolom bersih): `#`, `Wilayah`, `Box & Pembeli` (angka utama `X Box (Y%)`, sekunder `N pembeli · M order` + `BoxStatusPills`), `Repeat & Return (Box)`, `Produk Terlaris (Box)`, `Omset & Profit`.

---

## 3. Spesifikasi Pola Penyederhanaan UI Bersama (Design System Patterns)

Komponen atau pola bersama berikut dipakai konsisten di seluruh menu agar pengalaman pengguna seragam:

1. **Komponen Baru `resources/js/Components/ActionMenuDropdown.vue` (ringan, aksesibel):**
   - Membungkus aksi sekunder halaman di balik tombol `Opsi Lain` (`min-h-[44px]` di mobile, `min-h-[36px]` di desktop, mendukung `Escape` dan klik di luar untuk menutup, ARIA `aria-expanded` & `aria-haspopup`).
   - Dipakai di: `Ads/DailyAnalysis.vue`, `Returns/Index.vue`, dan tempat lain yang punya >2 aksi header.
2. **Standar Filter Mobile Collapsible:**
   - Pola seragam seperti `Orders/Index.vue`: baris pertama mobile berisi kolom paling sering dipakai (Pencarian atau Tanggal) + tombol `Filter` (`min-h-[44px]`) dengan indikator jumlah filter aktif. Filter sekunder muncul saat tombol diketuk.
3. **Standar Tabel Responsif (`hidden md:block` + `md:hidden`):**
   - Menghilangkan ketergantungan pada `ViewModeToggle` manual di halaman yang sebelumnya memaksa user memilih mode tabel/kartu (`ProductsRegions.vue`, `Cs/Activity.vue`). Desktop menampilkan tabel ringkas berjarak lega; mobile otomatis menampilkan kartu yang mudah disentuh.
4. **Standar Pembersihan Visual Global:**
   - Ganti semua em dash (`—`) di UI menjadi `:`, `-`, atau tanda koma/kurung natural.
   - Hapus impor dan pemakaian ikon `Sparkles` di tombol/heading AI (`Ads/DailyAnalysis.vue`, `DailyAnalysisAiModal.vue`, `Orders/AiImport.vue`, `Orders/BatchCreate.vue`, `Orders/Create.vue`, `Returns/Index.vue`, `Guide/TutorialFaq.vue`), ganti dengan ikon fungsional yang relevan (`ClipboardPaste`, `FileUp`, `Wand2` dihindari; gunakan `FileText`, `Upload`, `SlidersHorizontal`, `Layers`).
   - Hapus `animate-ping` pada `Dashboard/Index.vue`.

---

## 4. Spesifikasi Detail Per Menu (Semua 17 Menu)

### 4.1 Grup Utama & Order

1. **Dashboard (`resources/js/Pages/Dashboard/Index.vue`):**
   - Hapus `animate-ping` pada badge `Performa Untung / Buntung`.
   - Padatkan 11 blok ringkasan atas menjadi 2 lapis bersih:
     - Lapis 1: Banner Laba Bersih (`Net Profit`, `Gross Profit`, `Spend Iklan + PPN`, `ROAS`).
     - Lapis 2: 4 Kartu KPI utama: `Total Omset` (sub: HPP & Ongkir/COD ringkas), `Total Box & PV` (menampilkan `total_box` + `BoxStatusPills` Terkirim/Proses/Return terintegrasi langsung tanpa 3 kartu tambahan terpisah), `Spend Iklan + PPN` (sub: CPL & total chat), `Piutang COD & Retur` (sub: `pending_payout_total` & kerugian return).
   - Hilangkan 2 strip duplikat (3 kartu Box strip terpisah + 3 kolom operational costs) atau lipat rincian biaya ke footer kartu/strip tipis 1 baris yang tenang.
   - Tambahkan tampilan kartu mobile (`md:hidden`) untuk `Daftar Transaksi Terbaru` agar nyaman di HP.

2. **Daftar Order (`resources/js/Pages/Orders/Index.vue`, `app/Http/Controllers/OrderController.php`):**
   - Header: pertahankan 1 tombol utama `Input Order` (`orders.ai-import`); hapus tombol duplikat `Upload Excel` (karena tab `Excel` sudah ada langsung di `OrderInputModeTabs` saat masuk `Input Order`).
   - Filter bar: hapus dropdown `<select v-model="status">` karena sudah terwakili oleh 1-Click Status Pills (`Semua`, `Dalam Proses`, `Terkirim`, `Return`, `Bermasalah`, `Proses Cair`). Sisakan dropdown `Pencairan`, `Advertiser`, `CS`, dan `Tanggal` (terlipat di mobile drawer).
   - KPI Cards: padatkan dari 5 kartu menjadi **4 kartu**: `Total Box & Order` (**Box** sebagai angka utama + `BoxStatusPills` + total PV + jumlah order sekunder), `Omset & Margin`, `Gross Profit & JD` (info `Siap Cair` / `Cair`), `Kirim Sukses & COD`.
   - Tab `Rekap Harian`: tambahkan tampilan kartu mobile (`md:hidden`) per tanggal dengan tombol `Buka Detail` (`min-h-[44px]`) yang mengekspansi `OrdersDataTable` (yang sudah punya kartu mobile).
   - Grafik tren (collapsible): ubah sumbu/seri volume dari `Paket` menjadi `Box` (dengan info order di tooltip).

3. **Input Order (`Orders/AiImport.vue`, `ExcelImport.vue`, `BatchCreate.vue`, `Create.vue`):**
   - `AiImport.vue`:
     - Pindahkan bar koneksi `9Router` + input Base URL/Model/API Key menjadi tombol kecil `"Pengaturan AI"` di pojok kanan panel (hanya ditampilkan untuk peran pengelola/Owner/Finance atau yang punya akses `canManageAiSettings`). CS pemula langsung melihat kotak tempel chat WA, pilihan Tim/CS, tombol utama **`Analisa dengan AI`**, dan tombol sekunder **`Ekstrak Otomatis`**.
     - Hapus em dash & ikon `Sparkles`.
   - `ExcelImport.vue`:
     - Bersihkan em dash; jadikan pilihan filter sheet/opsi lanjutan rapi dalam panel collapsible agar langkah utama tetap 3 langkah jelas (`Pilih File` -> `Preview` -> `Impor`).
   - `BatchCreate.vue`:
     - Set `showDefaultBar` default `false` (dapat dibuka lewat tombol `Atur Nilai Default`), bersihkan em dash & `Sparkles`.
   - `Create.vue`:
     - Bersihkan em dash & `Sparkles`, jaga input mobile `min-h-[44px]`.

4. **Tracker Return (`resources/js/Pages/Returns/Index.vue`):**
   - Header: 1 Primary CTA **`Catat Return`** (`bg-indigo-600`), 1 Secondary button **`Upload / AI Return`** (ikon `Upload`, bukan `Sparkles`), dan 1 `ActionMenuDropdown` (`Opsi Lain`) berisi `Tarik Order Return` (dengan badge angka bila `unsyncedReturnOrdersCount > 0`) dan `Ekspor CSV`.
   - Pertahankan kartu mobile yang sudah ada, pastikan seluruh tap target `>= 44px`.

5. **Report Chat CS (`resources/js/Pages/Cs/Activity.vue` & `app/Http/Controllers/CsReportController.php`):**
   - Hilangkan tab switcher duplikat (`Report Chat Harian CS` vs `WA Business`) karena kedua menu sudah terpisah jelas di sidebar. Route `/cs-activity` fokus penuh pada Report Chat CS; route `/wa-business` fokus penuh pada WA Business.
   - KPI Cards: tampilkan `Chat Masuk CS`, `Closing Box & Order` (menonjolkan **Box** + order sekunder), dan `Closing Rate CS`.
   - Riwayat laporan: otomatis kartu mobile (`md:hidden`) + tabel desktop (`hidden md:block`), hapus `ViewModeToggle` manual.

6. **WA Business (`resources/js/Pages/Cs/Activity.vue` mode `/wa-business` & `CsWhatsappPanel.vue`):**
   - Saat route adalah `cs-activity.wa.workspace` (`/wa-business`), sembunyikan datepicker & filter CS di header atas yang sebenarnya milik tab `Report Chat CS` (karena `CsWhatsappPanel` sudah memiliki kontrol tanggal dan CS sendiri yang relevan).
   - Pastikan judul halaman bersih (`WA Business & Kontak`) tanpa teks/tab lintas halaman.

### 4.2 Grup Iklan & Keuangan

7. **Spend Iklan (`resources/js/Pages/Ads/DailyAnalysis.vue`):**
   - **Perbaikan bug:** Ganti judul hardcoded `Rekap Spend Harian, Penjualan & Rincian CS per Advertiser • Tim Aziz` (baris 549) dan fallback `'Tim Aziz'` (baris 267) dengan nama tim aktif (`activeTeamLabel`, misalnya nama tim terpilih atau `'Semua Tim'`).
   - Header: ganti 3 tombol warna penuh menjadi **1 Primary CTA (`Catat Spend`)** + `ActionMenuDropdown` (`Opsi Input`) berisi `Paste Chat / AI Iklan` dan `Input Batch Iklan` (tanpa gradien & tanpa `Sparkles`).
   - Filter bar: bungkus dalam pola mobile collapsible drawer (`Filter`).
   - Baris Advertiser: kurangi tumpukan 4 badge mini (`9px`) menjadi maksimal 2 label jelas (`Peran/Tarif` + `Pola CS`). Ganti em dash pada judul sub-tabel `Table CS Penangan — {{ adv.name }}` menjadi `CS Penangan: {{ adv.name }}`.
   - Grafik: tambahkan tombol toggle `Lihat Grafik` agar tabel utama cepat diakses.
   - Mobile cards (`md:hidden`): tambahkan tampilan kartu mobile untuk `Rekap Advertiser` (dengan tombol expand CS) dan `Log Harian Spend Iklan`.

8. **Rekon COD & Pengiriman Bonus (`Finance/CodReconciliation.vue`, `Finance/BonusShipments.vue`):**
   - Tambahkan bar tab navigasi di bagian atas kedua halaman: **`Rekonsiliasi COD`** (`finance.cod-reconciliation`) | **`Pengiriman Bonus`** (`finance.bonus-shipments`) sehingga halaman Bonus mudah ditemukan dan konsisten dengan status aktif menu sidebar `Rekon COD`.
   - Pada `CodReconciliation.vue`: hapus 4 pil status duplikat di atas filter (karena 4 kartu KPI di atasnya sudah merupakan tombol filter status interaktif dengan ring aktif yang jelas). Berikan label petunjuk singkat `"Klik kartu untuk menyaring status"` atau badge aktif `Dipilih` pada kartu terpilih.
   - Tambahkan tampilan kartu mobile (`md:hidden`) pada tabel `Daftar Tagihan COD` (termasuk checkbox pilih batch & tombol aksi) dan pada tabel `Daftar Antrian Bonus` (`BonusShipments.vue`).

### 4.3 Grup Performa & Master

9. **Komparasi Tim (`resources/js/Pages/Performance/TeamsComparison.vue`, `app/Http/Controllers/TeamPerformanceController.php`):**
   - Ringkas 5 kartu KPI menjadi **4 kartu KPI**: `Total Box & PV` (angka utama **Box** + `BoxStatusPills` + jumlah advertiser & order sekunder), `Total Omset`, `Spend Iklan + PPN` (sub: Chat & CPL), `Net Profit & ROAS` (sub: Return Box %). (Top Advertiser #1 sudah langsung menonjol di kartu/baris #1.)
   - Pisahkan 2 daftar besar menjadi **2 Tab (`Peringkat Advertiser` \| `Ringkasan Tim`)** dan jadikan bagian grafik collapsible (`Lihat Grafik`).
   - Ubah grafik volume kedua dari `Closing Order` ke **`Closing Box`** (tambahkan `boxes` di `chartData` controller) serta tampilkan **Box** sebagai angka volume utama di kartu & tabel Advertiser/Tim.
   - Kurangi badge mini per baris tabel advertiser maksimal 2 badge; ganti bar gradien kartu tim #1 menjadi warna solid indigo.

10. **Scorecard CS (`resources/js/Pages/Performance/MemberScorecard.vue`):**
    - **Perbaikan bug:** Ganti hardcoded `'CS Pool Tim Aziz'` (baris 152) menjadi `'CS Pool Tim'`.
    - Ringkas 5 kartu KPI menjadi **4 kartu KPI**: `Total Closing Box` (dengan breakdown `O / F / R` Box dan `BoxStatusPills` ringkas di dalamnya), `Omset Closing`, `Gross Profit CS`, dan `Rasio Return Box`.
    - Pisahkan konten utama menjadi **2 Tab (`Peringkat CS` \| `Rekap PV Penjual`)** dan jadikan 2 grafik CS collapsible (`Lihat Grafik`) agar halaman tidak terlalu panjang.
    - Tambahkan tampilan kartu mobile (`md:hidden`) untuk tabel `Rekap PV Penjual`.

11. **Produk & Wilayah (`Analytics/ProductsRegions.vue`):**
    - Mengikuti spesifikasi lengkap pada **Bagian 2** di atas.

12. **Kelola Tim (`Teams/Index.vue`, `Teams/Show.vue`, `TeamController.php`):**
    - `Teams/Index.vue`: ganti bar gradien dekoratif dengan bar status solid (`bg-indigo-600` untuk aktif, `bg-slate-300` untuk nonaktif); tambahkan ringkasan `total_box` di samping `orders_count`.
    - `Teams/Show.vue`: persingkat teks badge peran menjadi label pendek jelas (`Ketua Tim`, `Finance`, `JD Aktif`, `Advertiser`, `CS`) + subteks tarif (`Entry Dealer` / `Tagihan JD`); tambahkan tampilan kartu mobile (`md:hidden`) untuk daftar anggota dan tombol toggle JD (`min-h-[44px]`).

13. **Katalog Produk (`Products/Index.vue`):**
    - **Perbaikan bug label harga:**
      - Kolom `Junior Dealer` subteks: `Tarif Advertiser & JD` (bukan `Tarif JD • Modal Sendiri`).
      - Kolom `Entry Dealer` subteks: `Khusus Ketua Tim / Upline` (bukan `Tarif Ketua & Adv Tim`).
      - Margin Kotor: `Adv/JD:` dan `Ketua:` (bukan `JD:` dan `Tim:`).
    - Pisahkan 2 tabel panjang ke dalam **2 Tab (`Paket Bundling` \| `Base SKU Gudang`)**.
    - Tambahkan kartu mobile (`md:hidden`) untuk daftar paket dan base SKU termasuk tombol ubah PV yang nyaman disentuh (`min-h-[44px]`).

14. **Log Aktivitas (`ActivityLogs/Index.vue`):**
    - Ringkas filter bar: mobile menggunakan input search + tombol `Filter` drawer; desktop 1 baris bersih dengan debounce pencarian (tanpa tombol `Terapkan` manual yang redundant).
    - Hapus tampilan kode `action` snake_case mentah dari sel tabel utama (tampilkan hanya di modal Detail).
    - Tambahkan kartu mobile (`md:hidden`) untuk daftar log.

### 4.4 Grup Bantuan, Akun, Super Admin & Navigasi Global

15. **Tutorial & FAQ (`Guide/TutorialFaq.vue`):**
    - Bersihkan seluruh em dash (`—`) dan ikon `Sparkles`.
    - Perbarui teks panduan peran & FAQ untuk `Produk & Wilayah` (menjelaskan perhitungan berbasis Box), `Scorecard CS` (Box), dan `Rekon COD & Bonus`.

16. **Profil & Keamanan (`Profile/Edit.vue`, `Profile/Partials/DeleteUserForm.vue`):**
    - Ganti banner gelap gradien dengan kartu ringkasan akun bersih tanpa dekorasi berlebihan.
    - Kelompokkan 5 panel panjang menjadi **2 Tab (`Profil & Tim` \| `Keamanan & Sesi`)** agar lebih ringkas di desktop dan mobile.
    - Hapus em dash pada `DeleteUserForm.vue` (`Zona Berbahaya: Hapus Akun`).

17. **Hak Akses Menu (`Admin/MenuAccess.vue`, `MenuAccessService.php`):**
    - Persingkat label tab menjadi `Per Peran` dan `Per User (N)`.
    - Tambahkan kartu mobile (`md:hidden`) untuk tab `Per User`.
    - Perbarui deskripsi menu di `MenuAccessService::menuDefinitions()` (`analytics_products_regions`: `Analisa produk terlaris, repeat, return, dan sebaran wilayah berbasis Box`; `performance_members`: `Scorecard performa CS dan PV penjual berbasis Box`).

18. **Navigasi Global (`AuthenticatedLayout.vue`):**
    - Pertahankan seluruh 17 menu dalam 4 grup logis + grup Super Admin, namun rapikan badge sidebar pada mode Pure CS (hilangkan badge warna-warni bila tidak fungsional; cukup pisahkan grup `Menu Kerja` dan `Pantau`).
    - Pastikan tombol tutup drawer mobile (`X`) dan tombol logout memenuhi standar tap target `44 x 44 px` dan mendukung tombol `Escape` untuk menutup drawer mobile serta dropdown profil.

---

## 5. Rencana Pengujian & Verifikasi

1. **Automated Feature & Unit Tests (`php artisan test`):**
   - Perbarui & perluas `tests/Feature/CsActivityAndAnalyticsTest.php`:
     - Tambah test `test_products_and_regions_analytics_ranks_and_calculates_rates_by_box_not_order`:
       - Order 1: Produk A (`2 Box` atau `3 Box`), Jawa Tengah, status `terkirim`, tipe `O`.
       - Order 2 & Order 3: Produk B (`1 Box` x 2 order = `2 Box`), Jawa Barat, 1 `terkirim` (`O`) & 1 `terkirim` (`R`).
       - Order 4: Produk C (`2 Box`), Jawa Timur, status `return`.
       - Verifikasi: Produk A (`3 Box`, 1 order) menang di atas Produk B (`2 Box`, 2 order); Jawa Tengah (`3 Box`, 1 order) menang di atas Jawa Barat (`2 Box`, 2 order); `box_share`, `repeat_box_rate`, `return_box_rate`, `top_product_box`, dan `charts.*Box` terhitung tepat!
     - Test multi-item order untuk `top_product` per wilayah (memastikan seluruh item dijumlahkan Box-nya, bukan item pertama saja).
   - Jalankan seluruh test suite: `php artisan test` (0 failures, 0 skipped).
2. **TypeScript & Asset Build:**
   - `npm run build` (`vue-tsc && vite build`) harus lulus dengan exit code `0`.
3. **Audit Kebersihan Kode UI:**
   - Grep `resources/js/Pages/` dan `resources/js/Components/` untuk memverifikasi:
     - `0` em dash (`—`) pada teks UI.
     - `0` hardcoded `Tim Aziz`.
     - `0` `animate-ping` dekoratif dan `0` ikon `Sparkles`.
     - `0` label lama `Tarif Ketua & Adv Tim`.
4. **Cek Responsivitas & Aksesibilitas:**
   - Cek layout pada `360px`, `768px`, dan `1280px` serta navigasi keyboard (`Tab`, `Enter`, `Escape` pada modal/dropdown/mobile drawer).

