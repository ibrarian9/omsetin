<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import {
    BookOpen, HelpCircle, Search, ChevronDown, ChevronUp,
    Sparkles, Layers, Plus, MessageSquare, Wallet, CircleDollarSign,
    Users, CheckCircle2, Copy, Check, ArrowRight,
    ClipboardList
} from 'lucide-vue-next';

const props = defineProps<{
    userRole?: string;
    bundlesCount?: number;
    sampleBundle?: {
        code: string;
        name: string;
        selling_price: number | string;
        entry_dealer_cogs: number | string;
        junior_dealer_cogs: number | string;
    } | null;
}>();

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
const initialRole: GuideRoleKey = props.userRole === 'accounting'
    ? 'finance'
    : (props.userRole === 'owner' ? 'owner' : 'cs');
const activeRole = ref<GuideRoleKey>(initialRole);

const roleWorkflows: Record<GuideRoleKey, {
    label: string;
    desc: string;
    steps: { title: string; detail: string; routeName: string; cta: string }[];
}> = {
    cs: {
        label: 'CS / Admin Order',
        desc: 'Tugas harian: menerima chat closing dari WA, mencatat orderan, lalu update status resi & CRM.',
        steps: [
            {
                title: '1. Buka Input Order (Paste Chat WA)',
                detail: 'Salin chat closing WhatsApp pelanggan lalu tempel sekaligus ke kotak input. Untuk format rapi pakai Ekstrak Otomatis (Cepat).',
                routeName: 'orders.ai-import',
                cta: 'Buka Input Order',
            },
            {
                title: '2. Periksa Data & Klik Simpan',
                detail: 'Pastikan Nama, No HP, CS Closing, Paket Produk, Kurir, Ongkir, dan Pembayaran (COD / Transfer) sudah tepat sebelum disimpan.',
                routeName: 'orders.batch-create',
                cta: 'Lihat Tabel Banyak',
            },
            {
                title: '3. Pantau Status Paket & Checklist CRM',
                detail: 'Di Daftar Order, update status paket menjadi Terkirim, Bermasalah, atau Return serta centang follow-up CRM.',
                routeName: 'orders.index',
                cta: 'Buka Daftar Order',
            },
            {
                title: '4. Cek Tarif Paket Saat Ditanya Customer',
                detail: 'Jika ragu harga jual resmi paket bundling atau isi box-nya, buka Katalog Produk untuk referensi cepat.',
                routeName: 'products.index',
                cta: 'Buka Katalog Produk',
            },
        ],
    },
    advertiser: {
        label: 'Advertiser & Junior Dealer (JD)',
        desc: 'Tugas harian: mencatat budget iklan & jumlah chat masuk, lalu memantau ROAS serta pencairan khusus JD.',
        steps: [
            {
                title: '1. Input Budget Iklan & Jumlah Chat Harian',
                detail: 'Masukkan spend iklan sebelum pajak (PPN 1% otomatis) dan jumlah chat/lead masuk tiap hari agar CPL & ROAS langsung terhitung.',
                routeName: 'ads.daily-analysis',
                cta: 'Buka Budget Iklan',
            },
            {
                title: '2. Cek Performa Iklan vs Orderan Anda',
                detail: 'Buka Portal JD & Advertiser untuk melihat total omset, biaya iklan, jumlah paket Dalam Proses vs Terkirim, dan profit bersih.',
                routeName: 'advertiser-jd.index',
                cta: 'Buka Portal JD & Adv',
            },
            {
                title: '3. Khusus JD (Modal Sendiri): Pantau Saldo Siap Cair',
                detail: 'Order JD yang statusnya sudah Terkirim otomatis masuk ke kolom "Bisa Dicairkan" agar bisa ditransfer oleh bagian keuangan.',
                routeName: 'advertiser-jd.index',
                cta: 'Cek Status Cair JD',
            },
            {
                title: '4. Bandingkan Kontribusi CS Penangan',
                detail: 'Pantau CS mana yang closing-nya paling tinggi dari iklan Anda lewat menu Scorecard CS.',
                routeName: 'performance.members',
                cta: 'Buka Scorecard CS',
            },
        ],
    },
    finance: {
        label: 'Keuangan / Akuntansi',
        desc: 'Tugas harian: verifikasi budget iklan, rekonsiliasi dana COD dari ekspedisi, dan mencairkan profit JD.',
        steps: [
            {
                title: '1. Verifikasi Spend Iklan Harian',
                detail: 'Cocokkan nominal spend Meta/TikTok yang diinput Advertiser dengan tagihan kartu/rekening iklan, lalu klik Verifikasi.',
                routeName: 'ads.daily-analysis',
                cta: 'Cek Budget Iklan',
            },
            {
                title: '2. Rekonsiliasi Dana COD Masuk',
                detail: 'Tandai paket COD yang dananya sudah cair dari ekspedisi (J&T, JNE, dll) agar saldo tertahan vs dana masuk selalu akurat.',
                routeName: 'finance.cod-reconciliation',
                cta: 'Buka Rekon COD',
            },
            {
                title: '3. Transfer Pencairan Profit Junior Dealer',
                detail: 'Di Portal JD & Advertiser, pilih order JD berstatus "Bisa Dicairkan" lalu klik "Tandai Sudah TF" beserta tanggal transfernya.',
                routeName: 'advertiser-jd.index',
                cta: 'Kelola Pencairan JD',
            },
            {
                title: '4. Audit Laba & Biaya di Daftar Order',
                detail: 'Periksa rincian potongan COD 3,33%, ongkir, dan kerugian paket Return (-2x ongkir) langsung per transaksi.',
                routeName: 'orders.index',
                cta: 'Audit Daftar Order',
            },
        ],
    },
    owner: {
        label: 'Owner & Ketua Tim',
        desc: 'Fokus kontrol bisnis: memantau profit bersih tim, efisiensi CPL/ROAS, dan mengatur peran Advertiser vs JD.',
        steps: [
            {
                title: '1. Pantau Ringkasan Eksekutif di Dashboard',
                detail: 'Lihat total Omset, Profit Kotor, Biaya Iklan, hingga Net Profit dalam 1 layar dan gunakan pemilih Tim di pojok kiri atas.',
                routeName: 'dashboard',
                cta: 'Buka Dashboard',
            },
            {
                title: '2. Atur Advertiser (Modal Tim) vs JD (Modal Sendiri)',
                detail: 'Masuk ke Kelola Tim -> Detail Tim untuk menentukan apakah seorang advertiser memakai Modal Tim (Entry Dealer) atau JD Modal Sendiri.',
                routeName: 'teams.index',
                cta: 'Buka Kelola Tim',
            },
            {
                title: '3. Evaluasi Kinerja Antar Tim & Advertiser',
                detail: 'Gunakan Komparasi Tim (klik tombol Detail pada baris advertiser) untuk melihat ROAS, CPL, tingkat retur, dan breakdown CS.',
                routeName: 'performance.teams',
                cta: 'Buka Komparasi Tim',
            },
            {
                title: '4. Pantau Pencairan & Arus Kas COD',
                detail: 'Pastikan hanya JD (Modal Sendiri) yang dicairkan profitnya sementara Advertiser Modal Tim tetap menggunakan tarif Entry Dealer.',
                routeName: 'finance.cod-reconciliation',
                cta: 'Cek Rekon COD',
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
    { key: 'keuangan', label: 'Keuangan & COD' },
    { key: 'jd', label: 'Advertiser vs JD' },
    { key: 'akun', label: 'Tim & Akun' },
];

const faqs = [
    {
        category: 'input',
        q: 'Apa bedanya "Ekstrak Otomatis (Cepat)" dan "Analisa dengan AI" saat Input Order?',
        a: 'Ekstrak Otomatis (Cepat) memproses format chat WA standar (memakai label ✨Nama, ✨No HP, ✨Pesanan, dll) secara instan di server tanpa memotong kuota AI, kuat hingga ratusan order sekaligus. Sementara Analisa dengan AI berguna kalau format chat berantakan atau tidak beraturan karena AI akan menebak struktur teksnya.',
    },
    {
        category: 'input',
        q: 'Berapa maksimal order yang aman dimasukkan dalam 1 kali tempel pada Mode AI?',
        a: 'Berdasarkan stress testing sistem ini, jumlah paling aman untuk Mode AI adalah 15 – 25 order per sekali tempel agar jawaban JSON AI tidak terpotong batas output LLM atau terkena batas waktu 30 detik server. Jika punya 50 – 500 chat berformat rapi, gunakan tombol Ekstrak Otomatis (Cepat).',
    },
    {
        category: 'input',
        q: 'Kapan harus pakai Paste Chat WA vs Tabel Banyak vs Form Satuan?',
        a: 'Gunakan Paste Chat WA jika Anda sudah punya teks closing dari WhatsApp. Gunakan Tabel Banyak (Batch) jika ingin mengetik banyak order manual sekaligus seperti spreadsheet. Gunakan Form Satuan jika hanya memasukkan 1 transaksi dan ingin langsung mengecek hitungan detailnya.',
    },
    {
        category: 'input',
        q: 'Apakah alamat lengkap & nomor resi wajib diisi saat input order awal?',
        a: 'Tidak wajib saat closing awal — hanya Nama Customer dan No HP yang wajib diisi agar bisa disimpan (ditambah Tim, Tanggal, CS, Paket, Kurir, Pembayaran). Alamat lengkap, kecamatan, kode pos, dan nomor resi bisa dibuka di bagian "Detail Tambahan" atau dilengkapi menyusul di Daftar Order.',
    },
    {
        category: 'jd',
        q: 'Mengapa Advertiser biasa mendapat tarif Entry Dealer sama seperti Ketua Tim, bukan Junior Dealer?',
        a: 'Karena Advertiser biasa masih menggunakan modal Dealer / Ketua Tim untuk beriklan dan berbelanja produk, sehingga harga modalnya tetap tarif Entry Dealer dan tidak berhak atas pencairan profit terpisah. Hanya anggota berstatus Junior Dealer (JD) dengan modal sendiri yang dikenakan tarif Junior Dealer dan mendapat hak pencairan profit.',
    },
    {
        category: 'jd',
        q: 'Bagaimana cara mengubah Advertiser biasa menjadi Junior Dealer (Modal Sendiri)?',
        a: 'Owner, Akuntansi, atau Ketua Tim bisa masuk ke menu Kelola Tim -> pilih tim terkait -> klik tombol ubah status menjadi "Jadikan JD (Bisa Cair)". Setelah aktif, order baru miliknya otomatis memakai tarif Junior Dealer dan order yang sudah Terkirim bisa ditandai cair di Portal JD.',
    },
    {
        category: 'keuangan',
        q: 'Bagaimana sistem menghitung Biaya COD dan kenapa Order Transfer Rp 0?',
        a: 'Untuk metode COD, sistem otomatis memotong biaya penanganan ekspedisi sebesar 3,33% dari harga jual paket (yaitu fee 3% + PPN 11% atas fee tersebut). Jika pelanggan membayar via Transfer Bank, tidak ada potongan COD (Rp 0).',
    },
    {
        category: 'keuangan',
        q: 'Mengapa Gross Profit menjadi minus ketika status order diubah ke Return?',
        a: 'Saat paket Return (gagal kirim/ditolak penerima), barang kembali ke gudang sehingga omset & tagihan produk dianggap batal, namun tim tetap menanggung beban ongkir kirim + ongkir balik sebesar 2 kali lipat (-2 × Ongkir).',
    },
    {
        category: 'keuangan',
        q: 'Kapan status pencairan Junior Dealer berubah menjadi "Siap Cair"?',
        a: 'Order milik anggota Junior Dealer otomatis masuk antrean Siap Cair (siap_cair) begitu status pengirimannya diubah menjadi Terkirim (delivered). Selama paket masih Dalam Proses atau Return, profit belum bisa dicairkan.',
    },
    {
        category: 'akun',
        q: 'Apakah bisa login menggunakan akun Google?',
        a: 'Ya, di halaman Login dan Register tersedia tombol Masuk / Daftar dengan Google selain login Email & Password biasa. Jika email akun Google sama dengan email anggota yang sudah terdaftar di Omsetin, akun akan langsung terhubung otomatis.',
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
                        <span>Pusat Panduan Pemula &amp; FAQ</span>
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Pelajari langkah penggunaan Omsetin dari nol: mulai dari cara input order, aturan modal Advertiser vs JD, hingga hitungan COD 3,33%.
                    </p>
                </div>

                <Link
                    :href="route('orders.ai-import')"
                    class="self-start sm:self-auto inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs transition"
                >
                    <Sparkles class="w-3.5 h-3.5" />
                    <span>Langsung Coba Input Order</span>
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
                            <span>1. Mulai Dari Mana? (Pilih Peran Anda)</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Pilih peran Anda di tim untuk melihat urutan kerja harian yang perlu dilakukan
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
                            <ClipboardList class="w-4 h-4 text-emerald-600" />
                            <span>2. Cara Input Order (Pilih yang Paling Nyaman)</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Ada 3 cara input di satu menu Input Order — semuanya langsung menghitung Omset, Tagihan, dan Profit otomatis
                        </p>
                    </div>
                </div>

                <div class="p-5 space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="p-4 rounded-2xl border border-indigo-200 bg-indigo-50/40 space-y-2">
                            <div class="flex items-center gap-2 text-xs font-extrabold text-indigo-900">
                                <Sparkles class="w-4 h-4 text-indigo-600" />
                                <span>A. Paste Chat WA (Paling Cepat)</span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Cocok kalau CS sudah punya format closing WhatsApp. Tempel sekaligus lalu pilih <strong>Ekstrak Otomatis (Cepat)</strong> untuk format standar (muat hingga ratusan order), atau <strong>Analisa AI</strong> untuk chat berantakan (disarankan 15–25 order per proses).
                            </p>
                        </div>

                        <div class="p-4 rounded-2xl border border-emerald-200 bg-emerald-50/40 space-y-2">
                            <div class="flex items-center gap-2 text-xs font-extrabold text-emerald-900">
                                <Layers class="w-4 h-4 text-emerald-600" />
                                <span>B. Tabel Banyak (Batch Grid)</span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Cocok kalau admin mengetik banyak order manual mirip Excel sekaligus. Gunakan fitur <strong>Atur Default</strong> agar Tim, Tanggal, Kurir, dan Metode Bayar otomatis terisi di baris baru.
                            </p>
                        </div>

                        <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/80 space-y-2">
                            <div class="flex items-center gap-2 text-xs font-extrabold text-slate-900">
                                <Plus class="w-4 h-4 text-slate-700" />
                                <span>C. Form Satuan (1 Transaksi)</span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Cocok saat mencatat 1 order masuk mendadak. Di sebelah kanan form langsung tampil rincian lengkap hitungan uangnya sebelum Anda klik Simpan.
                            </p>
                        </div>
                    </div>

                    <!-- Copyable Sample WA Format -->
                    <div class="rounded-2xl border border-slate-200 bg-slate-900 text-slate-100 overflow-hidden">
                        <div class="px-4 py-2.5 bg-slate-800/90 border-b border-slate-700 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-xs font-bold text-white">
                                <MessageSquare class="w-3.5 h-3.5 text-emerald-400" />
                                <span>Contoh Format Chat WA yang Bisa Diproses Otomatis (Gratis &amp; Instan)</span>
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

            <!-- 3. Memahami Modal & Hitungan Keuangan -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-amber-500">
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <CircleDollarSign class="w-4 h-4 text-amber-600" />
                            <span>3. Beda Ketua Tim, Advertiser &amp; Junior Dealer (JD)</span>
                        </h3>
                    </div>
                    <div class="p-5 space-y-3 text-xs">
                        <div class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200">
                            <div class="font-extrabold text-amber-900">Ketua Tim &amp; Advertiser (Modal Tim) → Tarif Entry Dealer</div>
                            <p class="text-slate-700 mt-1 leading-relaxed">
                                Baik Ketua Tim maupun Advertiser biasa memakai modal tim/dealer untuk iklan dan belanja produk. Karena itu keduanya mendapat harga modal lebih rendah (<strong>Entry Dealer</strong>
                                <span v-if="sampleBundle">, misal {{ formatRp(sampleBundle.entry_dealer_cogs) }} pada {{ sampleBundle.code }}</span>)
                                dan <strong>tidak memiliki pencairan dana JD</strong>.
                            </p>
                        </div>

                        <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200">
                            <div class="font-extrabold text-emerald-900">Junior Dealer / JD (Modal Sendiri) → Tarif Junior Dealer</div>
                            <p class="text-slate-700 mt-1 leading-relaxed">
                                Khusus anggota yang diaktifkan status JD-nya (iklan &amp; modal sendiri), ordernya dikenakan tarif <strong>Junior Dealer</strong>
                                (<span v-if="sampleBundle">misal {{ formatRp(sampleBundle.junior_dealer_cogs) }} pada {{ sampleBundle.code }}</span>).
                                Saat paket berstatus <strong>Terkirim</strong>, profit otomatis siap dicairkan di menu <em>Portal JD &amp; Advertiser</em>.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-sky-500">
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <Wallet class="w-4 h-4 text-sky-600" />
                            <span>4. Rumus Profit, COD 3,33% &amp; Kode Closing</span>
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
                            <div class="font-bold text-slate-900 mb-1.5">Arti Singkatan Tipe Closing &amp; Metrik Iklan:</div>
                            <div class="flex flex-wrap gap-1.5 text-[11px]">
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>O</strong> = Order Baru</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>F</strong> = Follow Up</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>R</strong> = Repeat</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>F_DB / R_DB</strong> = Follow Up / Repeat Database</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>CPL</strong> = Biaya per Chat</span>
                                <span class="px-2 py-0.5 rounded bg-white border border-slate-200"><strong>ROAS</strong> = Omset ÷ Biaya Iklan</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. Searchable FAQ Accordion -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-violet-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <HelpCircle class="w-4 h-4 text-violet-600" />
                            <span>5. Tanya Jawab Sering Ditanyakan (FAQ)</span>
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
                            placeholder="Cari pertanyaan (mis. COD, JD, AI)..."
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
