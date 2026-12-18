<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import {
    BookOpen,
    HelpCircle,
    Search,
    ChevronDown,
    ChevronUp,
    FileText,
    Layers,
    Plus,
    MessageSquare,
    MessageSquareCheck,
    Wallet,
    CircleDollarSign,
    Users,
    CheckCircle2,
    Copy,
    Check,
    ArrowRight,
    ClipboardList,
    MapPinned,
    History,
    ShieldCheck,
} from 'lucide-vue-next';

const props = defineProps<{
    userRole?: string;
    permissions?: Record<string, any> | null;
    bundlesCount?: number;
    sampleBundle?: {
        code: string;
        name: string;
        selling_price: number | string;
        entry_dealer_cogs: number | string;
        junior_dealer_cogs: number | string;
    } | null;
}>();

const page = usePage();
const effectivePermissions = computed(() => props.permissions || (page.props as any).auth?.permissions || {});

const sampleWaChat = `INPUT KE ID AZIZ

✨Nama : Sengko Sasuki
✨Usia : 45 tahun
✨Alamat lengkap : Jl. Ongko Juru, RT 01

TELEPON DULU SEBELUM DI ANTAR
✨Kecamatan: Kahayan Tengah
✨Kabupaten/Kota : Kabupaten Pulang Pisau
✨Provinsi : Kalimantan Tengah
✨Kode Pos : 74861
✨No HP : 082351950042
✨Transfer bank : COD
✨Pesanan: 1 Box Coffiy

J&T EXPRESS COD FREE ONGKIR Rp57.000

Total Rp659.000

Tanya Deva
Ibra

(O) 9319
25 November 2026`;

const copiedSample = ref(false);
function copySampleChat() {
    navigator.clipboard?.writeText(sampleWaChat);
    copiedSample.value = true;
    setTimeout(() => { copiedSample.value = false; }, 2000);
}

type GuideRoleKey = 'cs' | 'advertiser' | 'finance' | 'owner';

function resolveInitialRole(): GuideRoleKey {
    const p = effectivePermissions.value;
    if (props.userRole === 'owner' || p?.team_role === 'leader') return 'owner';
    if (props.userRole === 'accounting' || p?.team_role === 'finance') return 'finance';
    if (p?.is_advertiser) return 'advertiser';
    return 'cs';
}

const activeRole = ref<GuideRoleKey>(resolveInitialRole());

