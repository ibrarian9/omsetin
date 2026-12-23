<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import TeamSwitcher from '@/Components/TeamSwitcher.vue';
import {
    screenNotifications,
    dismissNotification,
    notifyError,
    notifySuccess,
    notifyInfo,
    toFriendlyErrorMessage,
} from '@/utils/notifications';
import {
    LayoutGrid,
    ClipboardList,
    FilePlus,
    PieChart,
    Wallet,
    Banknote,
    BarChart3,
    Users,
    Building2,
    Package,
    PackagePlus,
    PackageX,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    X,
    LogOut,
    BookOpen,
    HelpCircle,
    Loader2,
    UserCog,
    UserPlus,
    Truck,
    ShieldCheck,
    KeyRound,
    ChevronDown,
    User as UserIcon,
    History,
    MessageSquareCheck,
    QrCode,
    MapPinned,
    CheckCircle2,
    AlertCircle,
    AlertTriangle,
    Info,
} from 'lucide-vue-next';

interface FlashBag {
    success?: string | null;
    error?: string | null;
    status?: string | null;
}

const page = usePage();

watch(
    () => (page.props as { flash?: FlashBag }).flash,
    (flash) => {
        if (!flash) return;
        if (flash.error) notifyError(toFriendlyErrorMessage(flash.error, flash.error));
        else if (flash.success) notifySuccess(flash.success);
        else if (flash.status) notifyInfo(flash.status);
    },
    { deep: true, immediate: true }
);

watch(
    () => (page.props as { errors?: Record<string, string | string[]> }).errors,
    (errors) => {
        if (!errors) return;
        const firstVal = Object.values(errors).flat()[0];
        if (firstVal) {
            notifyError(toFriendlyErrorMessage(String(firstVal)), 'Periksa Input');
        }
    },
    { deep: true }
);

const isSidebarOpen = ref(true);
const isMobileMenuOpen = ref(false);
const isUserMenuOpen = ref(false);
const userMenuRef = ref<HTMLElement | null>(null);
const isPageLoading = ref(false);
const showSlowLoadingOverlay = ref(false);
let slowOverlayTimer: ReturnType<typeof setTimeout> | null = null;

function clearSlowOverlayTimer() {
    if (slowOverlayTimer) {
        clearTimeout(slowOverlayTimer);
        slowOverlayTimer = null;
    }
    showSlowLoadingOverlay.value = false;
}

let removeStartListener: (() => void) | null = null;
let removeFinishListener: (() => void) | null = null;
let removeInvalidListener: (() => void) | null = null;
let removeExceptionListener: (() => void) | null = null;

function handleDocumentClick(event: MouseEvent) {
    if (isUserMenuOpen.value && userMenuRef.value && !userMenuRef.value.contains(event.target as Node)) {
        isUserMenuOpen.value = false;
    }
}

function handleDocumentKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        isUserMenuOpen.value = false;
        isMobileMenuOpen.value = false;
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
    document.addEventListener('keydown', handleDocumentKeydown);

    removeStartListener = router.on('start', () => {
        isPageLoading.value = true;
        isUserMenuOpen.value = false;
        clearSlowOverlayTimer();
        slowOverlayTimer = setTimeout(() => {
            if (isPageLoading.value) {
                showSlowLoadingOverlay.value = true;
            }
        }, 220);
    });
    removeFinishListener = router.on('finish', () => {
        isPageLoading.value = false;
        clearSlowOverlayTimer();
    });
    removeInvalidListener = router.on('invalid', (event) => {
        isPageLoading.value = false;
        clearSlowOverlayTimer();
        const status = event?.detail?.response?.status;
        notifyError(toFriendlyErrorMessage({ status }, 'Halaman gagal dimuat. Coba ulang sebentar.'));
    });
    removeExceptionListener = router.on('exception', () => {
        isPageLoading.value = false;
        clearSlowOverlayTimer();
        notifyError('Koneksi ke server terputus. Cek internet Anda lalu coba lagi.');
    });
});

