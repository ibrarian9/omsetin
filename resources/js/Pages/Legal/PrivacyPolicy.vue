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
    { id: 'ringkasan', label: 'Ruang Lingkup' },
    { id: 'data-dikumpulkan', label: 'Data yang Dikumpulkan' },
    { id: 'penggunaan-data', label: 'Penggunaan Data' },
    { id: 'google-api', label: 'Kebijakan Data Google API' },
    { id: 'pihak-ketiga', label: 'Integrasi & Pihak Ketiga' },
    { id: 'keamanan-retensi', label: 'Keamanan & Retensi' },
    { id: 'hak-pengguna', label: 'Hak & Pencabutan Akses' },
    { id: 'kontak', label: 'Perubahan & Kontak' },
];
</script>

<template>
    <Head :title="`Privacy Policy - ${appName}`" />

    <PublicLegalLayout
        :app-name="appName"
        :app-url="appUrl"
        :contact-email="contactEmail"
        :effective-date="effectiveDate"
        page-title="Privacy Policy (Kebijakan Privasi)"
        :page-subtitle="`Kebijakan ini menjelaskan bagaimana ${appName} (${appHost}) mengumpulkan, menggunakan, menyimpan, dan melindungi data pengguna serta data integrasi Google dan WhatsApp Business.`"
        active-tab="privacy"
        :sections="sections"
    >
        <section id="ringkasan" class="scroll-mt-24 space-y-3">
            <h2 class="text-lg font-extrabold text-slate-900">1. Ruang Lingkup</h2>
            <p>
                {{ appName }} (<span class="font-medium text-slate-900">{{ appUrl }}</span>) adalah aplikasi web manajemen operasional penjualan, iklan, keuangan COD, pelacakan return, dan performa tim berbasis multi-tim. Kebijakan Privasi ini berlaku bagi seluruh pengguna aplikasi, termasuk Owner, Akuntansi, Ketua Tim/Dealer, Finance Tim, Junior Dealer, Advertiser, dan Customer Service (CS).
            </p>
            <p>
                Dengan mengakses atau menggunakan {{ appName }}, Anda memahami praktik pengelolaan data sebagaimana dijelaskan dalam dokumen ini. Dokumen ini dapat diakses secara publik kapan saja tanpa perlu masuk ke akun.
            </p>
        </section>

        <section id="data-dikumpulkan" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">2. Data yang Kami Kumpulkan</h2>
            <p>Kami hanya mengumpulkan data yang relevan untuk menjalankan fungsi operasional tim Anda:</p>
            <ul class="list-disc pl-5 space-y-2">
                <li>
                    <strong class="text-slate-900">Data Akun &amp; Autentikasi:</strong> Nama, alamat email, kata sandi terenkripsi, peran dalam tim, serta pengenal akun Google (Google ID, email, dan foto profil) apabila Anda menggunakan fitur Masuk dengan Google.
                </li>
                <li>
                    <strong class="text-slate-900">Data Operasional &amp; Transaksi:</strong> Catatan order penjualan (nama/alamat/nomor telepon penerima, produk, jumlah box, nomor resi, metode pembayaran COD/transfer, status kirim), catatan return, spend iklan harian, laporan chat harian CS, serta data rekonsiliasi keuangan.
                </li>
                <li>
                    <strong class="text-slate-900">Data Integrasi WhatsApp Business (Opsional):</strong> Apabila CS menghubungkan nomor WhatsApp Business melalui kode QR, sistem memproses riwayat percakapan yang ditarik oleh pengguna guna mengekstrak ID prospek, arsip teks chat sementara, dan daftar nomor prospek yang belum tersimpan.
                </li>
                <li>
                    <strong class="text-slate-900">Data Integrasi Google Contacts (Opsional):</strong> Apabila pengguna secara sadar menautkan akun Google pada menu WA Business untuk fitur Auto-Save Kontak, sistem mengakses alamat email Google terkait serta data kontak melalui Google People API (scope <code class="px-1.5 py-0.5 rounded bg-slate-100 text-xs text-slate-800">https://www.googleapis.com/auth/contacts</code>) semata-mata untuk mendeteksi nomor yang sudah tersimpan dan menambahkan kontak prospek baru.
                </li>
                <li>
                    <strong class="text-slate-900">Data Teknis &amp; Audit Keamanan:</strong> Alamat IP, informasi browser (user-agent), sesi aktif, dan log aktivitas perubahan data penting untuk keperluan audit internal.
                </li>
            </ul>
        </section>

        <section id="penggunaan-data" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">3. Cara Kami Menggunakan Data</h2>
            <p>Data yang dikumpulkan digunakan secara terbatas untuk:</p>
            <ul class="list-disc pl-5 space-y-2">
                <li>Mengautentikasi pengguna dan menerapkan pembatasan akses berbasis peran serta isolasi data antar tim.</li>
                <li>Memproses pencatatan order (manual, batch, impor Excel, dan ekstraksi teks berbasis AI atas permintaan pengguna), perhitungan Box/PV, biaya return COD, dan rekonsiliasi keuangan.</li>
                <li>Menjalankan sinkronisasi kontak prospek WhatsApp Business ke akun Google Contacts milik pengguna yang mengaktifkan fitur tersebut sesuai jadwal interval yang dipilihnya (default nonaktif).</li>
                <li>Menjaga keamanan akun, mencegah duplikasi data, dan menyediakan jejak audit bagi pengelola tim.</li>
            </ul>
        </section>

        <section id="google-api" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">4. Kebijakan Data Google API (Limited Use Disclosure)</h2>
            <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 p-4 text-slate-800 space-y-2">
                <p class="font-bold text-indigo-950">
                    Kepatuhan Google API Services User Data Policy
                </p>
                <p class="text-xs sm:text-sm leading-relaxed">
                    {{ appName }}'s use and transfer to any other app of information received from Google APIs will adhere to the
                    <a
                        href="https://developers.google.com/terms/api-services-user-data-policy"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="font-bold text-indigo-700 underline underline-offset-2 hover:text-indigo-900"
                    >Google API Services User Data Policy</a>,
                    including the Limited Use requirements.
                </p>
            </div>
            <p>Secara khusus, terhadap data yang diperoleh melalui Google OAuth dan Google People API (<code class="px-1.5 py-0.5 rounded bg-slate-100 text-xs text-slate-800">openid</code>, <code class="px-1.5 py-0.5 rounded bg-slate-100 text-xs text-slate-800">userinfo.email</code>, <code class="px-1.5 py-0.5 rounded bg-slate-100 text-xs text-slate-800">userinfo.profile</code>, dan <code class="px-1.5 py-0.5 rounded bg-slate-100 text-xs text-slate-800">https://www.googleapis.com/auth/contacts</code>), kami berkomitmen bahwa:</p>
            <ul class="list-disc pl-5 space-y-2">
                <li>Akses Google Contacts hanya digunakan untuk membaca daftar nomor kontak guna mencegah duplikasi dan membuat entri kontak prospek baru atas instruksi atau jadwal yang diaktifkan langsung oleh pengguna.</li>
                <li>Kami <strong>tidak menjual</strong>, menyewakan, atau memanfaatkan data Google untuk iklan bertarget, profil pemasaran, atau perantara data.</li>
                <li>Kami <strong>tidak menggunakan</strong> data yang diperoleh dari Google Workspace APIs untuk mengembangkan, meningkatkan, atau melatih model AI atau machine learning bersifat umum.</li>
                <li>Kami tidak membagikan data Google kepada pihak ketiga kecuali diperlukan untuk keamanan, kepatuhan hukum yang berlaku, atau atas persetujuan eksplisit pengguna.</li>
            </ul>
        </section>

        <section id="pihak-ketiga" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">5. Integrasi &amp; Layanan Pihak Ketiga</h2>
            <p>
                Untuk menjalankan fitur tertentu yang dipilih oleh pengelola atau pengguna, aplikasi dapat terhubung dengan layanan eksternal berikut:
            </p>
            <ul class="list-disc pl-5 space-y-2">
                <li>
                    <strong class="text-slate-900">Google OAuth 2.0 &amp; Google People API:</strong> Untuk login menggunakan akun Google dan sinkronisasi kontak Google Contacts.
                </li>
                <li>
                    <strong class="text-slate-900">Layanan AI Parser:</strong> Hanya menerima potongan teks chat order, iklan, return, atau daftar percakapan yang secara eksplisit dikirim pengguna saat menekan tombol analisis AI. Data kontak dari Google People API tidak dikirim ke model AI eksternal.
                </li>
                <li>
                    <strong class="text-slate-900">Firebase Authentication (bila diaktifkan):</strong> Digunakan sebagai opsi verifikasi login Google yang terintegrasi dengan akun aplikasi.
                </li>
            </ul>
        </section>

        <section id="keamanan-retensi" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">6. Keamanan &amp; Retensi Data</h2>
            <ul class="list-disc pl-5 space-y-2">
                <li>
                    <strong class="text-slate-900">Perlindungan Kredensial:</strong> Seluruh komunikasi berjalan melalui HTTPS, kata sandi di-hash dengan bcrypt, sesi terenkripsi, dan token akses/refresh Google OAuth disimpan dalam bentuk terenkripsi di database.
                </li>
                <li>
                    <strong class="text-slate-900">Isolasi Akses:</strong> Setiap pengguna hanya dapat melihat data tim dan menu sesuai otorisasi yang ditetapkan oleh Owner.
                </li>
                <li>
                    <strong class="text-slate-900">Masa Retensi:</strong> Arsip file ekspor chat WhatsApp (<code>.txt</code>) dibersihkan otomatis setelah melewati masa retensi 90 hari. Data transaksi bisnis disimpan selama akun organisasi aktif atau sesuai kebutuhan pembukuan internal tim.
                </li>
            </ul>
        </section>

        <section id="hak-pengguna" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">7. Hak Pengguna &amp; Pencabutan Akses</h2>
            <p>Anda memiliki kendali penuh atas akun dan integrasi yang Anda tautkan:</p>
            <ul class="list-disc pl-5 space-y-2">
                <li>
                    <strong class="text-slate-900">Putus Koneksi Google Contacts:</strong> Anda dapat mematikan Auto-Save atau memutus akun Google Contacts kapan saja melalui menu <em>WA Business</em>; token akses akan segera dihapus dari sistem kami.
                </li>
                <li>
                    <strong class="text-slate-900">Putus Login Google &amp; Sesi:</strong> Anda dapat melepas tautan akun Google atau mengeluarkan sesi perangkat lain melalui menu <em>Profil &amp; Keamanan</em>.
                </li>
                <li>
                    <strong class="text-slate-900">Cabut Izin dari Akun Google:</strong> Anda juga dapat mencabut izin aplikasi {{ appName }} langsung melalui halaman
                    <a
                        href="https://myaccount.google.com/permissions"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="font-semibold text-indigo-700 underline underline-offset-2 hover:text-indigo-900"
                    >Google Account Permissions</a>.
                </li>
                <li>
                    <strong class="text-slate-900">Permintaan Penghapusan Data:</strong> Untuk permintaan koreksi atau penghapusan data akun secara menyeluruh, hubungi pengelola sistem melalui email di bawah ini.
                </li>
            </ul>
        </section>

        <section id="kontak" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">8. Perubahan Kebijakan &amp; Kontak</h2>
            <p>
                Kami dapat memperbarui Kebijakan Privasi ini sewaktu-waktu seiring pengembangan fitur atau penyesuaian regulasi. Tanggal berlaku terbaru akan selalu ditampilkan di bagian atas halaman ini.
            </p>
            <p>
                Jika Anda memiliki pertanyaan terkait privasi atau ingin mengajukan permintaan data, silakan hubungi pengelola {{ appName }} melalui email
                <a :href="`mailto:${contactEmail}`" class="font-bold text-indigo-700 underline underline-offset-2 hover:text-indigo-900">{{ contactEmail }}</a>.
                Silakan baca juga
                <Link :href="route('legal.terms')" class="font-bold text-indigo-700 underline underline-offset-2 hover:text-indigo-900">Terms of Service (Syarat &amp; Ketentuan)</Link>
                yang berlaku atas penggunaan aplikasi ini.
            </p>
        </section>
    </PublicLegalLayout>
</template>

