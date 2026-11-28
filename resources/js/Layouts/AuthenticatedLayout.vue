<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import TeamSwitcher from '@/Components/TeamSwitcher.vue';
import {
    LayoutGrid,
    ClipboardList,
    FilePlus,
    PieChart,
    Wallet,
    CircleDollarSign,
    BarChart3,
    Users,
    Building2,
    Package,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    X,
    LogOut,
    BookOpen,
    HelpCircle,
    Loader2,
    UserCog,
    ShieldCheck,
    KeyRound,
    ChevronDown,
    User as UserIcon,
    History,
    MessageSquareCheck,
    MapPinned,
    CheckCircle2,
    AlertCircle,
    Info,
} from 'lucide-vue-next';

interface FlashBag {
    success?: string | null;
    error?: string | null;
    status?: string | null;
}

const page = usePage();
const isFlashDismissed = ref(false);

watch(
    () => page.props,
    () => {
        isFlashDismissed.value = false;
    }
);

const activeFlash = computed<{ tone: 'error' | 'success' | 'status'; message: string } | null>(() => {
    if (isFlashDismissed.value) return null;
    const flash = (page.props as { flash?: FlashBag }).flash;
    if (!flash) return null;
    if (flash.error) return { tone: 'error', message: flash.error };
    if (flash.success) return { tone: 'success', message: flash.success };
    if (flash.status) return { tone: 'status', message: flash.status };
    return null;
});

const isSidebarOpen = ref(true);
const isMobileMenuOpen = ref(false);
const isUserMenuOpen = ref(false);
const userMenuRef = ref<HTMLElement | null>(null);
const isPageLoading = ref(false);

let removeStartListener: (() => void) | null = null;
let removeFinishListener: (() => void) | null = null;

function handleDocumentClick(event: MouseEvent) {
    if (isUserMenuOpen.value && userMenuRef.value && !userMenuRef.value.contains(event.target as Node)) {
        isUserMenuOpen.value = false;
    }
}

function formatGlobalRole(role?: string, isTeamFinance?: boolean, roleSummary?: string): string {
    if (role === 'owner') return 'Owner';
    if (role === 'accounting') return 'Akuntansi';
    if (roleSummary) return roleSummary;
    if (isTeamFinance) return 'Finance';
    return 'Anggota';
}

onMounted(() => {
    const savedState = localStorage.getItem('sidebar_expanded');
    if (savedState !== null) {
        isSidebarOpen.value = savedState === 'true';
    }

    document.addEventListener('click', handleDocumentClick);

    removeStartListener = router.on('start', () => {
        isPageLoading.value = true;
        isUserMenuOpen.value = false;
    });
    removeFinishListener = router.on('finish', () => {
        isPageLoading.value = false;
    });
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleDocumentClick);
    removeStartListener?.();
    removeFinishListener?.();
});

function toggleSidebar() {
    isSidebarOpen.value = !isSidebarOpen.value;
    localStorage.setItem('sidebar_expanded', String(isSidebarOpen.value));
}

function toggleMobileMenu() {
    isMobileMenuOpen.value = !isMobileMenuOpen.value;
}

