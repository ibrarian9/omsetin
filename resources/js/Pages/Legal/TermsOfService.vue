<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PublicLegalLayout, { type LegalSectionLink } from '@/Layouts/PublicLegalLayout.vue';

defineProps<{
    appName: string;
    appUrl: string;
    appHost: string;
    contactEmail: string;
    effectiveDate: string;
}>();

const sections: LegalSectionLink[] = [
    { id: 'penerimaan', label: 'Penerimaan Ketentuan' },
    { id: 'deskripsi-layanan', label: 'Deskripsi Layanan' },
    { id: 'akun-akses', label: 'Akun & Hak Akses' },
    { id: 'penggunaan-wajar', label: 'Aturan Penggunaan' },
    { id: 'integrasi', label: 'Integrasi Google, WA & AI' },
    { id: 'kepemilikan-data', label: 'Kepemilikan Data' },
    { id: 'batasan-tanggung-jawab', label: 'Ketersediaan & Batasan' },
    { id: 'penghentian-kontak', label: 'Penghentian & Kontak' },
];
</script>

<template>
    <Head :title="`Terms of Service - ${appName}`" />

    <PublicLegalLayout
        :app-name="appName"
        :app-url="appUrl"
        :contact-email="contactEmail"
        :effective-date="effectiveDate"
        page-title="Terms of Service (Syarat &amp; Ketentuan)"
        :page-subtitle="`Syarat dan ketentuan ini mengatur akses serta penggunaan seluruh fitur operasional pada platform ${appName} (${appHost}).`"
        active-tab="terms"
        :sections="sections"
    >
        <section id="penerimaan" class="scroll-mt-24 space-y-3">
            <h2 class="text-lg font-extrabold text-slate-900">1. Penerimaan Ketentuan</h2>
            <p>
                Dengan mengakses, mendaftar, atau menggunakan layanan {{ appName }} (<span class="font-medium text-slate-900">{{ appUrl }}</span>), Anda menyatakan telah membaca, memahami, dan menyetujui untuk terikat oleh Syarat &amp; Ketentuan ini beserta
                <Link :href="route('legal.privacy')" class="font-semibold text-indigo-700 underline underline-offset-2 hover:text-indigo-900">Kebijakan Privasi (Privacy Policy)</Link>
                kami. Apabila Anda tidak menyetujui ketentuan ini, harap hentikan penggunaan aplikasi.
            </p>
        </section>

        <section id="deskripsi-layanan" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">2. Deskripsi Layanan</h2>
            <p>
                {{ appName }} menyediakan sistem manajemen operasional penjualan dan keuangan berbasis web untuk kebutuhan tim internal, meliputi pencatatan order (manual, batch, impor Excel, dan bantuan AI), pelacakan paket return, pencatatan spend iklan harian, rekonsiliasi dana COD, analitik performa tim/CS/produk/wilayah berbasis Box dan PV, serta integrasi opsional WhatsApp Business dan Google Contacts.
            </p>
        </section>

        <section id="akun-akses" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">3. Akun, Peran, &amp; Keamanan Akses</h2>
            <ul class="list-disc pl-5 space-y-2">
                <li>
                    <strong class="text-slate-900">Akses Terotorisasi:</strong> Penggunaan sistem ditujukan bagi anggota tim yang telah didaftarkan dan diberi peran oleh Owner atau pengelola tim (Owner, Akuntansi, Ketua Tim/Dealer, Finance Tim, Junior Dealer, Advertiser, dan CS).
                </li>
                <li>
                    <strong class="text-slate-900">Kerahasiaan Kredensial:</strong> Anda bertanggung jawab penuh menjaga kerahasiaan kata sandi, sesi login, dan tautan akun Google Anda. Setiap aktivitas yang dilakukan melalui akun Anda tercatat pada audit log sistem.
                </li>
                <li>
                    <strong class="text-slate-900">Pembatasan Menu:</strong> Hak akses terhadap menu dan data tim dapat disesuaikan atau dibatasi sewaktu-waktu oleh Owner sesuai struktur operasional.
                </li>
            </ul>
        </section>

        <section id="penggunaan-wajar" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">4. Aturan Penggunaan yang Diperbolehkan</h2>
            <p>Dalam menggunakan {{ appName }}, Anda setuju untuk tidak:</p>
            <ul class="list-disc pl-5 space-y-2">
                <li>Mengakses, menyalin, atau memodifikasi data milik tim lain tanpa kewenangan yang sah.</li>
                <li>Menginput data transaksi fiktif, memanipulasi laporan keuangan/COD/spend iklan, atau menyalahgunakan fitur impor data.</li>
                <li>Menggunakan integrasi WhatsApp Business atau Google Contacts untuk aktivitas spam, penipuan, atau tindakan yang melanggar hukum serta kebijakan privasi pelanggan.</li>
                <li>Mencoba melewati mekanisme autentikasi, melakukan rekayasa balik, atau mengganggu stabilitas server dan layanan jembatan komunikasi.</li>
            </ul>
        </section>

        <section id="integrasi" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">5. Integrasi Pihak Ketiga (Google Contacts, WhatsApp Business, &amp; AI)</h2>
            <ul class="list-disc pl-5 space-y-2">
                <li>
                    <strong class="text-slate-900">Google Contacts (Opsional):</strong> Penautan akun Google untuk auto-save kontak prospek bersifat sukarela dan berada sepenuhnya di bawah kontrol pengguna (default nonaktif sampai diaktifkan). Anda wajib memastikan akun Google yang ditautkan adalah milik Anda atau akun kerja yang sah.
                </li>
                <li>
                    <strong class="text-slate-900">WhatsApp Business:</strong> Penggunaan koneksi WhatsApp Business pada aplikasi tunduk pula pada syarat layanan WhatsApp/Meta. Pengguna bertanggung jawab menjaga kelayakan penggunaan nomor WA operasional masing-masing.
                </li>
                <li>
                    <strong class="text-slate-900">Verifikasi Hasil AI:</strong> Fitur ekstraksi teks order, spend iklan, return, dan ID chat menggunakan AI sebagai alat bantu percepatan input. Pengguna wajib memeriksa kembali kebenaran nominal, produk, nomor resi, dan data pelanggan sebelum menyimpan permanen.
                </li>
            </ul>
        </section>

        <section id="kepemilikan-data" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">6. Kepemilikan Data &amp; Kerahasiaan</h2>
            <p>
                Seluruh data bisnis yang dimasukkan ke dalam sistem (termasuk data order, pelanggan, katalog produk, harga modal, laporan spend iklan, dan data akuntansi) merupakan milik organisasi atau pemilik tim yang berwenang. Pengguna dilarang menyebarluaskan data operasional internal kepada pihak luar tanpa izin tertulis dari pengelola tim.
            </p>
        </section>

        <section id="batasan-tanggung-jawab" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">7. Ketersediaan Layanan &amp; Batasan Tanggung Jawab</h2>
            <p>
                Kami berupaya menjaga keandalan dan keamanan layanan secara berkelanjutan, namun layanan disediakan sebagaimana adanya (<em>as-is</em>). Pemeliharaan sistem berkala, pembaruan fitur, atau gangguan pada layanan pihak ketiga (termasuk Google API, WhatsApp, penyedia AI, maupun jaringan internet) dapat memengaruhi ketersediaan sementara tanpa menimbulkan tanggung jawab ganti rugi tidak langsung atas kehilangan keuntungan atau gangguan operasional.
            </p>
        </section>

        <section id="penghentian-kontak" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">8. Penghentian Akses, Perubahan Ketentuan, &amp; Kontak</h2>
            <p>
                Pengelola berhak membatasi, menangguhkan, atau menghentikan akses akun apabila terjadi pelanggaran terhadap ketentuan ini, berakhirnya keanggotaan dalam tim, atau demi menjaga keamanan sistem.
            </p>
            <p>
                Ketentuan ini dapat diperbarui sewaktu-waktu dan mulai berlaku sejak tanggal pembaruan yang tercantum di bagian atas halaman ini. Pertanyaan mengenai Syarat &amp; Ketentuan dapat dikirimkan ke
                <a :href="`mailto:${contactEmail}`" class="font-bold text-indigo-700 underline underline-offset-2 hover:text-indigo-900">{{ contactEmail }}</a>.
            </p>
        </section>
    </PublicLegalLayout>
</template>