const roleWorkflows: Record<GuideRoleKey, {
    label: string;
    desc: string;
    steps: { title: string; detail: string; routeName: string; cta: string }[];
}> = {
    cs: {
        label: 'CS / Admin Order',
        desc: 'Porsi akun CS: input order milik sendiri dan catat jumlah chat masuk harian.',
        steps: [
            {
                title: '1. Input Order (Sesuai Porsi CS Sendiri)',
                detail: 'Salin chat closing WhatsApp ke menu Paste Chat WA, atau pakai Tabel Banyak / Form Satuan. Nama CS otomatis terkunci ke akun Anda, dan lengkapi Provinsi/Kota agar analisa daerah akurat.',
                routeName: 'orders.ai-import',
                cta: 'Buka Input Order',
            },
            {
                title: '2. Isi Report Chat Harian CS',
                detail: 'Setiap hari buka Report Chat CS -> masukkan jumlah Chat Masuk Baru. Sistem otomatis menghitung Closing Rate CS (%) dibanding orderan Anda.',
                routeName: 'cs-activity.index',
                cta: 'Isi Report Chat CS',
            },
            {
                title: '3. Cek Tarif Paket, COD & Daerah Terlaris',
                detail: 'Cek harga paket & isi box di Katalog Produk, pantau status COD di Rekon COD (menampilkan semua order tim), serta lihat produk paling repeat di Produk & Wilayah.',
                routeName: 'analytics.products-regions',
                cta: 'Lihat Produk & Wilayah',
            },
        ],
    },
    advertiser: {
        label: 'Advertiser & Junior Dealer',
        desc: 'Porsi akun Advertiser / JD: input spend iklan & order milik sendiri, serta pantau ROAS, wilayah paling laris, dan saldo pencairan JD.',
        steps: [
            {
                title: '1. Input Spend Iklan Harian, Batch, atau Paste Chat / AI',
                detail: 'Di menu Spend Iklan, catat Spend Sebelum Pajak (PPN 1% otomatis) dan jumlah chat iklan harian khusus akun Anda, baik per hari, Input Batch, maupun tempel chat laporan WA banyak hari sekaligus lewat Paste Chat / AI Iklan.',
                routeName: 'ads.daily-analysis',
                cta: 'Buka Spend Iklan',
            },
            {
                title: '2. Input Order & Cek Rekon COD Porsi Sendiri',
                detail: 'Saat input order, kolom pengiklan otomatis terkunci ke akun Anda (plus CS ke Anda bila mode CS Mandiri). Di Rekon COD, tampilan default langsung memfilter paket COD milik Anda.',
                routeName: 'finance.cod-reconciliation',
                cta: 'Buka Rekon COD',
            },
            {
                title: '3. Khusus JD Modal Sendiri: Update Status & Tandai Pencairan',
                detail: 'Di menu Daftar Order, akun JD dapat langsung memperbarui status pengiriman dan menandai order berstatus Terkirim menjadi "Tandai Cair / Sudah TF" untuk porsi akunnya sendiri.',
                routeName: 'orders.index',
                cta: 'Buka Daftar Order',
            },
            {
                title: '4. Evaluasi Produk, Daerah & Kinerja CS',
                detail: 'Gunakan menu Produk & Wilayah untuk melihat daerah asal pembeli terbanyak, lalu cek Scorecard CS untuk membandingkan Closing Rate tiap CS.',
                routeName: 'analytics.products-regions',
                cta: 'Analisa Produk & Wilayah',
            },
        ],
    },
    finance: {
        label: 'Finance Tim & Akuntansi',
        desc: 'Akses kelola penuh dalam tim: edit & hapus data transaksi, verifikasi spend iklan, rekonsiliasi dana COD ekspedisi, dan transfer profit JD.',
        steps: [
            {
                title: '1. Verifikasi Spend Iklan & Hapus Duplikat',
                detail: 'Cocokkan input spend iklan harian para Advertiser dengan tagihan kartu/BM di menu Spend Iklan, lalu klik Verifikasi (atau ubah/hapus bila ada salah input).',
                routeName: 'ads.daily-analysis',
                cta: 'Cek Spend Iklan',
            },
            {
                title: '2. Rekonsiliasi Dana COD Masuk Ekspedisi',
                detail: 'Buka Rekon COD (default menampilkan semua order tim), pilih order yang dananya sudah cair dari ekspedisi, lalu jalankan Rekon Batch untuk mencocokkan kas masuk.',
                routeName: 'finance.cod-reconciliation',
                cta: 'Buka Rekon COD',
            },
            {
                title: '3. Transfer Pencairan Profit Junior Dealer',
                detail: 'Di Daftar Order (filter Pencairan: Siap Cair • JD), pilih order JD yang sudah Terkirim lalu klik "Tandai Cair" beserta nomor referensi & catatan transfernya.',
                routeName: 'orders.index',
                cta: 'Kelola Pencairan JD',
            },
            {
                title: '4. Edit / Audit Order & Cek Log Aktivitas',
                detail: 'Finance memiliki izin penuh mengubah status kirim, metode bayar, CRM, region customer, atau menghapus order di Daftar Order, serta memantau seluruh jejak perubahan di Log Aktivitas.',
                routeName: 'activity-logs.index',
                cta: 'Buka Log Aktivitas',
            },
        ],
    },
    owner: {
        label: 'Owner & Ketua Tim (Dealer)',
        desc: 'Kontrol penuh bisnis & tim: pantau laba bersih setelah iklan, atur status JD vs Modal Tim, cek audit log, dan analisa produk/wilayah.',
        steps: [
            {
                title: '1. Pantau Laba Bersih & Arus Kas di Dashboard',
                detail: 'Lihat total Omset, Profit Kotor, Spend Iklan + PPN, hingga Net Profit dalam 1 layar dan gunakan pemilih Tim di pojok kiri atas.',
                routeName: 'dashboard',
                cta: 'Buka Dashboard',
            },
            {
                title: '2. Kelola Anggota & Status Junior Dealer',
                detail: 'Masuk ke Kelola Tim -> Detail Tim untuk melihat peran (Dealer, Finance, Adv Modal Tim, JD Modal Sendiri, CS) dan mengubah status JD.',
                routeName: 'teams.index',
                cta: 'Buka Kelola Tim',
            },
            {
                title: '3. Analisa Produk, Repeat, Return & Daerah Terlaris (Berbasis Box)',
                detail: 'Buka Produk & Wilayah untuk mengetahui produk terlaris berdasarkan jumlah Box, persentase Repeat Box (R), produk dan daerah rawan Return Box, serta sebaran Provinsi/Kota.',
                routeName: 'analytics.products-regions',
                cta: 'Analisa Produk & Wilayah',
            },
            {
                title: '4. Audit Kepatuhan Tim di Log Aktivitas & Scorecard',
                detail: 'Pantau aktivitas login, input order, spend iklan, dan report chat CS di Log Aktivitas, serta bandingkan Closing Rate CS di Scorecard CS.',
                routeName: 'activity-logs.index',
                cta: 'Buka Log Aktivitas',
            },
        ],
    },
};