const navGroups = [
    {
        label: 'Utama & Order',
        items: [
            {
                label: 'Dashboard',
                routeName: 'dashboard',
                title: 'Dashboard Eksekutif',
                active: () => route().current('dashboard'),
                icon: LayoutGrid,
            },
            {
                label: 'Daftar Order',
                routeName: 'orders.index',
                title: 'Daftar Orderan',
                active: () => route().current('orders.index'),
                icon: ClipboardList,
            },
            {
                label: 'Input Order',
                routeName: 'orders.ai-import',
                title: 'Input Order: Paste Chat, Batch & Satuan',
                active: () =>
                    route().current('orders.ai-import*') ||
                    route().current('orders.batch-create') ||
                    route().current('orders.create'),
                icon: FilePlus,
            },
            {
                label: 'Report Chat CS',
                routeName: 'cs-activity.index',
                title: 'Report Chat Harian & Closing Rate CS',
                active: () => route().current('cs-activity.*'),
                icon: MessageSquareCheck,
            },
        ],
    },
    {
        label: 'Iklan & Keuangan',
        items: [
            {
                label: 'Spend Iklan',
                routeName: 'ads.daily-analysis',
                title: 'Spend Iklan Harian & Batch',
                active: () => route().current('ads.*'),
                icon: PieChart,
            },
            {
                label: 'Rekon COD',
                routeName: 'finance.cod-reconciliation',
                title: 'Rekonsiliasi Dana COD',
                active: () => route().current('finance.cod-reconciliation'),
                icon: Wallet,
            },
            {
                label: 'Portal JD & Advertiser',
                routeName: 'advertiser-jd.index',
                title: 'Monitoring Advertiser, JD & Pencairan Profit',
                active: () => route().current('advertiser-jd.*'),
                icon: CircleDollarSign,
            },
        ],
    },
    {
        label: 'Performa & Master',
        items: [
            {
                label: 'Komparasi Tim',
                routeName: 'performance.teams',
                title: 'Komparasi Antar Tim',
                active: () => route().current('performance.teams'),
                icon: BarChart3,
            },
            {
                label: 'Scorecard CS',
                routeName: 'performance.members',
                title: 'Scorecard Anggota CS & Advertiser',
                active: () => route().current('performance.members'),
                icon: Users,
            },
            {
                label: 'Produk & Wilayah',
                routeName: 'analytics.products-regions',
                title: 'Analisa Produk Terlaris, Repeat, Return & Persebaran Daerah',
                active: () => route().current('analytics.*'),
                icon: MapPinned,
            },
            {
                label: 'Kelola Tim',
                routeName: 'teams.index',
                title: 'Tim Operasional & Junior Dealer',
                active: () => route().current('teams.*'),
                icon: Building2,
            },
            {
                label: 'Katalog Produk',
                routeName: 'products.index',
                title: 'Katalog Produk & Harga Tier',
                active: () => route().current('products.*'),
                icon: Package,
            },
            {
                label: 'Log Aktivitas',
                routeName: 'activity-logs.index',
                title: 'Log Aktivitas Input, Login & Perubahan Data per Tim',
                active: () => route().current('activity-logs.*'),
                icon: History,
            },
        ],
    },
    {
        label: 'Bantuan & Akun',
        items: [
            {
                label: 'Tutorial & FAQ',
                routeName: 'guide.tutorial',
                title: 'Panduan Pemula, Cara Input Order & FAQ',
                active: () => route().current('guide.tutorial'),
                icon: BookOpen,
            },
            {
                label: 'Profil & Keamanan',
                routeName: 'profile.edit',
                title: 'Informasi Profil, Password, Google & Sesi Login',
                active: () => route().current('profile.*'),
                icon: UserCog,
            },
        ],
    },
];
</script>

