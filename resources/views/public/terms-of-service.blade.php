@extends('layouts.public')

@section('title', 'Terms of Service - ' . $appName)
@section('meta_description', 'Syarat dan Ketentuan (Terms of Service) penggunaan platform manajemen operasional penjualan, iklan, dan keuangan ' . $appName . ' (' . $appHost . ').')

@section('content')
    @php
        $sections = [
            ['id' => 'penerimaan', 'label' => 'Penerimaan Ketentuan'],
            ['id' => 'deskripsi-layanan', 'label' => 'Deskripsi Layanan'],
            ['id' => 'akun-akses', 'label' => 'Akun & Hak Akses'],
            ['id' => 'penggunaan-wajar', 'label' => 'Aturan Penggunaan'],
            ['id' => 'integrasi', 'label' => 'Integrasi Google, WA & AI'],
            ['id' => 'kepemilikan-data', 'label' => 'Kepemilikan Data'],
            ['id' => 'batasan-tanggung-jawab', 'label' => 'Ketersediaan & Batasan'],
            ['id' => 'english-summary', 'label' => 'English Summary'],
            ['id' => 'penghentian-kontak', 'label' => 'Penghentian & Kontak'],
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
            Terms of Service (Syarat &amp; Ketentuan)
        </h1>
        <p class="mt-2 text-sm sm:text-base text-slate-600 leading-relaxed max-w-3xl">
            Syarat dan ketentuan ini mengatur akses serta penggunaan seluruh fitur operasional pada platform {{ $appName }} ({{ $appHost }}).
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
            <section id="penerimaan" class="scroll-mt-24 space-y-3">
                <h2 class="text-lg font-extrabold text-slate-900">1. Penerimaan Ketentuan</h2>
                <p>
                    Dengan mengakses, mendaftar, atau menggunakan layanan {{ $appName }} (<span class="font-medium text-slate-900">{{ $appUrl }}</span>), Anda menyatakan telah membaca, memahami, dan menyetujui untuk terikat oleh Syarat &amp; Ketentuan ini beserta
                    <a href="{{ route('legal.privacy') }}" class="font-semibold text-indigo-700 underline underline-offset-2 hover:text-indigo-900">Kebijakan Privasi (Privacy Policy)</a>
                    kami. Apabila Anda tidak menyetujui ketentuan ini, harap hentikan penggunaan aplikasi.
                </p>
            </section>

            <section id="deskripsi-layanan" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
                <h2 class="text-lg font-extrabold text-slate-900">2. Deskripsi Layanan</h2>
                <p>
                    {{ $appName }} menyediakan sistem manajemen operasional penjualan dan keuangan berbasis web untuk kebutuhan tim internal, meliputi pencatatan order (manual, batch, impor Excel, dan bantuan AI), pelacakan paket return, pencatatan spend iklan harian, rekonsiliasi dana COD, analitik performa tim, CS, produk, dan wilayah berbasis Box dan PV, serta integrasi opsional WhatsApp Business dan Google Contacts.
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
                <p>Dalam menggunakan {{ $appName }}, Anda setuju untuk tidak:</p>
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
                        <strong class="text-slate-900">Google Contacts (Opsional):</strong> Penautan akun Google untuk auto-save kontak prospek bersifat sukarela dan berada sepenuhnya di bawah kontrol pengguna (nonaktif secara bawaan sampai diaktifkan). Anda wajib memastikan akun Google yang ditautkan adalah milik Anda atau akun kerja yang sah.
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

            <section id="english-summary" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
                <h2 class="text-lg font-extrabold text-slate-900">8. English Terms of Service Summary</h2>
                <p>
                    By accessing or using {{ $appName }} ({{ $appUrl }}), authorized team members agree to use the platform strictly for legitimate sales, advertising, COD reconciliation, and customer service operations in accordance with their assigned team role. Optional integrations with Google Sign-In, Google Contacts, WhatsApp Business, and AI parsing remain under each user's control and responsibility. The service is provided on an "as-is" basis, and access may be suspended or revoked for violations of these terms or termination of team membership.
                </p>
            </section>

            <section id="penghentian-kontak" class="scroll-mt-24 space-y-3 pt-6 border-t border-slate-100">
                <h2 class="text-lg font-extrabold text-slate-900">9. Penghentian Akses, Perubahan Ketentuan, &amp; Kontak</h2>
                <p>
                    Pengelola berhak membatasi, menangguhkan, atau menghentikan akses akun apabila terjadi pelanggaran terhadap ketentuan ini, berakhirnya keanggotaan dalam tim, atau demi menjaga keamanan sistem.
                </p>
                <p>
                    Ketentuan ini dapat diperbarui sewaktu-waktu dan mulai berlaku sejak tanggal pembaruan yang tercantum di bagian atas halaman ini. Pertanyaan mengenai Syarat &amp; Ketentuan dapat dikirimkan ke
                    <a href="mailto:{{ $contactEmail }}" class="font-bold text-indigo-700 underline underline-offset-2 hover:text-indigo-900">{{ $contactEmail }}</a>.
                </p>
            </section>
        </article>
    </div>
@endsection