onBeforeUnmount(() => {
    clearSlowOverlayTimer();
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleDocumentKeydown);
    removeStartListener?.();
    removeFinishListener?.();
    removeInvalidListener?.();
    removeExceptionListener?.();
});

function toggleSidebar() {
    isSidebarOpen.value = !isSidebarOpen.value;
    localStorage.setItem('sidebar_expanded', String(isSidebarOpen.value));
}

function toggleMobileMenu() {
    isMobileMenuOpen.value = !isMobileMenuOpen.value;
}

interface SidebarNavItem {
    menuKey?: string;
    label: string;
    routeName: string;
    title: string;
    active: () => boolean;
    icon: any;
    badgeText?: string;
    badgeTone?: 'edit' | 'info';
}

interface SidebarNavGroup {
    label: string;
    items: SidebarNavItem[];
}

const navGroups: SidebarNavGroup[] = [
    {
        label: 'Utama & Order',
        items: [
            {
                menuKey: 'dashboard',
                label: 'Dashboard',
                routeName: 'dashboard',
                title: 'Dashboard Eksekutif',
                active: () => route().current('dashboard'),
                icon: LayoutGrid,
            },
            {
                menuKey: 'orders_list',
                label: 'Daftar Order',
                routeName: 'orders.index',
                title: 'Daftar Orderan',
                active: () => route().current('orders.index') || route().current('orders.show'),
                icon: ClipboardList,
            },
            {
                menuKey: 'orders_input',
                label: 'Input Order',
                routeName: 'orders.ai-import',
                title: 'Input Order: Paste Chat, Excel, Batch & Satuan',
                active: () =>
                    route().current('orders.ai-import*') ||
                    route().current('orders.excel-import*') ||
                    route().current('orders.batch-create') ||
                    route().current('orders.create'),
                icon: FilePlus,
            },
            {
                menuKey: 'return_tracker',
                label: 'Tracker Return',
                routeName: 'returns.index',
                title: 'Pantau posisi paket return, box, sachet, ongkir balik, dan rekap per PIC',
                active: () => route().current('returns.*'),
                icon: PackageX,
            },
            {
                menuKey: 'cs_activity',
                label: 'Report Chat CS',
                routeName: 'cs-activity.index',
                title: 'Input dan pantau report chat harian serta Closing Rate CS',
                active: () =>
                    route().current('cs-activity.index')
                    && (typeof window === 'undefined' || new URLSearchParams(window.location.search).get('tab') !== 'whatsapp'),
                icon: MessageSquareCheck,
            },
            {
                menuKey: 'cs_wa_ai',
                label: 'WA Business',
                routeName: 'cs-activity.wa.workspace',
                title: 'Koneksi QR WA Business, tarik chat, dan ekstrak ID Chat AI',
                active: () =>
                    route().current('cs-activity.wa.workspace')
                    || (route().current('cs-activity.index')
                        && typeof window !== 'undefined'
                        && new URLSearchParams(window.location.search).get('tab') === 'whatsapp'),
                icon: QrCode,
            },
        ],
    },
    {
        label: 'Iklan & Keuangan',
        items: [
            {
                menuKey: 'ads_spend',
                label: 'Spend Iklan',
                routeName: 'ads.daily-analysis',
                title: 'Spend Iklan Harian & Batch',
                active: () => route().current('ads.*'),
                icon: PieChart,
            },
            {
                menuKey: 'finance_cod',
                label: 'Rekon COD',
                routeName: 'finance.cod-reconciliation',
                title: 'Rekonsiliasi Dana COD',
                active: () => route().current('finance.cod-reconciliation') || route().current('finance.bonus-shipments'),
                icon: Wallet,
            },
            {
                menuKey: 'finance_cs_salary',
                label: 'Gaji CS',
                routeName: 'finance.cs-salary',
                title: 'Perhitungan Gaji Kotor, Komisi Box & Bonus CS',
                active: () => route().current('finance.cs-salary*'),
                icon: Banknote,
            },
        ],
    },
    {
        label: 'Performa & Master',
        items: [
            {
                menuKey: 'performance_teams',
                label: 'Komparasi Tim',
                routeName: 'performance.teams',
                title: 'Komparasi Antar Tim',
                active: () => route().current('performance.teams'),
                icon: BarChart3,
            },
            {
                menuKey: 'performance_members',
                label: 'Scorecard CS',
                routeName: 'performance.members',
                title: 'Scorecard Anggota CS & Advertiser',
                active: () => route().current('performance.members'),
                icon: Users,
            },
            {
                menuKey: 'analytics_products_regions',
                label: 'Produk & Wilayah',
                routeName: 'analytics.products-regions',
                title: 'Analisa Produk Terlaris, Repeat, Return & Persebaran Daerah',
                active: () => route().current('analytics.*'),
                icon: MapPinned,
            },
            {
                menuKey: 'teams',
                label: 'Kelola Tim',
                routeName: 'teams.index',
                title: 'Tim Operasional & Junior Dealer',
                active: () => route().current('teams.*'),
                icon: Building2,
            },
            {
                menuKey: 'products',
                label: 'Katalog Produk',
                routeName: 'products.index',
                title: 'Katalog Produk & Harga Tier',
                active: () => route().current('products.*'),
                icon: Package,
            },
            {
                menuKey: 'activity_logs',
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
                menuKey: 'guide_tutorial',
                label: 'Tutorial & FAQ',
                routeName: 'guide.tutorial',
                title: 'Panduan Pemula, Cara Input Order & FAQ',
                active: () => route().current('guide.tutorial'),
                icon: BookOpen,
            },
            {
                menuKey: 'profile',
                label: 'Profil & Keamanan',
                routeName: 'profile.edit',
                title: 'Informasi Profil, Password, Google & Sesi Login',
                active: () => route().current('profile.*'),
                icon: UserCog,
            },
        ],
    },
];