<template>
    <div class="min-h-screen bg-slate-100/90 flex flex-col md:flex-row antialiased text-slate-800">
        <!-- Mobile Backdrop -->
        <div
            v-if="isMobileMenuOpen"
            @click="isMobileMenuOpen = false"
            class="fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-sm md:hidden transition-opacity"
        ></div>

        <!-- Sidebar Navigation -->
        <aside
            :class="[
                isSidebarOpen ? 'w-60' : 'w-[72px]',
                isMobileMenuOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0',
            ]"
            class="fixed inset-y-0 left-0 z-50 flex flex-col bg-slate-900 text-slate-300 transition-all duration-300 ease-in-out border-r border-slate-800 shadow-xl md:static md:shadow-none shrink-0"
        >
            <!-- Sidebar Header / Logo -->
            <div class="h-16 flex items-center justify-between px-4 border-b border-slate-800/80">
                <Link
                    :href="route('dashboard')"
                    @click="isMobileMenuOpen = false"
                    class="flex items-center gap-3 overflow-hidden"
                >
                    <div class="h-9 w-9 shrink-0 rounded-xl bg-indigo-600 flex items-center justify-center text-white font-black text-lg">
                        O
                    </div>
                    <div v-if="isSidebarOpen" class="flex flex-col overflow-hidden">
                        <span class="font-extrabold text-sm text-white tracking-tight leading-tight truncate">Omsetin</span>
                        <span class="text-[11px] text-slate-300 font-medium tracking-wide truncate">Operasional &amp; Keuangan</span>
                    </div>
                </Link>

                <!-- Close Sidebar (Mobile) -->
                <button
                    @click="isMobileMenuOpen = false"
                    class="md:hidden p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800"
                    title="Tutup Menu"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- Navigation Links -->
            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5 scrollbar-thin scrollbar-thumb-slate-800">
                <div v-for="group in navGroups" :key="group.label" class="space-y-1">
                    <div
                        v-if="isSidebarOpen"
                        class="px-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-500"
                    >
                        {{ group.label }}
                    </div>
                    <div v-else class="border-t border-slate-800/80 my-2 first:hidden"></div>

                    <Link
                        v-for="item in group.items"
                        :key="item.routeName"
                        :href="route(item.routeName)"
                        @click="isMobileMenuOpen = false"
                        :title="item.title"
                        :class="[
                            item.active()
                                ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/30'
                                : 'text-slate-300 hover:bg-slate-800/80 hover:text-white',
                            isSidebarOpen ? 'px-3 justify-start' : 'px-0 justify-center',
                            'flex items-center gap-3 py-2.5 rounded-xl text-xs font-semibold transition',
                        ]"
                    >
                        <component :is="item.icon" class="h-[18px] w-[18px] shrink-0" />
                        <span v-if="isSidebarOpen" class="truncate">{{ item.label }}</span>
                    </Link>
                </div>
            </nav>

            <!-- Sidebar Footer: User Profile & Quick Actions -->
            <div class="p-3 border-t border-slate-800 bg-slate-950/60">
                <div class="flex items-center gap-2.5 overflow-hidden" :class="{ 'flex-col justify-center gap-2': !isSidebarOpen }">
                    <Link
                        :href="route('profile.edit')"
                        @click="isMobileMenuOpen = false"
                        class="flex items-center gap-3 min-w-0 flex-1 rounded-xl p-1 -m-1 hover:bg-slate-800/70 transition"
                        :class="{ 'justify-center flex-none': !isSidebarOpen }"
                        title="Buka Profil & Keamanan"
                    >
                        <img
                            v-if="$page.props.auth.user.avatar"
                            :src="$page.props.auth.user.avatar"
                            :alt="$page.props.auth.user.name"
                            referrerpolicy="no-referrer"
                            class="h-9 w-9 shrink-0 rounded-full object-cover border border-slate-700"
                        />
                        <div
                            v-else
                            class="h-9 w-9 shrink-0 rounded-full bg-indigo-600/20 border border-indigo-500/40 flex items-center justify-center font-bold text-xs text-indigo-200"
                        >
                            {{ $page.props.auth.user.name.charAt(0).toUpperCase() }}
                        </div>
                        <div v-if="isSidebarOpen" class="flex-1 min-w-0">
                            <div class="text-xs font-bold text-white truncate">{{ $page.props.auth.user.name }}</div>
                            <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold tracking-wider uppercase bg-slate-800 text-indigo-300 ring-1 ring-inset ring-indigo-500/30 mt-0.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                <span>{{ formatGlobalRole($page.props.auth.user.global_role, $page.props.auth.is_team_finance, $page.props.auth.permissions?.role_summary) }}</span>
                            </div>
                        </div>
                    </Link>
                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="p-1.5 text-slate-400 hover:text-rose-400 hover:bg-slate-800 rounded-lg transition cursor-pointer shrink-0"
                        title="Keluar Akun"
                    >
                        <LogOut class="h-4 w-4" />
                    </Link>
                </div>
            </div>
        </aside>

        <!-- Main Content Area -->
        <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
            <!-- Top Navbar Bar (Header) -->
            <header class="h-16 bg-white border-b border-slate-200 sticky top-0 z-30 shadow-xs flex items-center justify-between px-4 sm:px-6 lg:px-8">
                <div class="flex items-center gap-3">
                    <!-- Mobile Hamburger -->
                    <button
                        @click="toggleMobileMenu"
                        class="p-2 rounded-lg text-slate-600 hover:bg-slate-100 md:hidden focus:outline-none"
                        title="Buka Menu"
                    >
                        <Menu class="h-5 w-5" />
                    </button>

                    <!-- Desktop Collapse Button -->
                    <button
                        @click="toggleSidebar"
                        class="hidden md:flex p-2 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 transition focus:outline-none cursor-pointer"
                        :title="isSidebarOpen ? 'Kecilkan Sidebar' : 'Lebarkan Sidebar'"
                    >
                        <PanelLeftClose v-if="isSidebarOpen" class="h-5 w-5" />
                        <PanelLeftOpen v-else class="h-5 w-5" />
                    </button>

                    <!-- Team Switcher Selector -->
                    <div class="pl-2 border-l border-slate-200">
                        <TeamSwitcher />
                    </div>
                </div>

                <!-- Top Navbar Right: Help Shortcut & User Account Menu -->
                <div class="flex items-center gap-2.5">
                    <Link
                        :href="route('guide.tutorial')"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl border transition"
                        :class="route().current('guide.tutorial')
                            ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                            : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-slate-900'"
                        title="Buka Panduan Pemula & FAQ"
                    >
                        <HelpCircle class="h-4 w-4 shrink-0" />
                        <span class="hidden sm:inline">Tutorial &amp; FAQ</span>
                    </Link>

                    <!-- User Account Dropdown Menu -->
                    <div ref="userMenuRef" class="relative">
                        <button
                            type="button"
                            @click.stop="isUserMenuOpen = !isUserMenuOpen"
                            class="inline-flex items-center gap-2 pl-1.5 pr-2.5 py-1 rounded-xl border transition cursor-pointer"
                            :class="isUserMenuOpen || route().current('profile.*')
                                ? 'bg-indigo-50 border-indigo-300 text-indigo-900 shadow-2xs'
                                : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50 hover:border-slate-300'"
                        >
                            <img
                                v-if="$page.props.auth.user.avatar"
                                :src="$page.props.auth.user.avatar"
                                :alt="$page.props.auth.user.name"
                                referrerpolicy="no-referrer"
                                class="h-7 w-7 rounded-lg object-cover border border-slate-200 shrink-0"
                            />
                            <div
                                v-else
                                class="h-7 w-7 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-xs font-extrabold shrink-0"
                            >
                                {{ $page.props.auth.user.name.charAt(0).toUpperCase() }}
                            </div>
                            <div class="hidden md:flex flex-col items-start text-left max-w-[140px]">
                                <span class="text-xs font-bold leading-tight truncate w-full">{{ $page.props.auth.user.name }}</span>
                                <span class="text-[10px] font-medium text-slate-500 leading-tight">{{ formatGlobalRole($page.props.auth.user.global_role, $page.props.auth.is_team_finance, $page.props.auth.permissions?.role_summary) }}</span>
                            </div>
                            <ChevronDown class="w-3.5 h-3.5 text-slate-400 transition-transform" :class="{ 'rotate-180': isUserMenuOpen }" />
                        </button>

                        <Transition
                            enter-active-class="transition ease-out duration-150"
                            enter-from-class="opacity-0 scale-95 -translate-y-1"
                            enter-to-class="opacity-100 scale-100 translate-y-0"
                            leave-active-class="transition ease-in duration-100"
                            leave-from-class="opacity-100 scale-100"
                            leave-to-class="opacity-0 scale-95"
                        >
                            <div
                                v-if="isUserMenuOpen"
                                class="absolute right-0 mt-2 w-72 rounded-2xl bg-white border border-slate-200 shadow-xl ring-1 ring-slate-900/5 overflow-hidden z-50"
                            >
                                <div class="px-4 py-3.5 bg-slate-50/90 border-b border-slate-200">
                                    <div class="flex items-center gap-3">
                                        <img
                                            v-if="$page.props.auth.user.avatar"
                                            :src="$page.props.auth.user.avatar"
                                            :alt="$page.props.auth.user.name"
                                            referrerpolicy="no-referrer"
                                            class="h-10 w-10 rounded-xl object-cover border border-slate-200 shrink-0"
                                        />
                                        <div
                                            v-else
                                            class="h-10 w-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center text-sm font-black shrink-0"
                                        >
                                            {{ $page.props.auth.user.name.charAt(0).toUpperCase() }}
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="text-xs font-extrabold text-slate-900 truncate">{{ $page.props.auth.user.name }}</div>
                                            <div class="text-[11px] text-slate-500 truncate">{{ $page.props.auth.user.email }}</div>
                                            <div class="mt-1 flex flex-wrap items-center gap-1">
                                                <span class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-800 text-[10px] font-bold">
                                                    {{ formatGlobalRole($page.props.auth.user.global_role, $page.props.auth.is_team_finance, $page.props.auth.permissions?.role_summary) }}
                                                </span>
                                                <span v-if="$page.props.auth.user.google_id" class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">
                                                    Google Terhubung
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="p-1.5 space-y-0.5 text-xs">
                                    <Link
                                        :href="route('profile.edit')"
                                        @click="isUserMenuOpen = false"
                                        class="flex items-center gap-2.5 px-3 py-2 rounded-xl font-semibold text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 transition"
                                    >
                                        <UserIcon class="w-4 h-4 text-slate-400" />
                                        <span>Informasi Profil &amp; Tim</span>
                                    </Link>
                                    <Link
                                        :href="route('profile.edit') + '#keamanan'"
                                        @click="isUserMenuOpen = false"
                                        class="flex items-center gap-2.5 px-3 py-2 rounded-xl font-semibold text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 transition"
                                    >
                                        <KeyRound class="w-4 h-4 text-slate-400" />
                                        <span>Keamanan &amp; Password</span>
                                    </Link>
                                    <Link
                                        :href="route('profile.edit') + '#koneksi'"
                                        @click="isUserMenuOpen = false"
                                        class="flex items-center gap-2.5 px-3 py-2 rounded-xl font-semibold text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 transition"
                                    >
                                        <ShieldCheck class="w-4 h-4 text-slate-400" />
                                        <span>Akun Google &amp; Sesi Aktif</span>
                                    </Link>
                                </div>

                                <div class="p-1.5 border-t border-slate-100">
                                    <Link
                                        :href="route('logout')"
                                        method="post"
                                        as="button"
                                        class="w-full flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-bold text-rose-600 hover:bg-rose-50 transition cursor-pointer"
                                    >
                                        <LogOut class="w-4 h-4" />
                                        <span>Keluar Akun</span>
                                    </Link>
                                </div>
                            </div>
                        </Transition>
                    </div>
                </div>
            </header>

            <!-- Page Secondary Header Slot -->
            <div class="bg-white border-b border-slate-200/80 px-4 sm:px-6 lg:px-8 py-4" v-if="$slots.header">
                <slot name="header" />
            </div>

            <!-- Page Body -->
            <main class="relative flex-1 w-full px-4 sm:px-6 lg:px-8 py-6 max-w-full">
                <!-- Global Inertia Loading Bar & Overlay -->
                <div
                    v-if="isPageLoading"
                    class="fixed inset-x-0 top-0 z-50 h-1 bg-indigo-100 overflow-hidden pointer-events-none"
                >
                    <div class="h-full w-1/3 bg-indigo-600 animate-pulse rounded-r-full"></div>
                </div>

                <div
                    v-if="isPageLoading"
                    class="fixed inset-0 z-50 bg-slate-900/15 backdrop-blur-[1px] flex items-center justify-center p-4 pointer-events-none"
                >
                    <div class="bg-white/95 border border-indigo-200/80 shadow-xl rounded-2xl px-5 py-3.5 flex items-center gap-3">
                        <Loader2 class="w-5 h-5 text-indigo-600 animate-spin shrink-0" />
                        <div>
                            <div class="text-xs font-extrabold text-slate-900">Memuat data...</div>
                            <div class="text-[11px] text-slate-500">Sedang mengambil data terbaru dari server</div>
                        </div>
                    </div>
                </div>

                <div
                    v-if="activeFlash"
                    :role="activeFlash.tone === 'error' ? 'alert' : 'status'"
                    class="mb-4 rounded-xl border px-4 py-3 text-xs font-medium flex items-center justify-between gap-3 shadow-xs"
                    :class="{
                        'border-rose-200 bg-rose-50 text-rose-900': activeFlash.tone === 'error',
                        'border-emerald-200 bg-emerald-50 text-emerald-900': activeFlash.tone === 'success',
                        'border-indigo-200 bg-indigo-50 text-indigo-900': activeFlash.tone === 'status',
                    }"
                >
                    <div class="flex items-center gap-2.5 min-w-0">
                        <AlertCircle v-if="activeFlash.tone === 'error'" class="w-4 h-4 shrink-0 text-rose-600" aria-hidden="true" />
                        <CheckCircle2 v-else-if="activeFlash.tone === 'success'" class="w-4 h-4 shrink-0 text-emerald-600" aria-hidden="true" />
                        <Info v-else class="w-4 h-4 shrink-0 text-indigo-600" aria-hidden="true" />
                        <span class="break-words">{{ activeFlash.message }}</span>
                    </div>
                    <button
                        type="button"
                        @click="isFlashDismissed = true"
                        aria-label="Tutup notifikasi"
                        class="p-1 rounded-lg hover:bg-black/5 transition cursor-pointer shrink-0"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <div
                    v-if="$page.props.auth.permissions && !$page.props.auth.permissions.has_active_team"
                    class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 flex items-center justify-between gap-3"
                >
                    <span>
                        <strong>Akun Anda belum tergabung ke tim aktif.</strong> Silakan hubungi Owner atau Dealer untuk dimasukkan ke tim sebelum menginput order atau memantau data.
                    </span>
                </div>

                <slot />
            </main>
        </div>
    </div>
</template>