const searchQuery = ref('');
const selectedCategory = ref('semua');
const openFaqIndex = ref<number | null>(0);

const faqCategories = [
    { key: 'semua', label: 'Semua Topik' },
    { key: 'input', label: 'Input Order & AI' },
    { key: 'cs', label: 'CS & Report Chat' },
    { key: 'analisa', label: 'Produk & Wilayah' },
    { key: 'keuangan', label: 'Spend, COD & Keuangan' },
    { key: 'jd', label: 'Advertiser vs JD' },
    { key: 'akun', label: 'Peran, Google & Audit' },
];

const faqs = [
    {
        category: 'input',
        q: 'Apa bedanya "Ekstrak Otomatis" dan "Analisa dengan AI" saat Input Order?',
        a: 'Ekstrak Otomatis memproses format chat WA standar secara instan di server tanpa memotong kuota AI, kuat hingga ratusan order sekaligus. Sementara Analisa dengan AI berguna kalau format chat berantakan atau tidak beraturan karena AI akan menebak struktur teksnya.',
    },
    {
        category: 'input',
        q: 'Berapa maksimal order yang aman dimasukkan dalam 1 kali tempel pada Mode AI?',
        a: 'Jumlah paling aman untuk Mode AI adalah 15 – 25 order per sekali tempel agar jawaban JSON AI tidak terpotong batas output LLM atau terkena batas waktu server. Jika punya puluhan hingga ratusan chat berformat rapi, gunakan tombol Ekstrak Otomatis.',
    },
    {
        category: 'input',
        q: 'Apakah Provinsi, Kota/Kabupaten, dan Kecamatan wajib diisi saat Input Order manual?',
        a: 'Tidak wajib untuk menyimpan transaksi awal, namun sangat disarankan diisi (atau dibiarkan terisi otomatis dari Paste Chat WA) agar halaman Analisa Produk & Wilayah bisa memetakan daerah terbanyak order dan daerah rawan retur secara akurat. Di Form Satuan kolom ini ada di bagian Detail Tambahan, sedangkan di Tabel Banyak sudah tersedia langsung di kolom Pelanggan.',
    },
    {
        category: 'cs',
        q: 'Untuk apa akun CS selain melihat dan input order?',
        a: 'Akun CS memiliki dua fungsi kerja utama: (1) Input order sesuai porsi CS-nya sendiri, dan (2) Mengisi Report Chat Harian CS di menu Report Chat CS agar Closing Rate CS (Order ÷ Chat Masuk) terukur di Scorecard CS.',
    },
    {
        category: 'cs',
        q: 'Mengapa tombol Edit, Hapus, Status Kirim, dan Checklist CRM (O/R/F/F-DB) tidak bisa diklik oleh CS/Adv/JD?',
        a: 'Untuk menjaga integritas laporan keuangan dan audit transaksi, hanya Finance Tim, Ketua Tim (Dealer), Akuntansi, dan Owner yang dapat mengubah nominal/status order, memverifikasi spend iklan, atau menghapus transaksi.',
    },
    {
        category: 'analisa',
        q: 'Bagaimana cara melihat produk mana yang paling laris, tinggi repeat, dan banyak return?',
        a: 'Buka menu Produk & Wilayah di sidebar. Sistem meranking semua produk dan wilayah berdasarkan jumlah Box terjual (bukan jumlah order), lengkap dengan porsi Box O/F/R, Repeat Rate Box (%), Return Box & Return Rate Box (%), hingga Gross Profit & Margin (%) per produk.',
    },
    {
        category: 'analisa',
        q: 'Bagaimana sistem menangani penulisan provinsi yang disingkat seperti "Jabar" atau "Kalsel"?',
        a: 'Di halaman Produk & Wilayah, sistem otomatis menyatukan singkatan umum provinsi Indonesia (misalnya Jabar → Jawa Barat, Jateng → Jawa Tengah, Jatim → Jawa Timur, Kalsel → Kalimantan Selatan, DIY → DI Yogyakarta) agar peringkat daerah tidak terpecah.',
    },
    {
        category: 'keuangan',
        q: 'Bagaimana cara menginput Spend Iklan banyak tanggal sekaligus lewat AI / Paste Chat WA?',
        a: 'Buka menu Spend Iklan lalu klik tombol "Paste Chat / AI Iklan". Tempel laporan chat WA multi-tanggal (misal "Report iklan dan chat Aziz", lalu baris Tanggal, Total spend iklan, Total chat per hari). Gunakan Ekstrak Otomatis untuk format standar agar instan & gratis atau Analisa dengan AI untuk format teks bebas, cek tabel preview, lalu klik Simpan Semua.',
    },
    {
        category: 'keuangan',
        q: 'Mengapa menu "Budget Iklan" sekarang bernama "Spend Iklan" dan bagaimana cara hitungnya?',
        a: 'Penamaan diseragamkan menjadi Spend Iklan agar langsung mencerminkan biaya iklan aktual harian (Spend Sebelum Pajak + otomatis PPN 1% menjadi Total Spend + PPN) beserta Total Chat iklan untuk menghitung CPL dan ROAS secara real-time.',
    },
    {
        category: 'keuangan',
        q: 'Mengapa tampilan awal menu Rekon COD berbeda antara Advertiser/JD dengan CS/Finance?',
        a: 'Untuk memudahkan pengecekan harian, saat Advertiser, Junior Dealer, atau Ketua Tim/Dealer membuka Rekon COD, filter otomatis diarahkan ke order pengiklan miliknya sendiri (bisa diganti ke "Semua Advertiser" kapan saja). Sedangkan untuk CS, Finance Tim, Akuntansi, dan Owner, defaultnya langsung menampilkan semua order tim.',
    },
    {
        category: 'keuangan',
        q: 'Bagaimana sistem menghitung Biaya COD dan kerugian paket Return?',
        a: 'Metode COD otomatis dipotong biaya penanganan ekspedisi sebesar 3,33% dari harga jual paket (fee 3% + PPN 11% atas fee), sedangkan Transfer Bank Rp 0. Saat paket berstatus Return, omset & tagihan produk dianggap batal namun tim menanggung ongkir PP sebesar -2 × Ongkir.',
    },
    {
        category: 'jd',
        q: 'Apa beda tarif Ketua Tim / Upline, Advertiser, dan Junior Dealer (JD)?',
        a: 'Ketua Tim / Upline mendapat tarif Entry Dealer. Sementara Advertiser (non-leader) dan Junior Dealer (JD) sama-sama dikenakan Tagihan JD. Bedanya hanya di pencairan: hanya anggota berstatus JD (Modal Sendiri) yang profit order Terkirim-nya otomatis masuk daftar siap cair di Portal JD & Advertiser.',
    },
    {
        category: 'akun',
        q: 'Apakah semua aktivitas login, input, ubah, dan hapus data tim tercatat?',
        a: 'Ya. Menu Log Aktivitas mencatat riwayat login (termasuk via Google), pembuatan/perubahan/penghapusan order, perubahan checklist CRM & FU W1–W4, input & verifikasi spend iklan, report chat CS, serta rekonsiliasi COD lengkap dengan aktor, peran, waktu, dan perbandingan nilai sebelum–sesudah.',
    },
    {
        category: 'akun',
        q: 'Bagaimana cara login dengan akun Google atau menghubungkannya ke akun yang sudah ada?',
        a: 'Anda bisa langsung klik "Masuk dengan Google" di halaman Login menggunakan akun Google yang emailnya terdaftar (misalnya akun anggota tim atau Finance), atau menghubungkan/memutus tautan Google kapan saja di menu Profil & Keamanan.',
    },
];