const authUser = computed(() => (page.props as any).auth?.user || {});
const authPermissions = computed(() => (page.props as any).auth?.permissions || {});
const isSuperAdmin = computed(() => String(authUser.value?.global_role || '') === 'owner');
const canAccessAllTeams = computed(() => ['owner', 'accounting'].includes(String(authUser.value?.global_role || '')));
const hasAllowedMenusProp = computed(() => Array.isArray((page.props as any).auth?.allowed_menus));
const allowedMenuSet = computed(() => new Set<string>((page.props as any).auth?.allowed_menus || []));
const authHomeRoute = computed<string>(() => String((page.props as any).auth?.home_route || 'dashboard'));

function canSeeMenu(menuKey?: string): boolean {
    if (isSuperAdmin.value || !menuKey) return true;
    if (!hasAllowedMenusProp.value) return true;
    return allowedMenuSet.value.has(menuKey);
}

const isPureCs = computed(() =>
    !canAccessAllTeams.value
    && !authPermissions.value?.is_manager
    && !authPermissions.value?.is_advertiser
    && !authPermissions.value?.is_junior_dealer
    && Boolean(authPermissions.value?.is_cs)
);

const visibleNavGroups = computed<SidebarNavGroup[]>(() => {
    if (!isPureCs.value) {
        const filtered: SidebarNavGroup[] = navGroups
            .map((group) => ({
                label: group.label,
                items: group.items.filter((item) => canSeeMenu(item.menuKey)),
            }))
            .filter((group) => group.items.length > 0);

        if (isSuperAdmin.value) {
            filtered.push({
                label: 'Super Admin',
                items: [
                    {
                        label: 'Kelola Akun',
                        routeName: 'admin.users.index',
                        title: 'Buat dan kelola akun Advertiser, CS, JD, Finance, Ketua Tim & Akuntansi',
                        active: () => route().current('admin.users.*'),
                        icon: UserPlus,
                    },
                    {
                        label: 'Master Katalog',
                        routeName: 'admin.catalog.index',
                        title: 'Tambah, ubah, dan kelola Master Katalog Produk & Paket Bundling',
                        active: () => route().current('admin.catalog.*'),
                        icon: PackagePlus,
                    },
                    {
                        label: 'Jasa Pengiriman',
                        routeName: 'admin.couriers.index',
                        title: 'Kelola daftar ekspedisi untuk dropdown pengiriman order',
                        active: () => route().current('admin.couriers.*'),
                        icon: Truck,
                    },
                    {
                        label: 'Hak Akses Menu',
                        routeName: 'admin.menu-access.index',
                        title: 'Batasi akses menu untuk User, Ketua Tim, Adv, JD, CS & Akuntansi',
                        active: () => route().current('admin.menu-access.*'),
                        icon: ShieldCheck,
                        badgeText: 'Admin',
                        badgeTone: 'edit',
                    },
                ],
            });
        }

        return filtered;
    }

    // Pure CS layout with clear Kerja vs Pantau grouping, strictly respecting Super Admin allowed_menus overrides
    const editItems: SidebarNavItem[] = [
        {
            menuKey: 'cs_wa_ai',
            label: 'WA Business',
            routeName: 'cs-activity.wa.workspace',
            title: 'Hubungkan QR WA Business dan ekstrak ID Chat AI',
            active: () =>
                route().current('cs-activity.wa.workspace')
                || (route().current('cs-activity.index')
                    && typeof window !== 'undefined'
                    && new URLSearchParams(window.location.search).get('tab') === 'whatsapp'),
            icon: QrCode,
        },
        {
            menuKey: 'cs_activity',
            label: 'Report Chat CS',
            routeName: 'cs-activity.index',
            title: 'Input dan ubah report chat harian CS',
            active: () =>
                route().current('cs-activity.index')
                && (typeof window === 'undefined' || new URLSearchParams(window.location.search).get('tab') !== 'whatsapp'),
            icon: MessageSquareCheck,
        },
        {
            menuKey: 'orders_input',
            label: 'Input Order',
            routeName: 'orders.ai-import',
            title: 'Input order closing baru milik CS Anda',
            active: () =>
                route().current('orders.ai-import*') ||
                route().current('orders.excel-import*') ||
                route().current('orders.batch-create') ||
                route().current('orders.create'),
            icon: FilePlus,
        },
        {
            menuKey: 'profile',
            label: 'Profil & Keamanan',
            routeName: 'profile.edit',
            title: 'Ubah profil, password, akun Google & sesi login Anda',
            active: () => route().current('profile.*'),
            icon: UserCog,
        },
    ].filter((item) => canSeeMenu(item.menuKey));

    const viewItems: SidebarNavItem[] = [
        {
            menuKey: 'orders_list',
            label: 'Daftar Order',
            routeName: 'orders.index',
            title: 'Lihat daftar order & status resi pengiriman (hanya lihat)',
            active: () => route().current('orders.index') || route().current('orders.show'),
            icon: ClipboardList,
        },
        {
            menuKey: 'return_tracker',
            label: 'Tracker Return',
            routeName: 'returns.index',
            title: 'Pantau posisi paket return dan rekap bulanan',
            active: () => route().current('returns.*'),
            icon: PackageX,
        },
        {
            menuKey: 'dashboard',
            label: 'Dashboard',
            routeName: 'dashboard',
            title: 'Ringkasan performa tim (hanya lihat)',
            active: () => route().current('dashboard'),
            icon: LayoutGrid,
        },
        {
            menuKey: 'guide_tutorial',
            label: 'Tutorial & FAQ',
            routeName: 'guide.tutorial',
            title: 'Panduan penggunaan aplikasi untuk CS',
            active: () => route().current('guide.tutorial'),
            icon: BookOpen,
        },
    ].filter((item) => canSeeMenu(item.menuKey));

    const baseCsKeys = new Set(['cs_wa_ai', 'cs_activity', 'orders_input', 'return_tracker', 'profile', 'orders_list', 'dashboard', 'guide_tutorial']);
    const extraGrantedItems: SidebarNavItem[] = [];
    for (const grp of navGroups) {
        for (const item of grp.items) {
            if (item.menuKey && !baseCsKeys.has(item.menuKey) && canSeeMenu(item.menuKey)) {
                extraGrantedItems.push({ ...item, badgeText: 'Khusus', badgeTone: 'info' });
            }
        }
    }

    const groups: SidebarNavGroup[] = [];
    if (editItems.length) {
        groups.push({ label: 'Akses & Edit CS', items: editItems });
    }
    if (viewItems.length) {
        groups.push({ label: 'Pantau & Panduan CS', items: viewItems });
    }
    if (extraGrantedItems.length) {
        groups.push({ label: 'Akses Tambahan Admin', items: extraGrantedItems });
    }

    return groups;
});

