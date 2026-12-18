@extends('layouts.public')

@section('title', 'Privacy Policy - ' . $appName)
@section('meta_description', 'Kebijakan Privasi (Privacy Policy) resmi ' . $appName . ' (' . $appHost . ') mengenai pengumpulan, penggunaan, keamanan, retensi data, dan kepatuhan Google API Services User Data Policy.')

@section('content')
    @php
        $sections = [
            ['id' => 'ringkasan', 'label' => 'Ruang Lingkup & Ringkasan'],
            ['id' => 'data-dikumpulkan', 'label' => 'Data yang Dikumpulkan'],
            ['id' => 'penggunaan-data', 'label' => 'Cara Penggunaan Data'],
            ['id' => 'google-api', 'label' => 'Kebijakan Data Google API'],
            ['id' => 'pihak-ketiga', 'label' => 'Integrasi & Pihak Ketiga'],
            ['id' => 'keamanan-retensi', 'label' => 'Keamanan & Retensi Data'],
            ['id' => 'hak-pengguna', 'label' => 'Hak & Pencabutan Akses'],
            ['id' => 'english-summary', 'label' => 'English Summary'],
            ['id' => 'kontak', 'label' => 'Perubahan & Kontak'],
        ];
    @endphp

    <!-- Document Hero Summary -->
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-8 shadow-xs">
        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-indigo-700">
            <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-100">
                Dokumen Publik
            </span>
            <span class="text-slate-600">Berlaku sejak {{ $effectiveDate }}</span>
        </div>
        <h1 class="mt-3 text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
            Privacy Policy (Kebijakan Privasi)
        </h1>
        <p class="mt-2 text-sm sm:text-base text-slate-600 leading-relaxed max-w-3xl">
            Kebijakan ini menjelaskan secara rinci bagaimana {{ $appName }} ({{ $appHost }}) mengumpulkan, menggunakan, menyimpan, melindungi, dan menghapus data pengguna, termasuk data yang diakses melalui Google OAuth 2.0 dan Google People API (Google Contacts).
        </p>
    </div>

    <!-- Mobile Collapsible Table of Contents -->
    <details class="mt-4 lg:hidden rounded-2xl bg-white border border-slate-200 shadow-xs group">
        <summary class="min-h-[48px] px-4 py-3 flex items-center justify-between gap-2 text-xs font-bold uppercase tracking-wider text-slate-700 cursor-pointer list-none select-none">
            <span>Daftar Isi ({{ count($sections) }} Bagian)</span>
            <span class="text-slate-500 text-xs font-semibold">Buka</span>
        </summary>
        <ol class="px-4 pb-4 pt-1 space-y-1 border-t border-slate-100">
            @foreach ($sections as $idx => $section)
                <li>
                    <a
                        href="#{{ $section['id'] }}"
                        class="min-h-[40px] flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 transition"
                    >
                        <span class="text-xs font-mono font-bold text-slate-400 w-5 shrink-0">{{ $idx + 1 }}.</span>
                        <span>{{ $section['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    </details>

    <!-- Desktop TOC + Document Body -->
    <div class="mt-6 lg:grid lg:grid-cols-12 lg:gap-8 items-start">
        <aside class="hidden lg:block lg:col-span-3 sticky top-24">
            <div class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs">
                <div class="text-xs font-bold uppercase tracking-wider text-slate-500 px-2 pb-2 border-b border-slate-100">
                    Daftar Isi
                </div>
                <ol class="mt-2 space-y-1">
                    @foreach ($sections as $idx => $section)
                        <li>
                            <a
                                href="#{{ $section['id'] }}"
                                class="flex items-start gap-2 rounded-lg px-2 py-1.5 text-xs font-semibold text-slate-600 hover:bg-indigo-50 hover:text-indigo-700 transition leading-snug"
                            >
                                <span class="font-mono text-slate-400 shrink-0">{{ $idx + 1 }}.</span>
                                <span>{{ $section['label'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            </div>
        </aside>

        <article class="lg:col-span-9 rounded-2xl bg-white border border-slate-200 p-5 sm:p-8 shadow-xs space-y-8 text-sm leading-relaxed text-slate-700">
            <section id="ringkasan" class="scroll-mt-24 space-y-3">
                <h2 class="text-lg font-extrabold text-slate-900">1. Ruang Lingkup &amp; Ringkasan</h2>
                <p>
                    {{ $appName }} (<span class="font-medium text-slate-900">{{ $appUrl }}</span>) adalah aplikasi web manajemen operasional penjualan, iklan harian, keuangan COD, pelacakan paket return, dan performa tim berbasis multi-tim. Kebijakan Privasi ini berlaku bagi seluruh pengguna aplikasi, termasuk Owner, Akuntansi, Ketua Tim/Dealer, Finance Tim, Junior Dealer, Advertiser, dan Customer Service (CS).
                </p>
                <p>
                    Dokumen ini disediakan secara publik agar setiap pengguna maupun mitra integrasi dapat meninjau praktik pengelolaan dan perlindungan data kami sebelum menggunakan layanan atau memberikan izin akses akun Google.
                </p>
            </section>

            <section id="data-dikumpulkan" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
                <h2 class="text-lg font-extrabold text-slate-900">2. Data yang Kami Kumpulkan</h2>
                <p>Kami hanya mengumpulkan data yang dibutuhkan secara langsung untuk menjalankan fitur operasional tim:</p>
                <ul class="list-disc pl-5 space-y-2">
                    <li>
                        <strong class="text-slate-900">Data Akun &amp; Autentikasi:</strong> Nama lengkap, alamat email, kata sandi terenkripsi (bcrypt), keanggotaan dan peran tim, serta pengenal akun Google (Google ID, email terverifikasi, dan URL foto profil) apabila Anda memilih fitur Masuk dengan Google.
                    </li>
                    <li>
                        <strong class="text-slate-900">Data Operasional &amp; Transaksi:</strong> Catatan order penjualan (nama, alamat, dan nomor telepon penerima yang diinput oleh tim, produk, jumlah box, nomor resi, metode pembayaran COD atau transfer, status kirim), catatan return, spend iklan harian, laporan chat harian CS, serta data rekonsiliasi COD.
                    </li>
                    <li>
                        <strong class="text-slate-900">Data Integrasi WhatsApp Business (Opsional):</strong> Apabila CS menghubungkan nomor WhatsApp Business melalui kode QR, sistem memproses riwayat percakapan yang ditarik oleh pengguna guna mengekstrak ID prospek, membuat arsip teks chat sementara (<code>.txt</code>), dan mendeteksi nomor prospek yang belum tersimpan.
                    </li>
                    <li>
                        <strong class="text-slate-900">Data Integrasi Google Contacts (Opsional):</strong> Apabila pengguna secara sadar menautkan akun Google pada menu WA Business untuk fitur Auto-Save Kontak, sistem mengakses alamat email Google terkait serta daftar kontak melalui Google People API (scope <code class="px-1.5 py-0.5 rounded bg-slate-100 text-xs text-slate-800">https://www.googleapis.com/auth/contacts</code>) semata-mata untuk memeriksa nomor yang sudah tersimpan (mencegah duplikasi) dan menambahkan kontak prospek baru ke akun Google Contacts milik pengguna tersebut.
                    </li>
                    <li>
                        <strong class="text-slate-900">Data Teknis &amp; Audit Keamanan:</strong> Alamat IP, informasi browser (user-agent), sesi aktif, dan log aktivitas perubahan data penting guna menjaga keamanan serta akuntabilitas tim.
                    </li>
                </ul>
            </section>

            <section id="penggunaan-data" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
                <h2 class="text-lg font-extrabold text-slate-900">3. Cara Kami Menggunakan Data</h2>
                <p>Data yang dikumpulkan digunakan secara terbatas untuk tujuan operasional berikut:</p>
                <ul class="list-disc pl-5 space-y-2">
                    <li>Mengautentikasi pengguna dan menerapkan pembatasan akses berbasis peran serta isolasi data antar tim.</li>
                    <li>Memproses pencatatan order (manual, batch, impor Excel, dan ekstraksi teks berbasis AI atas permintaan pengguna), perhitungan Box dan PV (Point Value), biaya return COD, serta rekonsiliasi keuangan.</li>
                    <li>Menjalankan sinkronisasi kontak prospek WhatsApp Business ke akun Google Contacts milik pengguna yang mengaktifkan fitur tersebut sesuai jadwal interval yang dipilihnya (nonaktif secara bawaan).</li>
                    <li>Mencegah duplikasi transaksi atau kontak, melindungi keamanan akun, dan menyediakan jejak audit bagi pengelola tim.</li>
                </ul>
            </section>

            <section id="google-api" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
                <h2 class="text-lg font-extrabold text-slate-900">4. Kebijakan Data Google API (Limited Use Disclosure)</h2>
                <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 p-4 text-slate-800 space-y-2">
                    <p class="font-bold text-indigo-950">
                        Google API Services User Data Policy Compliance
                    </p>
                    <p class="text-xs sm:text-sm leading-relaxed">
                        {{ $appName }}'s use and transfer to any other app of information received from Google APIs will adhere to the
                        <a
                            href="https://developers.google.com/terms/api-services-user-data-policy"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-bold text-indigo-700 underline underline-offset-2 hover:text-indigo-900"
                        >Google API Services User Data Policy</a>,
                        including the Limited Use requirements.
                    </p>
                </div>
                <p>
                    Terhadap seluruh data yang diperoleh melalui Google OAuth 2.0 dan Google People API (<code class="px-1.5 py-0.5 rounded bg-slate-100 text-xs text-slate-800">openid</code>, <code class="px-1.5 py-0.5 rounded bg-slate-100 text-xs text-slate-800">userinfo.email</code>, <code class="px-1.5 py-0.5 rounded bg-slate-100 text-xs text-slate-800">userinfo.profile</code>, dan <code class="px-1.5 py-0.5 rounded bg-slate-100 text-xs text-slate-800">https://www.googleapis.com/auth/contacts</code>), kami menegaskan bahwa:
                </p>
                <ul class="list-disc pl-5 space-y-2">
                    <li>Akses Google Contacts hanya digunakan untuk membaca nomor telepon kontak yang sudah ada (pengecekan duplikat) dan membuat entri kontak prospek baru atas instruksi manual atau jadwal otomatis yang diaktifkan oleh pengguna.</li>
                    <li>Kami <strong>tidak pernah menjual</strong>, menyewakan, atau menukar data pengguna Google kepada pihak mana pun.</li>
                    <li>Kami <strong>tidak menggunakan</strong> data pengguna Google untuk keperluan iklan bertarget, retargeting, maupun perantara data.</li>
                    <li>Kami <strong>tidak menggunakan</strong> data yang diperoleh dari Google Workspace APIs untuk mengembangkan, meningkatkan, atau melatih model AI atau machine learning bersifat umum.</li>
                    <li>Kami tidak mengizinkan manusia membaca data Google pengguna kecuali atas persetujuan eksplisit untuk bantuan teknis, keperluan keamanan, atau kewajiban hukum yang berlaku.</li>
                </ul>
            </section>

            <section id="pihak-ketiga" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
                <h2 class="text-lg font-extrabold text-slate-900">5. Integrasi &amp; Layanan Pihak Ketiga</h2>
                <p>Untuk menjalankan fitur tertentu yang diaktifkan oleh pengelola atau pengguna, aplikasi terhubung dengan layanan berikut:</p>
                <ul class="list-disc pl-5 space-y-2">
                    <li>
                        <strong class="text-slate-900">Google OAuth 2.0 &amp; Google People API:</strong> Digunakan untuk verifikasi login Google dan sinkronisasi kontak Google Contacts.
                    </li>
                    <li>
                        <strong class="text-slate-900">Layanan AI Parser:</strong> Hanya memproses teks chat order, iklan, return, atau daftar percakapan yang dikirim secara eksplisit oleh pengguna saat menjalankan fitur ekstraksi AI. Data dari Google People API tidak pernah dikirim ke layanan AI eksternal.
                    </li>
                    <li>
                        <strong class="text-slate-900">Firebase Authentication (bila dikonfigurasi):</strong> Digunakan sebagai metode verifikasi login Google opsional.
                    </li>
                </ul>
            </section>

            <section id="keamanan-retensi" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
                <h2 class="text-lg font-extrabold text-slate-900">6. Keamanan &amp; Retensi Data</h2>
                <ul class="list-disc pl-5 space-y-2">
                    <li>
                        <strong class="text-slate-900">Enkripsi &amp; Perlindungan Kredensial:</strong> Seluruh lalu lintas dilindungi HTTPS/TLS, kata sandi di-hash menggunakan bcrypt, sesi terenkripsi, serta access token dan refresh token Google OAuth disimpan dalam keadaan terenkripsi di database server.
                    </li>
                    <li>
                        <strong class="text-slate-900">Kontrol Akses Berbasis Peran:</strong> Setiap akun hanya dapat melihat data tim dan menu sesuai kewenangan yang ditetapkan Owner.
                    </li>
                    <li>
                        <strong class="text-slate-900">Retensi &amp; Pembersihan Otomatis:</strong> File arsip ekspor chat WhatsApp (<code>.txt</code>) dihapus otomatis setelah melewati masa retensi 90 hari. Token reset kata sandi dan log job gagal lama dibersihkan secara terjadwal. Token Google OAuth segera dihapus ketika pengguna memutus tautan akun Google.
                    </li>
                </ul>
            </section>

            <section id="hak-pengguna" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
                <h2 class="text-lg font-extrabold text-slate-900">7. Hak Pengguna &amp; Pencabutan Akses</h2>
                <p>Pengguna memegang kendali penuh atas data akun dan integrasi Google miliknya:</p>
                <ul class="list-disc pl-5 space-y-2">
                    <li>
                        <strong class="text-slate-900">Putus Koneksi Google Contacts:</strong> Matikan Auto-Save atau putuskan akun Google Contacts kapan saja melalui menu <em>WA Business</em>. Semua token akses Google Contacts akan langsung dihapus dari sistem kami.
                    </li>
                    <li>
                        <strong class="text-slate-900">Putus Login Google &amp; Sesi:</strong> Lepas tautan akun Google atau hentikan sesi perangkat lain melalui menu <em>Profil &amp; Keamanan</em>.
                    </li>
                    <li>
                        <strong class="text-slate-900">Cabut Izin di Akun Google:</strong> Anda dapat mencabut izin {{ $appName }} langsung melalui
                        <a
                            href="https://myaccount.google.com/permissions"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-semibold text-indigo-700 underline underline-offset-2 hover:text-indigo-900"
                        >Google Account Permissions</a>.
                    </li>
                    <li>
                        <strong class="text-slate-900">Permintaan Akses, Koreksi, atau Penghapusan Data:</strong> Anda dapat mengajukan permintaan koreksi maupun penghapusan data akun dengan menghubungi email kontak kami di bawah ini.
                    </li>
                </ul>
            </section>

            <section id="english-summary" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
                <h2 class="text-lg font-extrabold text-slate-900">8. English Privacy Policy Summary</h2>
                <p>
                    {{ $appName }} ({{ $appUrl }}) collects account details (name, email, team role, and Google profile identifiers when using Google Sign-In), team sales/advertising/COD operational records entered by authorized staff, optional WhatsApp Business chat exports requested by CS staff (automatically pruned after 90 days), and optional Google Contacts access via the Google People API (<code>https://www.googleapis.com/auth/contacts</code>).
                </p>
                <p>
                    Google Contacts data is accessed strictly when a user explicitly links their Google account and is used exclusively to check existing phone numbers (to prevent duplicates) and create new contact entries for unsaved WhatsApp sales leads in that user's own Google Contacts. OAuth access and refresh tokens are stored encrypted at rest and deleted immediately when the user disconnects their account. We never sell Google user data, never use it for advertising, and never transfer Google Workspace API data to train generalized AI/ML models. Users may revoke access at any time in the application settings or via
                    <a
                        href="https://myaccount.google.com/permissions"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="font-semibold text-indigo-700 underline underline-offset-2 hover:text-indigo-900"
                    >Google Account Permissions</a>,
                    or request data deletion by emailing
                    <a href="mailto:{{ $contactEmail }}" class="font-semibold text-indigo-700 underline underline-offset-2 hover:text-indigo-900">{{ $contactEmail }}</a>.
                </p>
            </section>

            <section id="kontak" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
                <h2 class="text-lg font-extrabold text-slate-900">9. Perubahan Kebijakan &amp; Kontak</h2>
                <p>
                    Kami dapat memperbarui Kebijakan Privasi ini sewaktu-waktu seiring pengembangan fitur atau pemenuhan ketentuan hukum. Tanggal berlaku terbaru selalu tercantum di bagian atas dokumen ini.
                </p>
                <p>
                    Untuk pertanyaan mengenai privasi atau permintaan penghapusan data, silakan hubungi pengelola {{ $appName }} melalui email
                    <a href="mailto:{{ $contactEmail }}" class="font-bold text-indigo-700 underline underline-offset-2 hover:text-indigo-900">{{ $contactEmail }}</a>.
                    Baca juga
                    <a href="{{ route('legal.terms') }}" class="font-bold text-indigo-700 underline underline-offset-2 hover:text-indigo-900">Terms of Service (Syarat &amp; Ketentuan)</a>
                    yang mengatur penggunaan layanan ini.
                </p>
            </section>
        </article>
    </div>
@endsection

