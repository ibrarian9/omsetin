<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ChevronDown, FileText, LogIn, ShieldCheck } from 'lucide-vue-next';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

export interface LegalSectionLink {
    id: string;
    label: string;
}

defineProps<{
    appName: string;
    appUrl: string;
    contactEmail: string;
    effectiveDate: string;
    pageTitle: string;
    pageSubtitle: string;
    activeTab: 'privacy' | 'terms';
    sections: LegalSectionLink[];
}>();

const page = usePage();
const isAuthenticated = computed(() => Boolean((page.props as any)?.auth?.user));
const authHomeRoute = computed<string>(() => String((page.props as any)?.auth?.home_route || 'dashboard'));
const currentYear = new Date().getFullYear();
</script>

<template>
    <div class="min-h-screen bg-[#f4f6fb] text-slate-800 flex flex-col antialiased">
        <!-- Sticky Public Header -->
        <header class="sticky top-0 z-30 bg-white/95 backdrop-blur-md border-b border-slate-200">
            <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
                <div class="min-h-[64px] py-2 flex items-center justify-between gap-3">
                    <Link
                        :href="isAuthenticated ? route(authHomeRoute) : route('login')"
                        class="inline-flex items-center gap-2.5 rounded-xl py-1 pr-2 min-w-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        <ApplicationLogo class="h-9 w-9 shrink-0" />
                        <div class="min-w-0">
                            <div class="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight leading-none truncate">
                                {{ appName }}
                            </div>
                            <div class="text-[11px] font-medium text-slate-600 mt-0.5 truncate">
                                Dokumen Legal Publik
                            </div>
                        </div>
                    </Link>

                    <!-- Desktop Public Legal Menu -->
                    <nav
                        aria-label="Navigasi dokumen legal"
                        class="hidden md:flex items-center gap-1 rounded-xl bg-slate-100 p-1 border border-slate-200/80"
                    >
                        <Link
                            :href="route('legal.privacy')"
                            :aria-current="activeTab === 'privacy' ? 'page' : undefined"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-bold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            :class="activeTab === 'privacy'
                                ? 'bg-white text-indigo-700 shadow-xs'
                                : 'text-slate-600 hover:text-slate-900'"
                        >
                            <ShieldCheck class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>Privacy Policy</span>
                        </Link>
                        <Link
                            :href="route('legal.terms')"
                            :aria-current="activeTab === 'terms' ? 'page' : undefined"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-bold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            :class="activeTab === 'terms'
                                ? 'bg-white text-indigo-700 shadow-xs'
                                : 'text-slate-600 hover:text-slate-900'"
                        >
                            <FileText class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>Terms of Service</span>
                        </Link>
                    </nav>

                    <!-- Single Primary Header Action -->
                    <Link
                        :href="isAuthenticated ? route(authHomeRoute) : route('login')"
                        class="min-h-[44px] md:min-h-[38px] inline-flex items-center justify-center gap-2 px-3.5 sm:px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition shrink-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2"
                    >
                        <ArrowLeft v-if="isAuthenticated" class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <LogIn v-else class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>{{ isAuthenticated ? 'Kembali ke Aplikasi' : 'Masuk' }}</span>
                    </Link>
                </div>

                <!-- Mobile Public Legal Menu Bar -->
                <nav
                    aria-label="Navigasi dokumen legal mobile"
                    class="md:hidden pb-2.5 grid grid-cols-2 gap-2"
                >
                    <Link
                        :href="route('legal.privacy')"
                        :aria-current="activeTab === 'privacy' ? 'page' : undefined"
                        class="min-h-[44px] inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold border transition"
                        :class="activeTab === 'privacy'
                            ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                            : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'"
                    >
                        <ShieldCheck class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>Privacy Policy</span>
                    </Link>
                    <Link
                        :href="route('legal.terms')"
                        :aria-current="activeTab === 'terms' ? 'page' : undefined"
                        class="min-h-[44px] inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold border transition"
                        :class="activeTab === 'terms'
                            ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                            : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'"
                    >
                        <FileText class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>Terms of Service</span>
                    </Link>
                </nav>
            </div>
        </header>

        <!-- Main Reading Area -->
        <main class="flex-1 mx-auto w-full max-w-5xl px-4 sm:px-6 lg:px-8 py-6 sm:py-10">
            <!-- Document Hero Summary -->
            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-8 shadow-xs">
                <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-indigo-700">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-100">
                        <ShieldCheck v-if="activeTab === 'privacy'" class="h-3.5 w-3.5" aria-hidden="true" />
                        <FileText v-else class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Akses Publik</span>
                    </span>
                    <span class="text-slate-600">Berlaku sejak {{ effectiveDate }}</span>
                </div>
                <h1 class="mt-3 text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                    {{ pageTitle }}
                </h1>
                <p class="mt-2 text-sm sm:text-base text-slate-600 leading-relaxed max-w-3xl">
                    {{ pageSubtitle }}
                </p>
            </div>

            <!-- Mobile Collapsible Table of Contents -->
            <details class="mt-4 lg:hidden rounded-2xl bg-white border border-slate-200 shadow-xs group">
                <summary class="min-h-[48px] px-4 py-3 flex items-center justify-between gap-2 text-xs font-bold uppercase tracking-wider text-slate-700 cursor-pointer list-none select-none">
                    <span>Daftar Isi ({{ sections.length }} Bagian)</span>
                    <ChevronDown class="h-4 w-4 text-slate-500 transition-transform group-open:rotate-180" aria-hidden="true" />
                </summary>
                <ol class="px-4 pb-4 pt-1 space-y-1 border-t border-slate-100">
                    <li v-for="(section, idx) in sections" :key="section.id">
                        <a
                            :href="`#${section.id}`"
                            class="min-h-[40px] flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 transition"
                        >
                            <span class="text-xs font-mono font-bold text-slate-400 w-5 shrink-0">{{ idx + 1 }}.</span>
                            <span>{{ section.label }}</span>
                        </a>
                    </li>
                </ol>
            </details>

            <!-- Content Grid: Desktop Sticky TOC + Article -->
            <div class="mt-6 lg:grid lg:grid-cols-12 lg:gap-8 items-start">
                <aside class="hidden lg:block lg:col-span-3 sticky top-24">
                    <div class="rounded-2xl bg-white border border-slate-200 p-4 shadow-xs">
                        <div class="text-xs font-bold uppercase tracking-wider text-slate-500 px-2 pb-2 border-b border-slate-100">
                            Daftar Isi
                        </div>
                        <ol class="mt-2 space-y-1">
                            <li v-for="(section, idx) in sections" :key="section.id">
                                <a
                                    :href="`#${section.id}`"
                                    class="flex items-start gap-2 rounded-lg px-2 py-1.5 text-xs font-semibold text-slate-600 hover:bg-indigo-50 hover:text-indigo-700 transition leading-snug"
                                >
                                    <span class="font-mono text-slate-400 shrink-0">{{ idx + 1 }}.</span>
                                    <span>{{ section.label }}</span>
                                </a>
                            </li>
                        </ol>
                    </div>
                </aside>

                <article class="lg:col-span-9 rounded-2xl bg-white border border-slate-200 p-5 sm:p-8 shadow-xs space-y-8 text-sm leading-relaxed text-slate-700">
                    <slot />
                </article>
            </div>
        </main>

        <!-- Public Footer -->
        <footer class="mt-8 border-t border-slate-200 bg-white">
            <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 py-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-600">
                <div class="text-center sm:text-left">
                    <span class="font-bold text-slate-900">{{ appName }}</span>
                    <span class="mx-1.5 text-slate-400">&middot;</span>
                    <span>&copy; {{ currentYear }} Hak cipta dilindungi.</span>
                </div>
                <nav aria-label="Tautan footer legal" class="flex flex-wrap items-center justify-center gap-4">
                    <Link
                        :href="route('legal.privacy')"
                        class="py-1 font-semibold hover:text-indigo-700 transition"
                        :class="activeTab === 'privacy' ? 'text-indigo-700 underline underline-offset-4' : 'text-slate-600'"
                    >
                        Privacy Policy
                    </Link>
                    <Link
                        :href="route('legal.terms')"
                        class="py-1 font-semibold hover:text-indigo-700 transition"
                        :class="activeTab === 'terms' ? 'text-indigo-700 underline underline-offset-4' : 'text-slate-600'"
                    >
                        Terms of Service
                    </Link>
                    <a
                        :href="`mailto:${contactEmail}`"
                        class="py-1 font-semibold text-slate-600 hover:text-indigo-700 transition"
                    >
                        {{ contactEmail }}
                    </a>
                </nav>
            </div>
        </footer>
    </div>
</template>