const filteredFaqs = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return faqs.filter((item) => {
        const matchCat = selectedCategory.value === 'semua' || item.category === selectedCategory.value;
        const matchText = !q || item.q.toLowerCase().includes(q) || item.a.toLowerCase().includes(q);
        return matchCat && matchText;
    });
});

function toggleFaq(idx: number) {
    openFaqIndex.value = openFaqIndex.value === idx ? null : idx;
}

function formatRp(val: number | string | undefined) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(val || 0));
}
</script>

<template>
    <Head title="Tutorial Pemula & FAQ" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900 flex items-center gap-2">
                        <BookOpen class="w-5 h-5 text-indigo-600" />
                        <span>Pusat Panduan Pengguna &amp; FAQ</span>
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Panduan alur kerja tiap peran, Input Order &amp; AI, Report Chat Harian CS, Spend Iklan, Analisa Produk &amp; Wilayah, hingga Log Aktivitas.
                    </p>
                </div>

                <Link
                    :href="route('orders.ai-import')"
                    class="self-start sm:self-auto min-h-[44px] sm:min-h-0 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs transition"
                >
                    <FileText class="w-3.5 h-3.5" aria-hidden="true" />
                    <span>Buka Input Order</span>
                </Link>
            </div>
        </template>

        <div class="space-y-6 max-w-6xl mx-auto">
            <!-- 1. Alur Cepat Sesuai Peran -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <Users class="w-4 h-4 text-indigo-600" />
                            <span>1. Mulai Dari Mana? (Panduan &amp; Batasan Peran Anda)</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Pilih peran di tim untuk melihat urutan kerja harian dan hak aksesnya
                        </p>
                    </div>
                </div>

                <div class="p-5 space-y-5">
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="(wf, key) in roleWorkflows"
                            :key="key"
                            type="button"
                            @click="activeRole = key as GuideRoleKey"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold border transition cursor-pointer"
                            :class="activeRole === key
                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        >
                            {{ wf.label }}
                        </button>
                    </div>

                    <div class="p-3.5 rounded-xl bg-indigo-50/70 border border-indigo-100 text-xs text-indigo-900 font-medium">
                        {{ roleWorkflows[activeRole].desc }}
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div
                            v-for="step in roleWorkflows[activeRole].steps"
                            :key="step.title"
                            class="om-card p-4 flex flex-col justify-between gap-3"
                        >
                            <div>
                                <div class="text-xs font-extrabold text-slate-900 flex items-center gap-1.5">
                                    <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" />
                                    <span>{{ step.title }}</span>
                                </div>
                                <p class="text-xs text-slate-600 mt-1.5 leading-relaxed">
                                    {{ step.detail }}
                                </p>
                            </div>
                            <div>
                                <Link
                                    :href="route(step.routeName)"
                                    class="inline-flex items-center gap-1 text-[11px] font-bold text-indigo-700 hover:text-indigo-900"
                                >
                                    <span>{{ step.cta }}</span>
                                    <ArrowRight class="w-3 h-3" />
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Panduan 3 Cara Input Order + Contoh Chat -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-emerald-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <ClipboardList class="w-4 h-4 text-emerald-600" aria-hidden="true" />
                            <span>2. Cara Input Order (Pilih yang Paling Nyaman)</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Semua mode otomatis memfilter peran akun Anda, menangkap Provinsi/Kota, dan menghitung Profit bersih seketika
                        </p>
                    </div>
                </div>

                <div class="p-5 space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="p-4 rounded-2xl border border-indigo-200 bg-indigo-50/40 space-y-2">
                            <div class="flex items-center gap-2 text-xs font-extrabold text-indigo-900">
                                <FileText class="w-4 h-4 text-indigo-600" aria-hidden="true" />
                                <span>A. Paste Chat WA (Paling Cepat)</span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Tempel banyak chat WhatsApp sekaligus lalu klik <strong>Ekstrak Otomatis</strong> (instan &amp; gratis) untuk format standar, atau <strong>Analisa AI</strong> untuk format bebas. Kecamatan, Kota, &amp; Provinsi ikut terekstrak otomatis.
                            </p>
                        </div>

                        <div class="p-4 rounded-2xl border border-emerald-200 bg-emerald-50/40 space-y-2">
                            <div class="flex items-center gap-2 text-xs font-extrabold text-emerald-900">
                                <Layers class="w-4 h-4 text-emerald-600" aria-hidden="true" />
                                <span>B. Tabel Banyak (Batch Grid)</span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Input banyak baris order seperti spreadsheet. Gunakan <strong>Atur Default</strong> untuk Tim, Tanggal, dan Kurir, serta isi kolom <strong>Provinsi &amp; Kota</strong> agar masuk laporan wilayah.
                            </p>
                        </div>

                        <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/80 space-y-2">
                            <div class="flex items-center gap-2 text-xs font-extrabold text-slate-900">
                                <Plus class="w-4 h-4 text-slate-700" aria-hidden="true" />
                                <span>C. Form Satuan (1 Transaksi)</span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Cocok untuk 1 transaksi cepat dengan preview kalkulasi real-time di sebelah kanan. Buka <strong>Detail Tambahan</strong> bila ingin melengkapi Provinsi, Kota, Kecamatan, dan Resi.
                            </p>
                        </div>
                    </div>

                    <!-- Copyable Sample WA Format -->
                    <div class="rounded-2xl border border-slate-200 bg-slate-900 text-slate-100 overflow-hidden">
                        <div class="px-4 py-2.5 bg-slate-800/90 border-b border-slate-700 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-xs font-bold text-white">
                                <MessageSquare class="w-3.5 h-3.5 text-emerald-400" aria-hidden="true" />
                                <span>Contoh Format Chat WA (Ekstrak Otomatis Gratis &amp; Instan)</span>
                            </div>
                            <button
                                type="button"
                                @click="copySampleChat"
                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-indigo-500 hover:bg-indigo-600 text-white text-[11px] font-bold transition cursor-pointer"
                            >
                                <Check v-if="copiedSample" class="w-3.5 h-3.5" />
                                <Copy v-else class="w-3.5 h-3.5" />
                                <span>{{ copiedSample ? 'Tersalin!' : 'Salin Contoh Chat' }}</span>
                            </button>
                        </div>
                        <pre class="p-4 text-[11px] font-mono leading-relaxed overflow-x-auto text-slate-200">{{ sampleWaChat }}</pre>
                    </div>
                </div>
            </div>

            <!-- 3. Panduan Fitur Operasional Terbaru: Aktivitas CS, Produk & Wilayah, Audit -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-teal-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <MessageSquareCheck class="w-4 h-4 text-teal-600" />
                            <span>3. Fitur Operasional: Aktivitas CS, Analisa Produk/Wilayah &amp; Audit</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Ringkasan menu monitoring harian agar kerja CS, Advertiser, Finance, dan Ketua Tim saling terhubung
                        </p>
                    </div>
                </div>

                <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    <div class="p-4 rounded-2xl border border-teal-200 bg-teal-50/40 space-y-2 flex flex-col justify-between">
                        <div>
                            <div class="font-extrabold text-teal-900 flex items-center gap-1.5">
                                <MessageSquareCheck class="w-4 h-4 text-teal-600" />
                                <span>Report Chat Harian CS</span>
                            </div>
                            <p class="text-slate-600 mt-1.5 leading-relaxed">
                                CS mencatat <strong>Chat Masuk Baru</strong> per hari untuk mengukur <strong>Closing Rate CS (%)</strong> secara otomatis dibanding jumlah order yang masuk.
                            </p>
                        </div>
                        <Link :href="route('cs-activity.index')" class="inline-flex items-center gap-1 text-[11px] font-bold text-teal-700 hover:text-teal-900 pt-1">
                            <span>Buka Report Chat CS</span>
                            <ArrowRight class="w-3 h-3" />
                        </Link>
                    </div>

                    <div class="p-4 rounded-2xl border border-sky-200 bg-sky-50/40 space-y-2 flex flex-col justify-between">
                        <div>
                            <div class="font-extrabold text-sky-900 flex items-center gap-1.5">
                                <MapPinned class="w-4 h-4 text-sky-600" />
                                <span>Analisa Produk &amp; Wilayah</span>
                            </div>
                            <p class="text-slate-600 mt-1.5 leading-relaxed">
                                Membandingkan produk terlaris, <strong>Repeat Rate (R)</strong>, <strong>Return (%)</strong>, dan margin per paket; sekaligus peringkat wilayah (<strong>Provinsi / Kota / Kecamatan</strong>) lengkap dengan produk favorit tiap daerah.
                            </p>
                        </div>
                        <Link :href="route('analytics.products-regions')" class="inline-flex items-center gap-1 text-[11px] font-bold text-sky-700 hover:text-sky-900 pt-1">
                            <span>Buka Produk &amp; Wilayah</span>
                            <ArrowRight class="w-3 h-3" />
                        </Link>
                    </div>

                    <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/80 space-y-2 flex flex-col justify-between">
                        <div>
                            <div class="font-extrabold text-slate-900 flex items-center gap-1.5">
                                <History class="w-4 h-4 text-slate-700" />
                                <span>Log Aktivitas &amp; Kontrol Peran</span>
                            </div>
                            <p class="text-slate-600 mt-1.5 leading-relaxed">
                                Setiap login, input/ubah/hapus order, spend iklan, report chat CS, dan pencairan dana terekam di <strong>Log Aktivitas</strong> dengan detail pelaku, peran, IP, dan diff perubahan.
                            </p>
                        </div>
                        <div class="flex items-center gap-3 pt-1">
                            <Link :href="route('activity-logs.index')" class="inline-flex items-center gap-1 text-[11px] font-bold text-slate-700 hover:text-slate-950">
                                <span>Lihat Log</span>
                                <ArrowRight class="w-3 h-3" />
                            </Link>
                            <Link :href="route('profile.edit')" class="inline-flex items-center gap-1 text-[11px] font-bold text-indigo-700 hover:text-indigo-900">
                                <ShieldCheck class="w-3 h-3" />
                                <span>Keamanan &amp; Google</span>
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. Memahami Modal & Hitungan Keuangan -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-amber-500">
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <CircleDollarSign class="w-4 h-4 text-amber-600" />
                            <span>4. Beda Dealer, Advertiser &amp; Junior Dealer</span>
                        </h3>
                    </div>
                    <div class="p-5 space-y-3 text-xs">
                        <div class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200">
                            <div class="font-extrabold text-amber-900">Ketua Tim / Upline → Tarif Entry Dealer</div>
                            <p class="text-slate-700 mt-1 leading-relaxed">
                                Ketua Tim (Upline) mendapat harga modal pokok <strong>Entry Dealer</strong>
                                <span v-if="sampleBundle"> • misal {{ formatRp(sampleBundle.entry_dealer_cogs) }} pada {{ sampleBundle.code }}</span>
                                dan tidak memiliki pencairan dana JD terpisah.
                            </p>
                        </div>

                        <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200">
                            <div class="font-extrabold text-emerald-900">Advertiser &amp; Junior Dealer → Tarif Tagihan JD</div>
                            <p class="text-slate-700 mt-1 leading-relaxed">
                                Order milik Advertiser non-leader maupun anggota berstatus JD dikenakan tarif <strong>Junior Dealer (Tagihan JD)</strong>
                                (<span v-if="sampleBundle">misal {{ formatRp(sampleBundle.junior_dealer_cogs) }} pada {{ sampleBundle.code }}</span>).
                                Khusus anggota berstatus <strong>JD Aktif</strong>, saat paket berstatus <strong>Terkirim</strong> profit otomatis siap dicairkan di menu <em>Portal JD &amp; Advertiser</em>.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-sky-500">
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <Wallet class="w-4 h-4 text-sky-600" />
                            <span>5. Rumus Profit, COD 3,33% &amp; Kode Closing</span>
                        </h3>
                    </div>
                    <div class="p-5 space-y-3 text-xs">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                            <div class="font-bold text-slate-900">Rumus Gross Profit per Order:</div>
                            <div class="font-mono text-[11px] bg-white px-2.5 py-1.5 rounded-lg border border-slate-200 text-slate-800">
                                Profit = Harga Jual − Tagihan Produk − Ongkir − Biaya COD − Promo
                            </div>
                            <ul class="list-disc pl-4 text-slate-600 space-y-0.5 pt-1">
                                <li><strong>COD:</strong> Biaya otomatis <strong>3,33%</strong> dari harga jual (3% fee + 11% PPN).</li>
                                <li><strong>Transfer:</strong> Bebas biaya COD (<strong>Rp 0</strong>).</li>
                                <li><strong>Return:</strong> Kerugian otomatis dihitung <strong>-2 × Ongkir</strong>.</li>
                            </ul>
                        </div>

                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="font-bold text-slate-900 mb-1.5">Arti Singkatan Tipe Closing &amp; Metrik Iklan / CS:</div>
                            <div class="flex flex-wrap gap-1.5 text-[11px]">
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>O</strong> = Order Baru</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>F</strong> = Follow Up</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>R</strong> = Repeat</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>F_DB / R_DB</strong> = FU / Repeat Database</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>CR CS</strong> = Order ÷ Chat Masuk CS</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>CPL</strong> = Spend Iklan ÷ Chat</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>ROAS</strong> = Omset ÷ Spend Iklan</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 6. Searchable FAQ Accordion -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-violet-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <HelpCircle class="w-4 h-4 text-violet-600" />
                            <span>6. Tanya Jawab Sering Ditanyakan (FAQ)</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Cari kata kunci atau pilih kategori jika ada bagian yang masih membingungkan
                        </p>
                    </div>

                    <div class="relative w-full sm:w-72">
                        <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari pertanyaan (mis. CS, W1, COD, Wilayah)..."
                            class="w-full pl-9 pr-3 py-2 text-xs rounded-xl border-slate-300 bg-white focus:ring-indigo-500 focus:border-indigo-500"
                        />
                    </div>
                </div>

                <div class="p-5 space-y-4">
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="cat in faqCategories"
                            :key="cat.key"
                            type="button"
                            @click="selectedCategory = cat.key"
                            class="px-3 py-1 rounded-full text-[11px] font-bold border transition cursor-pointer"
                            :class="selectedCategory === cat.key
                                ? 'bg-slate-900 text-white border-slate-900'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'"
                        >
                            {{ cat.label }}
                        </button>
                    </div>

                    <div class="divide-y divide-slate-200 border border-slate-200 rounded-2xl overflow-hidden bg-white">
                        <div v-for="(faq, idx) in filteredFaqs" :key="faq.q">
                            <button
                                type="button"
                                @click="toggleFaq(idx)"
                                class="w-full px-4 py-3.5 text-left flex items-center justify-between gap-3 hover:bg-slate-50 transition cursor-pointer"
                            >
                                <span class="text-xs font-bold text-slate-900">{{ faq.q }}</span>
                                <ChevronUp v-if="openFaqIndex === idx" class="w-4 h-4 text-indigo-600 shrink-0" />
                                <ChevronDown v-else class="w-4 h-4 text-slate-400 shrink-0" />
                            </button>
                            <div
                                v-if="openFaqIndex === idx"
                                class="px-4 pb-4 pt-1 text-xs text-slate-600 leading-relaxed bg-slate-50/60 border-t border-slate-100"
                            >
                                {{ faq.a }}
                            </div>
                        </div>

                        <div v-if="filteredFaqs.length === 0" class="p-6 text-center text-xs text-slate-400">
                            Tidak ditemukan pertanyaan yang cocok dengan "{{ searchQuery }}".
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