interface MobileBottomNavItem {
    menuKey: string;
    label: string;
    routeName: string;
    active: () => boolean;
    icon: any;
}

const mobileBottomNavCatalog: Record<string, MobileBottomNavItem> = {
    dashboard: {
        menuKey: 'dashboard',
        label: 'Dashboard',
        routeName: 'dashboard',
        active: () => route().current('dashboard'),
        icon: LayoutGrid,
    },
    orders_list: {
        menuKey: 'orders_list',
        label: 'Order',
        routeName: 'orders.index',
        active: () => route().current('orders.index') || route().current('orders.show'),
        icon: ClipboardList,
    },
    orders_input: {
        menuKey: 'orders_input',
        label: 'Input',
        routeName: 'orders.ai-import',
        active: () =>
            route().current('orders.ai-import*')
            || route().current('orders.excel-import*')
            || route().current('orders.batch-create')
            || route().current('orders.create'),
        icon: FilePlus,
    },
    cs_wa_ai: {
        menuKey: 'cs_wa_ai',
        label: 'WA',
        routeName: 'cs-activity.wa.workspace',
        active: () =>
            route().current('cs-activity.wa.workspace')
            || (route().current('cs-activity.index')
                && typeof window !== 'undefined'
                && new URLSearchParams(window.location.search).get('tab') === 'whatsapp'),
        icon: QrCode,
    },
    cs_activity: {
        menuKey: 'cs_activity',
        label: 'Chat CS',
        routeName: 'cs-activity.index',
        active: () =>
            route().current('cs-activity.index')
            && (typeof window === 'undefined' || new URLSearchParams(window.location.search).get('tab') !== 'whatsapp'),
        icon: MessageSquareCheck,
    },
    ads_spend: {
        menuKey: 'ads_spend',
        label: 'Iklan',
        routeName: 'ads.daily-analysis',
        active: () => route().current('ads.*'),
        icon: PieChart,
    },
    finance_cod: {
        menuKey: 'finance_cod',
        label: 'COD',
        routeName: 'finance.cod-reconciliation',
        active: () => route().current('finance.cod-reconciliation') || route().current('finance.bonus-shipments'),
        icon: Wallet,
    },
};

