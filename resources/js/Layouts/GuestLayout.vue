<script setup lang="ts">
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

withDefaults(
    defineProps<{
        variant?: 'split' | 'centered' | 'stage';
    }>(),
    {
        variant: 'centered',
    }
);

const workspaceModules = [
    {
        code: '01',
        title: 'Daftar Order & Resi Ekspedisi',
        desc: 'Catat transaksi COD atau transfer, impor dari chat WA atau tabel massal, dan pantau status kirim paket.',
    },
    {
        code: '02',
        title: 'Spend Iklan Harian',
        desc: 'Rekap belanja iklan harian per pengiklan lengkap dengan kalkulasi PPN 1% dan rasio omset terhadap spend.',
    },
    {
        code: '03',
        title: 'Rekon COD & Pencairan JD',
        desc: 'Cocokkan dana COD yang cair dari kurir serta pantau saldo siap cair milik Junior Dealer.',
    },
    {
        code: '04',
        title: 'Analisa Produk & Wilayah',
        desc: 'Lihat ranking paket paling laris, repeat order, tingkat retur, dan sebaran daerah pembeli.',
    },
];
</script>

<template>
    <div class="min-h-screen bg-[#f4f6fb] flex flex-col justify-between px-4 py-6 sm:px-6 sm:py-10">
        <!-- Full Stage Canvas (Interactive Sliding Auth) -->
        <main
            v-if="variant === 'stage'"
            class="my-auto mx-auto w-full max-w-[1060px]"
        >
            <slot />
        </main>

        <!-- Split Interactive Workspace Layout (Form on Left, Showcase on Right) -->
        <main
            v-else-if="variant === 'split'"
            class="my-auto mx-auto w-full max-w-[1040px]"
        >
            <div class="rounded-3xl border border-slate-200/90 bg-white shadow-xl shadow-slate-900/5 lg:grid lg:grid-cols-12 lg:min-h-[650px] overflow-hidden">
                <!-- Left Slot on Desktop, First on Mobile (Login & Register slide inside here) -->
                <section
                    aria-label="Formulir akun"
                    class="order-1 lg:order-1 lg:col-span-6 bg-white px-6 py-7 sm:px-9 sm:py-9 lg:px-11 lg:py-10 flex flex-col justify-between"
                >
                    <slot />
                </section>

                <!-- Right Showcase Panel on Desktop, Stacked cleanly below on Mobile/Tablet -->
                <aside
                    aria-label="Ringkasan modul sistem"
                    class="order-2 lg:order-2 lg:col-span-6 bg-slate-900 text-white px-6 py-8 sm:px-9 sm:py-9 lg:p-11 flex flex-col justify-between gap-7 border-t border-slate-800 lg:border-t-0 lg:border-l lg:border-slate-800"
                >
                    <slot name="showcase">
                        <div>
                            <a
                                href="/"
                                class="inline-flex mb-6 items-center gap-3 rounded-xl py-1 pr-2 text-white"
                            >
                                <ApplicationLogo class="h-10 w-10 shrink-0" />
                                <div>
                                    <div class="text-lg font-extrabold tracking-tight text-white leading-none">Omsetin</div>
                                    <div class="text-xs font-medium text-slate-300 mt-1">Operasional Iklan, Order &amp; Keuangan</div>
                                </div>
                            </a>

                            <div class="space-y-2">
                                <h2 class="text-lg sm:text-xl font-bold leading-snug text-white tracking-tight">
                                    Pantau order, belanja iklan, dan pencairan tim dalam satu ruang kerja.
                                </h2>
                                <p class="text-xs sm:text-sm leading-relaxed text-slate-300">
                                    Setiap akun otomatis menyesuaikan menu sesuai porsi tugas harian Anda.
                                </p>
                            </div>

                            <ol class="mt-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-4 pt-4 border-t border-slate-800">
                                <li
                                    v-for="item in workspaceModules"
                                    :key="item.code"
                                    class="flex items-start gap-3"
                                >
                                    <span class="font-mono text-xs font-bold text-indigo-300 pt-0.5 shrink-0">
                                        {{ item.code }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="text-sm font-bold text-white leading-snug">
                                            {{ item.title }}
                                        </div>
                                        <p class="text-xs leading-relaxed text-slate-300 mt-0.5">
                                            {{ item.desc }}
                                        </p>
                                    </div>
                                </li>
                            </ol>
                        </div>

                        <div class="border-t border-slate-800 pt-4 text-xs leading-relaxed text-slate-300">
                            Mendukung akses peran Owner, Akuntansi, Ketua Tim, Finance Tim, Advertiser, Junior Dealer, dan CS.
                        </div>
                    </slot>
                </aside>
            </div>
        </main>

        <!-- Compact Centered Layout (Password Reset, Email Verification, Confirm Password) -->
        <main
            v-else
            class="my-auto mx-auto w-full max-w-[440px]"
        >
            <div class="flex justify-center">
                <a
                    href="/"
                    class="inline-flex items-center gap-3 rounded-xl px-2 py-1"
                >
                    <ApplicationLogo class="h-11 w-11 shrink-0" />
                    <div>
                        <div class="text-xl font-extrabold text-slate-900 tracking-tight leading-none">Omsetin</div>
                        <div class="text-xs font-medium text-slate-600 mt-1">Portal Operasional &amp; Keuangan</div>
                    </div>
                </a>
            </div>

            <div class="mt-6 w-full bg-white px-6 py-7 shadow-sm border border-slate-200 rounded-2xl">
                <slot />
            </div>
        </main>

        <footer class="mt-8 text-center text-xs text-slate-600 space-y-2">
            <nav
                aria-label="Menu dokumen legal publik"
                class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1"
            >
                <a
                    :href="route('home')"
                    class="min-h-[44px] sm:min-h-[32px] inline-flex items-center px-1.5 font-semibold text-slate-700 hover:text-indigo-700 underline-offset-4 hover:underline transition"
                >
                    Beranda
                </a>
                <span class="text-slate-300" aria-hidden="true">&middot;</span>
                <a
                    :href="route('legal.privacy')"
                    class="min-h-[44px] sm:min-h-[32px] inline-flex items-center px-1.5 font-semibold text-slate-700 hover:text-indigo-700 underline-offset-4 hover:underline transition"
                >
                    Privacy Policy
                </a>
                <span class="text-slate-300" aria-hidden="true">&middot;</span>
                <a
                    :href="route('legal.terms')"
                    class="min-h-[44px] sm:min-h-[32px] inline-flex items-center px-1.5 font-semibold text-slate-700 hover:text-indigo-700 underline-offset-4 hover:underline transition"
                >
                    Terms of Service
                </a>
            </nav>
            <p>
                Hubungi Owner atau Ketua Tim Anda apabila akun belum terhubung ke tim aktif.
            </p>
        </footer>
    </div>
</template>
