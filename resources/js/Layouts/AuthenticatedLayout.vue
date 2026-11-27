<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { Link } from '@inertiajs/vue3';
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
} from 'lucide-vue-next';

const isSidebarOpen = ref(true);
const isMobileMenuOpen = ref(false);

onMounted(() => {
    const savedState = localStorage.getItem('sidebar_expanded');
    if (savedState !== null) {
        isSidebarOpen.value = savedState === 'true';
    }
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
                title: 'Input Order (AI, Batch Tabel, Satuan)',
                active: () =>
                    route().current('orders.ai-import*') ||
                    route().current('orders.batch-create') ||
                    route().current('orders.create'),
                icon: FilePlus,
            },
        ],
    },
    {
        label: 'Iklan & Keuangan',
        items: [
            {
                label: 'Budget Iklan',
                routeName: 'ads.daily-analysis',
                title: 'Budget Iklan Harian & Batch',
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
        ],
    },
    {
        label: 'Bantuan',
        items: [
            {
                label: 'Tutorial & FAQ',
                routeName: 'guide.tutorial',
                title: 'Panduan Pemula, Cara Input Order & Tanya Jawab (FAQ)',
                active: () => route().current('guide.tutorial'),
                icon: BookOpen,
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
                    <div class="h-9 w-9 shrink-0 rounded-xl bg-gradient-to-tr from-indigo-500 to-violet-600 flex items-center justify-center text-white font-black text-lg shadow-md shadow-indigo-500/20">
                        O
                    </div>
                    <div v-if="isSidebarOpen" class="flex flex-col overflow-hidden">
                        <span class="font-extrabold text-sm text-white tracking-tight leading-tight truncate">Omsetin</span>
                        <span class="text-[10px] text-slate-400 font-medium tracking-wide">omsetin.my.id</span>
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

            <!-- Sidebar Footer: User Profile -->
            <div class="p-3 border-t border-slate-800 bg-slate-950/60">
                <div class="flex items-center gap-3 overflow-hidden" :class="{ 'justify-center': !isSidebarOpen }">
                    <img
                        v-if="$page.props.auth.user.avatar"
                        :src="$page.props.auth.user.avatar"
                        :alt="$page.props.auth.user.name"
                        referrerpolicy="no-referrer"
                        class="h-9 w-9 shrink-0 rounded-full object-cover border border-slate-700"
                    />
                    <div
                        v-else
                        class="h-9 w-9 shrink-0 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-xs text-white"
                    >
                        {{ $page.props.auth.user.name.charAt(0) }}
                    </div>
                    <div v-if="isSidebarOpen" class="flex-1 min-w-0">
                        <div class="text-xs font-bold text-white truncate">{{ $page.props.auth.user.name }}</div>
                        <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold tracking-wider uppercase bg-slate-800 text-indigo-300 ring-1 ring-inset ring-indigo-500/30 mt-0.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                            <span>{{ $page.props.auth.user.global_role }}</span>
                        </div>
                    </div>
                    <Link
                        v-if="isSidebarOpen"
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="p-1.5 text-slate-400 hover:text-rose-400 hover:bg-slate-800 rounded-lg transition cursor-pointer"
                        title="Keluar"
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

                <!-- Subtle Help Shortcut (mencegah tombol Input Order dobel di header) -->
                <div class="flex items-center">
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
                </div>
            </header>

            <!-- Page Secondary Header Slot -->
            <div class="bg-white border-b border-slate-200/80 px-4 sm:px-6 lg:px-8 py-4" v-if="$slots.header">
                <slot name="header" />
            </div>

            <!-- Page Body -->
            <main class="flex-1 w-full px-4 sm:px-6 lg:px-8 py-6 max-w-full">
                <slot />
            </main>
        </div>
    </div>
</template>
