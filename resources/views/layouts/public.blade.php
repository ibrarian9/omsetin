<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('meta_description', $appName . ' adalah platform manajemen operasional penjualan, iklan harian, keuangan COD, dan integrasi Google Contacts untuk tim internal.')">
    @if (filled(config('services.google.site_verification')))
    <meta name="google-site-verification" content="{{ config('services.google.site_verification') }}">
    @endif
    <title>@yield('title', $appName)</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[#f4f6fb] text-slate-800 flex flex-col font-sans antialiased">
    @php
        $activePage = $activePage ?? 'home';
        $isAuth = auth()->check();
        $primaryHref = $isAuth ? route($authHomeRoute ?? 'dashboard') : route('login');
        $primaryLabel = $isAuth ? 'Buka Aplikasi' : 'Masuk';
    @endphp

    <header class="sticky top-0 z-30 bg-white/95 backdrop-blur-md border-b border-slate-200">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="min-h-[64px] py-2 flex items-center justify-between gap-3">
                <a
                    href="{{ route('home') }}"
                    class="inline-flex items-center gap-2.5 rounded-xl py-1 pr-2 min-w-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                >
                    <span class="h-9 w-9 shrink-0 rounded-xl bg-indigo-600 flex items-center justify-center text-white font-black text-lg select-none" aria-hidden="true">O</span>
                    <span class="min-w-0">
                        <span class="block text-sm sm:text-base font-extrabold text-slate-900 tracking-tight leading-none truncate">{{ $appName }}</span>
                        <span class="block text-[11px] font-medium text-slate-600 mt-0.5 truncate">Operasional Penjualan &amp; Keuangan</span>
                    </span>
                </a>

                <nav aria-label="Navigasi publik utama" class="hidden md:flex items-center gap-1 rounded-xl bg-slate-100 p-1 border border-slate-200/80">
                    <a
                        href="{{ route('home') }}"
                        @if ($activePage === 'home') aria-current="page" @endif
                        class="inline-flex items-center px-3.5 py-2 rounded-lg text-xs font-bold transition {{ $activePage === 'home' ? 'bg-white text-indigo-700 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Beranda
                    </a>
                    <a
                        href="{{ route('legal.privacy') }}"
                        @if ($activePage === 'privacy') aria-current="page" @endif
                        class="inline-flex items-center px-3.5 py-2 rounded-lg text-xs font-bold transition {{ $activePage === 'privacy' ? 'bg-white text-indigo-700 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Privacy Policy
                    </a>
                    <a
                        href="{{ route('legal.terms') }}"
                        @if ($activePage === 'terms') aria-current="page" @endif
                        class="inline-flex items-center px-3.5 py-2 rounded-lg text-xs font-bold transition {{ $activePage === 'terms' ? 'bg-white text-indigo-700 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Terms of Service
                    </a>
                </nav>

                <a
                    href="{{ $primaryHref }}"
                    class="min-h-[44px] md:min-h-[38px] inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition shrink-0"
                >
                    <span>{{ $primaryLabel }}</span>
                </a>
            </div>

            <nav aria-label="Navigasi publik mobile" class="md:hidden pb-2.5 grid grid-cols-3 gap-1.5">
                <a
                    href="{{ route('home') }}"
                    @if ($activePage === 'home') aria-current="page" @endif
                    class="min-h-[44px] inline-flex items-center justify-center px-2 py-2 rounded-xl text-xs font-bold border text-center transition {{ $activePage === 'home' ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100' }}"
                >
                    Beranda
                </a>
                <a
                    href="{{ route('legal.privacy') }}"
                    @if ($activePage === 'privacy') aria-current="page" @endif
                    class="min-h-[44px] inline-flex items-center justify-center px-2 py-2 rounded-xl text-xs font-bold border text-center transition {{ $activePage === 'privacy' ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100' }}"
                >
                    Privacy Policy
                </a>
                <a
                    href="{{ route('legal.terms') }}"
                    @if ($activePage === 'terms') aria-current="page" @endif
                    class="min-h-[44px] inline-flex items-center justify-center px-2 py-2 rounded-xl text-xs font-bold border text-center transition {{ $activePage === 'terms' ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100' }}"
                >
                    Terms
                </a>
            </nav>
        </div>
    </header>

    <main class="flex-1 mx-auto w-full max-w-5xl px-4 sm:px-6 lg:px-8 py-6 sm:py-10">
        @yield('content')
    </main>

    <footer class="mt-8 border-t border-slate-200 bg-white">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 py-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-600">
            <div class="text-center sm:text-left">
                <span class="font-bold text-slate-900">{{ $appName }}</span>
                <span class="mx-1.5 text-slate-400">&middot;</span>
                <span>&copy; {{ date('Y') }} {{ $appHost }}. Seluruh hak cipta dilindungi.</span>
            </div>
            <nav aria-label="Tautan footer publik" class="flex flex-wrap items-center justify-center gap-4">
                <a
                    href="{{ route('home') }}"
                    class="min-h-[44px] sm:min-h-0 inline-flex items-center py-1 font-semibold hover:text-indigo-700 transition {{ $activePage === 'home' ? 'text-indigo-700 underline underline-offset-4' : 'text-slate-600' }}"
                >
                    Beranda
                </a>
                <a
                    href="{{ route('legal.privacy') }}"
                    class="min-h-[44px] sm:min-h-0 inline-flex items-center py-1 font-semibold hover:text-indigo-700 transition {{ $activePage === 'privacy' ? 'text-indigo-700 underline underline-offset-4' : 'text-slate-600' }}"
                >
                    Privacy Policy
                </a>
                <a
                    href="{{ route('legal.terms') }}"
                    class="min-h-[44px] sm:min-h-0 inline-flex items-center py-1 font-semibold hover:text-indigo-700 transition {{ $activePage === 'terms' ? 'text-indigo-700 underline underline-offset-4' : 'text-slate-600' }}"
                >
                    Terms of Service
                </a>
                <a
                    href="mailto:{{ $contactEmail }}"
                    class="min-h-[44px] sm:min-h-0 inline-flex items-center py-1 font-semibold text-slate-600 hover:text-indigo-700 transition"
                >
                    {{ $contactEmail }}
                </a>
            </nav>
        </div>
    </footer>
</body>
</html>