const mobileBottomNavItems = computed<MobileBottomNavItem[]>(() => {
    const priorityKeys = isPureCs.value
        ? ['cs_wa_ai', 'orders_input', 'cs_activity', 'orders_list', 'dashboard']
        : ['dashboard', 'orders_list', 'orders_input', 'cs_wa_ai', 'ads_spend', 'finance_cod'];

    return priorityKeys
        .filter((key) => canSeeMenu(key) && Boolean(mobileBottomNavCatalog[key]))
        .slice(0, 4)
        .map((key) => mobileBottomNavCatalog[key]);
});

const isMobileMenuShortcutActive = computed(() =>
    isMobileMenuOpen.value
    || !mobileBottomNavItems.value.some((item) => item.active())
);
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
                    :href="route(authHomeRoute)"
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
                    type="button"
                    @click="isMobileMenuOpen = false"
                    aria-label="Tutup menu navigasi"
                    class="md:hidden min-h-[44px] min-w-[44px] flex items-center justify-center rounded-xl text-slate-300 hover:text-white hover:bg-slate-800 cursor-pointer"
                    title="Tutup Menu"
                >
                    <X class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <!-- Navigation Links -->
            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5 scrollbar-thin scrollbar-thumb-slate-800">
                <div v-for="group in visibleNavGroups" :key="group.label" class="space-y-1">
                    <div
                        v-if="isSidebarOpen"
                        class="px-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400"
                    >
                        {{ group.label }}
                    </div>
                    <div v-else class="border-t border-slate-800/80 my-2 first:hidden"></div>

                    <Link
                        v-for="item in group.items"
                        :key="item.routeName"
                        :href="route(item.routeName)"
                        prefetch
                        cache-for="15s"
                        @click="isMobileMenuOpen = false"
                        :title="item.title"
                        :class="[
                            item.active()
                                ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/30'
                                : 'text-slate-300 hover:bg-slate-800/80 hover:text-white',
                            isSidebarOpen ? 'px-3 justify-between' : 'px-0 justify-center',
                            'flex items-center gap-2.5 py-2.5 rounded-xl text-xs font-semibold transition',
                        ]"
                    >
                        <span class="flex items-center gap-3 min-w-0">
                            <component :is="item.icon" class="h-[18px] w-[18px] shrink-0" />
                            <span v-if="isSidebarOpen" class="truncate">{{ item.label }}</span>
                        </span>
                        <span
                            v-if="isSidebarOpen && item.badgeText"
                            class="shrink-0 px-1.5 py-0.5 rounded text-[9px] font-bold tracking-wide uppercase"
                            :class="item.active()
                                ? 'bg-white/20 text-white'
                                : item.badgeTone === 'edit'
                                    ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30'
                                    : 'bg-slate-800 text-slate-400 border border-slate-700'"
                        >
                            {{ item.badgeText }}
                        </span>
                    </Link>
                </div>
            </nav>

            <!-- Sidebar Footer: Public Legal Links & User Profile -->
            <div class="p-3 border-t border-slate-800 bg-slate-950/60">
                <nav
                    v-if="isSidebarOpen"
                    aria-label="Dokumen legal publik"
                    class="mb-2.5 pb-2 border-b border-slate-800/80 flex items-center justify-center gap-2.5 text-[11px] font-semibold text-slate-300"
                >
                    <a
                        href="/privacy-policy"
                        @click="isMobileMenuOpen = false"
                        class="min-h-[44px] md:min-h-[24px] inline-flex items-center hover:text-white transition"
                    >
                        Privacy Policy
                    </a>
                    <span class="text-slate-600" aria-hidden="true">&middot;</span>
                    <a
                        href="/terms-of-service"
                        @click="isMobileMenuOpen = false"
                        class="min-h-[44px] md:min-h-[24px] inline-flex items-center hover:text-white transition"
                    >
                        Terms of Service
                    </a>
                </nav>
                <div class="flex items-center gap-2.5 overflow-hidden" :class="{ 'flex-col justify-center gap-2': !isSidebarOpen }">
                    <component
                        :is="canSeeMenu('profile') ? Link : 'div'"
                        v-bind="canSeeMenu('profile') ? { href: route('profile.edit'), title: 'Buka Profil & Keamanan' } : {}"
                        @click="canSeeMenu('profile') && (isMobileMenuOpen = false)"
                        class="flex items-center gap-3 min-w-0 flex-1 rounded-xl p-1 -m-1 transition"
                        :class="[
                            canSeeMenu('profile') ? 'hover:bg-slate-800/70' : 'cursor-default',
                            !isSidebarOpen ? 'justify-center flex-none' : '',
                        ]"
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
                    </component>
                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        aria-label="Keluar Akun"
                        class="min-h-[44px] min-w-[44px] md:min-h-[36px] md:min-w-[36px] flex items-center justify-center text-slate-300 hover:text-rose-400 hover:bg-slate-800 rounded-lg transition cursor-pointer shrink-0"
                        title="Keluar Akun"
                    >
                        <LogOut class="h-4 w-4" aria-hidden="true" />
                    </Link>
                </div>
            </div>
        </aside>

        <!-- Main Content Area -->
        <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
            <!-- Top Navbar Bar (Header) -->
            <header class="h-16 bg-white border-b border-slate-200 sticky top-0 z-30 shadow-xs flex items-center justify-between px-3 sm:px-6 lg:px-8 gap-2">
                <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                    <!-- Mobile Hamburger -->
                    <button
                        type="button"
                        @click="toggleMobileMenu"
                        aria-label="Buka menu navigasi"
                        class="min-h-[44px] min-w-[44px] flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 md:hidden focus:outline-none shrink-0 cursor-pointer"
                        title="Buka Menu"
                    >
                        <Menu class="h-5 w-5" />
                    </button>

                    <!-- Desktop Collapse Button -->
                    <button
                        type="button"
                        @click="toggleSidebar"
                        class="hidden md:flex p-2 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 transition focus:outline-none cursor-pointer"
                        :title="isSidebarOpen ? 'Kecilkan Sidebar' : 'Lebarkan Sidebar'"
                    >
                        <PanelLeftClose v-if="isSidebarOpen" class="h-5 w-5" />
                        <PanelLeftOpen v-else class="h-5 w-5" />
                    </button>

                    <!-- Team Switcher Selector -->
                    <div class="pl-2 border-l border-slate-200 min-w-0">
                        <TeamSwitcher />
                    </div>
                </div>

                <!-- Top Navbar Right: Help Shortcut & User Account Menu -->
                <div class="flex items-center gap-1.5 sm:gap-2.5 shrink-0">
                    <Link
                        v-if="canSeeMenu('guide_tutorial')"
                        :href="route('guide.tutorial')"
                        class="min-h-[40px] sm:min-h-0 inline-flex items-center justify-center gap-1.5 px-2.5 sm:px-3 py-1.5 text-xs font-semibold rounded-xl border transition"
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

                                <div v-if="canSeeMenu('profile')" class="p-1.5 space-y-0.5 text-xs">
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
            <main class="relative flex-1 w-full px-3 sm:px-6 lg:px-8 pt-4 sm:pt-5 pb-[calc(5.5rem+env(safe-area-inset-bottom))] md:py-6 max-w-full">
                <!-- Global Floating Screen Notifications (selalu terlihat di layar tanpa perlu scroll) -->
                <div
                    aria-live="polite"
                    class="fixed top-20 right-4 z-[60] w-[calc(100vw-2rem)] max-w-sm space-y-2 pointer-events-none"
                >
                    <TransitionGroup
                        enter-active-class="transition duration-200 ease-out"
                        enter-from-class="opacity-0 translate-y-2 scale-95"
                        enter-to-class="opacity-100 translate-y-0 scale-100"
                        leave-active-class="transition duration-150 ease-in"
                        leave-from-class="opacity-100 translate-y-0 scale-100"
                        leave-to-class="opacity-0 translate-y-1 scale-95"
                    >
                        <div
                            v-for="item in screenNotifications"
                            :key="item.id"
                            :role="item.tone === 'error' || item.tone === 'warning' ? 'alert' : 'status'"
                            class="pointer-events-auto rounded-2xl border px-4 py-3 shadow-lg backdrop-blur-sm flex items-start justify-between gap-3"
                            :class="{
                                'border-rose-300 bg-rose-50/95 text-rose-950': item.tone === 'error',
                                'border-amber-300 bg-amber-50/95 text-amber-950': item.tone === 'warning',
                                'border-emerald-300 bg-emerald-50/95 text-emerald-950': item.tone === 'success',
                                'border-sky-300 bg-sky-50/95 text-sky-950': item.tone === 'info',
                            }"
                        >
                            <div class="flex items-start gap-2.5 min-w-0">
                                <AlertCircle v-if="item.tone === 'error'" class="w-4 h-4 shrink-0 text-rose-600 mt-0.5" aria-hidden="true" />
                                <AlertTriangle v-else-if="item.tone === 'warning'" class="w-4 h-4 shrink-0 text-amber-600 mt-0.5" aria-hidden="true" />
                                <CheckCircle2 v-else-if="item.tone === 'success'" class="w-4 h-4 shrink-0 text-emerald-600 mt-0.5" aria-hidden="true" />
                                <Info v-else class="w-4 h-4 shrink-0 text-sky-600 mt-0.5" aria-hidden="true" />
                                <div class="min-w-0">
                                    <div class="text-xs font-extrabold leading-tight">{{ item.title }}</div>
                                    <div class="text-xs font-medium leading-snug mt-0.5 break-words opacity-95">{{ item.message }}</div>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="dismissNotification(item.id)"
                                aria-label="Tutup notifikasi"
                                class="p-1 rounded-lg hover:bg-black/5 transition cursor-pointer shrink-0 -mr-1 -mt-0.5"
                            >
                                <X class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    </TransitionGroup>
                </div>

                <!-- Global Inertia Loading Bar & Overlay -->
                <div
                    v-if="isPageLoading"
                    class="fixed inset-x-0 top-0 z-50 h-1 bg-indigo-100 overflow-hidden pointer-events-none"
                >
                    <div class="h-full w-1/3 bg-indigo-600 animate-pulse rounded-r-full"></div>
                </div>

                <div
                    v-if="showSlowLoadingOverlay"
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

        <!-- Mobile Bottom Navigation Bar (respects allowed_menus per role) -->
        <nav
            aria-label="Navigasi utama mobile"
            class="fixed inset-x-0 bottom-0 z-30 md:hidden bg-white/95 backdrop-blur-md border-t border-slate-200/90 shadow-[0_-4px_16px_rgba(15,23,42,0.06)] pb-[env(safe-area-inset-bottom)]"
        >
            <div class="flex items-stretch justify-around px-1">
                <Link
                    v-for="item in mobileBottomNavItems"
                    :key="item.menuKey"
                    :href="route(item.routeName)"
                    prefetch
                    cache-for="15s"
                    @click="isMobileMenuOpen = false"
                    class="relative flex-1 min-h-[56px] flex flex-col items-center justify-center gap-0.5 px-1 py-1.5 text-[11px] font-semibold transition"
                    :class="item.active()
                        ? 'text-indigo-600'
                        : 'text-slate-500 hover:text-slate-900'"
                >
                    <span
                        v-if="item.active()"
                        class="absolute top-0 inset-x-4 h-0.5 rounded-full bg-indigo-600"
                    ></span>
                    <component :is="item.icon" class="w-5 h-5 shrink-0" />
                    <span class="truncate max-w-full leading-tight">{{ item.label }}</span>
                </Link>

                <button
                    type="button"
                    @click="toggleMobileMenu"
                    aria-label="Buka semua menu navigasi"
                    class="relative flex-1 min-h-[56px] flex flex-col items-center justify-center gap-0.5 px-1 py-1.5 text-[11px] font-semibold transition cursor-pointer"
                    :class="isMobileMenuShortcutActive
                        ? 'text-indigo-600'
                        : 'text-slate-500 hover:text-slate-900'"
                >
                    <span
                        v-if="isMobileMenuShortcutActive"
                        class="absolute top-0 inset-x-4 h-0.5 rounded-full bg-indigo-600"
                    ></span>
                    <Menu class="w-5 h-5 shrink-0" />
                    <span class="truncate max-w-full leading-tight">Menu</span>
                </button>
            </div>
        </nav>
    </div>
</template>
