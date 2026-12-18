@extends('layouts.public')

@section('title', $appName . ' - Platform Operasional Penjualan, Iklan & Keuangan Tim')
@section('meta_description', $appName . ' adalah aplikasi web manajemen operasional penjualan online multi-tim untuk pencatatan order, belanja iklan harian, rekonsiliasi COD, pelacakan return, dan sinkronisasi kontak prospek Google Contacts.')

@section('content')
    @php
        $isAuth = auth()->check();
        $primaryHref = $isAuth ? route($authHomeRoute ?? 'dashboard') : route('login');
        $primaryLabel = $isAuth ? 'Buka Dashboard Aplikasi' : 'Masuk ke Aplikasi';
    @endphp

    <!-- Hero: Clear Purpose of Application -->
    <section class="rounded-3xl bg-white border border-slate-200 p-6 sm:p-10 shadow-xs">
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-lg bg-indigo-50 border border-indigo-100 text-xs font-bold text-indigo-700">
            <span>Aplikasi Manajemen Operasional Multi-Tim</span>
        </div>

        <h1 class="mt-4 text-2xl sm:text-4xl font-extrabold text-slate-900 tracking-tight leading-tight max-w-3xl">
            {{ $appName }} menyatukan pencatatan order, belanja iklan, keuangan COD, dan manajemen prospek CS dalam satu sistem.
        </h1>

        <p class="mt-4 text-sm sm:text-base text-slate-700 leading-relaxed max-w-3xl">
            {{ $appName }} (<span class="font-semibold text-slate-900">{{ $appHost }}</span>) membantu tim penjualan online mengelola alur kerja harian dari hulu ke hilir: mulai dari penanganan prospek WhatsApp Business oleh Customer Service, pencatatan order dan paket return berbasis Box &amp; PV, verifikasi spend iklan harian per Advertiser, hingga rekonsiliasi pencairan dana COD ekspedisi.
        </p>

        <div class="mt-4 rounded-2xl bg-slate-50 border border-slate-200/90 p-4 text-xs sm:text-sm text-slate-700 leading-relaxed max-w-3xl">
            <strong class="text-slate-900">About {{ $appName }} (English Overview):</strong>
            {{ $appName }} is a multi-team sales, advertising, COD finance, and customer service operations web application. Authorized teams use {{ $appName }} to record orders, track product returns and box/PV performance, reconcile COD payouts, verify daily ad spend, and optionally connect Google Sign-In and Google Contacts so CS staff can save unsaved WhatsApp sales leads directly into their own Google Contacts without duplicates.
        </div>

        <div class="mt-6 flex flex-wrap items-center gap-3">
            <a
                href="{{ $primaryHref }}"
                class="min-h-[44px] inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold shadow-xs transition"
            >
                {{ $primaryLabel }}
            </a>
            <a
                href="{{ route('legal.privacy') }}"
                class="min-h-[44px] inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 text-sm font-semibold transition"
            >
                Baca Privacy Policy
            </a>
            <a
                href="{{ route('legal.terms') }}"
                class="min-h-[44px] inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 text-sm font-semibold transition"
            >
                Terms of Service
            </a>
        </div>
    </section>

    <!-- Core Modules -->
    <section aria-labelledby="fitur-utama" class="mt-8">
        <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-2 mb-4">
            <div>
                <h2 id="fitur-utama" class="text-xl font-extrabold text-slate-900 tracking-tight">
                    Fungsi Utama Aplikasi
                </h2>
                <p class="text-sm text-slate-600 mt-1">
                    Seluruh modul dirancang khusus untuk kebutuhan operasional harian tim iklan, CS, finance, dan akuntansi.
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-2">
                <div class="text-xs font-mono font-bold text-indigo-700">01 &middot; ORDER &amp; RETURN</div>
                <h3 class="text-base font-extrabold text-slate-900">Pencatatan Order &amp; Tracker Return</h3>
                <p class="text-sm text-slate-600 leading-relaxed">
                    Mendukung input order satuan, batch, impor file Excel (<code>.xlsx</code>) dengan deteksi duplikat otomatis, serta bantuan ekstraksi teks chat. Modul Tracker Return memantau posisi paket kembali, jumlah box/sachet, dan kerugian ongkir balik COD (2x ongkir).
                </p>
            </div>

            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-2">
                <div class="text-xs font-mono font-bold text-indigo-700">02 &middot; IKLAN &amp; KEUANGAN COD</div>
                <h3 class="text-base font-extrabold text-slate-900">Spend Iklan Harian &amp; Rekonsiliasi COD</h3>
                <p class="text-sm text-slate-600 leading-relaxed">
                    Advertiser dan Finance mencatat belanja iklan harian, memverifikasi tagihan tarif modal bertingkat (Advertiser/JD vs Ketua Tim), merekonsiliasi dana COD yang cair dari ekspedisi, serta memantau pengiriman bonus.
                </p>
            </div>

            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-2">
                <div class="text-xs font-mono font-bold text-indigo-700">03 &middot; ANALITIK BOX &amp; PV</div>
                <h3 class="text-base font-extrabold text-slate-900">Komparasi Tim, Scorecard CS, Produk &amp; Wilayah</h3>
                <p class="text-sm text-slate-600 leading-relaxed">
                    Menyajikan peringkat performa CS berbasis jumlah Box, kalkulasi PV (Point Value) penjual per produk, analisa produk terlaris, rasio repeat order, tingkat return, serta persebaran wilayah pembeli per provinsi.
                </p>
            </div>

            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-2">
                <div class="text-xs font-mono font-bold text-indigo-700">04 &middot; WHATSAPP &amp; GOOGLE CONTACTS</div>
                <h3 class="text-base font-extrabold text-slate-900">Manajemen Prospek WA Business &amp; Auto-Save Kontak</h3>
                <p class="text-sm text-slate-600 leading-relaxed">
                    CS dapat menarik riwayat chat WhatsApp Business, mencatat ID prospek valid, dan secara opsional menghubungkan akun Google untuk menyimpan nomor prospek yang belum tersimpan langsung ke Google Contacts tanpa duplikasi.
                </p>
            </div>
        </div>
    </section>

    <!-- Google API Transparency Section -->
    <section aria-labelledby="integrasi-google" class="mt-8 rounded-2xl bg-white border border-slate-200 p-6 sm:p-8 shadow-xs space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="integrasi-google" class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight">
                Transparansi Penggunaan Data Google (Google OAuth &amp; Google Contacts)
            </h2>
            <span class="px-2.5 py-1 rounded-lg bg-slate-100 border border-slate-200 text-xs font-bold text-slate-700">
                Opsional &amp; Kendali Penuh Pengguna
            </span>
        </div>

        <p class="text-sm text-slate-700 leading-relaxed">
            {{ $appName }} menggunakan autentikasi Google OAuth 2.0 untuk dua keperluan terbatas yang dipilih langsung oleh pengguna:
        </p>

        <ul class="list-disc pl-5 space-y-2 text-sm text-slate-700 leading-relaxed">
            <li>
                <strong class="text-slate-900">Masuk dengan Google (Google Sign-In):</strong> Menggunakan izin dasar profil dan email (<code>openid</code>, <code>userinfo.email</code>, <code>userinfo.profile</code>) untuk memverifikasi identitas akun pengguna yang sudah terdaftar di tim.
            </li>
            <li>
                <strong class="text-slate-900">Sinkronisasi Kontak Prospek ke Google Contacts:</strong> Menggunakan izin Google People API (<code>https://www.googleapis.com/auth/contacts</code>) secara opsional pada menu WA Business untuk memeriksa daftar nomor yang sudah ada (anti-duplikat) dan menyimpan nomor calon pembeli baru ke Google Contacts milik CS tersebut. Fitur auto-save berstatus nonaktif secara bawaan hingga pengguna mengaktifkannya sendiri.
            </li>
        </ul>

        <div class="rounded-xl bg-indigo-50/70 border border-indigo-200 p-4 text-xs sm:text-sm text-slate-800 leading-relaxed">
            {{ $appName }}'s use and transfer to any other app of information received from Google APIs adheres to the
            <a
                href="https://developers.google.com/terms/api-services-user-data-policy"
                target="_blank"
                rel="noopener noreferrer"
                class="font-bold text-indigo-700 underline underline-offset-2 hover:text-indigo-900"
            >Google API Services User Data Policy</a>,
            including the Limited Use requirements. We do not sell Google user data, do not use it for advertising, and do not use Google Workspace API data to train generalized AI/ML models.
        </div>

        <div class="pt-2 flex flex-wrap items-center gap-4 text-sm">
            <a
                href="{{ route('legal.privacy') }}"
                class="font-bold text-indigo-700 underline underline-offset-4 hover:text-indigo-900"
            >
                Lihat Kebijakan Privasi Lengkap (Privacy Policy)
            </a>
            <a
                href="{{ route('legal.terms') }}"
                class="font-bold text-indigo-700 underline underline-offset-4 hover:text-indigo-900"
            >
                Lihat Syarat &amp; Ketentuan (Terms of Service)
            </a>
        </div>
    </section>

    <!-- Supported Roles & Contact -->
    <section aria-labelledby="peran-dan-kontak" class="mt-8 rounded-2xl bg-slate-900 text-white p-6 sm:p-8 shadow-xs">
        <div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-center">
            <div class="md:col-span-8 space-y-2">
                <h2 id="peran-dan-kontak" class="text-lg font-extrabold text-white">
                    Dirancang untuk Isolasi Akses Multi-Tim &amp; 7 Peran Operasional
                </h2>
                <p class="text-sm text-slate-300 leading-relaxed">
                    Mendukung peran Owner, Akuntansi, Ketua Tim/Dealer, Finance Tim, Junior Dealer (JD), Advertiser, dan Customer Service (CS) dengan pengaturan hak akses menu granular serta audit log keamanan.
                </p>
                <p class="text-xs text-slate-300 pt-1">
                    Butuh bantuan akses akun atau pertanyaan terkait privasi? Hubungi kami di
                    <a href="mailto:{{ $contactEmail }}" class="font-bold text-indigo-300 underline underline-offset-2 hover:text-white">{{ $contactEmail }}</a>.
                </p>
            </div>
            <div class="md:col-span-4 flex md:justify-end">
                <a
                    href="{{ $primaryHref }}"
                    class="min-h-[44px] w-full md:w-auto inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-white hover:bg-slate-100 text-slate-900 text-sm font-bold transition"
                >
                    {{ $primaryLabel }}
                </a>
            </div>
        </div>
    </section>
@endsection

