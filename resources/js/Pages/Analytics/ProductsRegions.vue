<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ViewModeToggle from '@/Components/ViewModeToggle.vue';
import ChartModeToggle from '@/Components/ChartModeToggle.vue';
import AsyncInteractiveChart from '@/Components/AsyncInteractiveChart.vue';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';
import BoxStatusPills from '@/Components/BoxStatusPills.vue';
import { primaryProductBrand } from '@/utils/badges';
import { Deferred, Head, Link, router } from '@inertiajs/vue3';
import { useClientPagination } from '@/composables/useClientPagination';
import { formatBox, formatPv } from '@/utils/number';
import {
    formatFullCurrency,
    chartLegendOptions,
    chartTooltipOptions,
    countYAxisOptions,
    categoryXAxisOptions,
    baseChartLayoutPadding,
} from '@/utils/chart';
import {
    Package,
    Repeat,
    MapPin,
    AlertTriangle,
    Search,
    Award,
    RotateCcw,
} from 'lucide-vue-next';

const props = defineProps<{
    summary: {
        total_orders: number;
        total_box: number;
        delivered_box?: number;
        in_process_box?: number;
        return_box?: number;
        total_pv?: number;
        delivered_pv?: number;
        in_process_pv?: number;
        return_pv?: number;
        gross_revenue: number;
        gross_profit: number;
        new_orders: number;
        followup_orders: number;
        repeat_orders: number;
        repeat_rate: number;
        return_orders: number;
        return_rate: number;
        unique_products_count: number;
        unique_provinces_count: number;
        province_coverage_rate: number;
        top_product_name: string;
        top_product_orders: number;
        top_repeat_product_name: string;
        top_repeat_product_count: number;
        top_return_product_name: string;
        top_return_product_count: number;
        top_province_name: string;
        top_province_orders: number;
    };
    products: any[];
    regions: {
        province: any[];
        city: any[];
        subdistrict: any[];
    };
    charts?: {
        productLabels: string[];
        productNewAndFu: number[];
        productRepeat: number[];
        productReturn: number[];
        provinceLabels: string[];
        provinceOrders: number[];
        provinceRepeat: number[];
        provinceReturn: number[];
    };
    teams: any[];
    advertisers: any[];
    csList: any[];
    filters: {
        team_id: string;
        start_date: string;
        end_date: string;
        advertiser_id: string;
        cs_id: string;
        closing_type: string;
    };
}>();

const startDate = ref(props.filters.start_date);
const endDate = ref(props.filters.end_date);
const teamId = ref(props.filters.team_id || 'all');
const advertiserId = ref(props.filters.advertiser_id || '');
const csId = ref(props.filters.cs_id || '');
const closingType = ref(props.filters.closing_type || '');

watch(
    () => props.filters,
    (f) => {
        startDate.value = f.start_date;
        endDate.value = f.end_date;
        teamId.value = f.team_id || 'all';
        advertiserId.value = f.advertiser_id || '';
        csId.value = f.cs_id || '';
        closingType.value = f.closing_type || '';
    },
    { deep: true }
);

function applyFilter() {
    const teamChanged = String(teamId.value || 'all') !== String(props.filters?.team_id || 'all');
    router.get(
        route('analytics.products-regions'),
        {
            team_id: teamId.value || undefined,
            start_date: startDate.value,
            end_date: endDate.value,
            advertiser_id: advertiserId.value || undefined,
            cs_id: csId.value || undefined,
            closing_type: closingType.value || undefined,
        },
        {
            only: teamChanged
                ? ['summary', 'products', 'regions', 'charts', 'advertisers', 'csList', 'filters']
                : ['summary', 'products', 'regions', 'charts', 'filters'],
            preserveState: true,
            preserveScroll: true,
        }
    );
}

// Product Search, Sort, View & Pagination
const productViewMode = ref<'table' | 'card'>('table');
const productSearch = ref('');
const productSort = ref<'orders_count' | 'total_pv' | 'gross_revenue' | 'closing_R' | 'return_orders' | 'gross_profit'>('orders_count');

const filteredProducts = computed(() => {
    const q = productSearch.value.trim().toLowerCase();
    const list = (props.products || []).filter((p: any) =>
        !q || String(p.label || '').toLowerCase().includes(q)
    );
    return [...list].sort((a: any, b: any) => Number(b[productSort.value] || 0) - Number(a[productSort.value] || 0));
});

const {
    pageSize: productPerPage,
    currentPage: productPage,
    totalPages: productTotalPages,
    paginatedItems: paginatedProducts,
    from: productFrom,
    to: productTo,
} = useClientPagination(() => filteredProducts.value, 20);

// Region Level, Search, Sort, View & Pagination
const regionLevel = ref<'province' | 'city' | 'subdistrict'>('province');
const regionViewMode = ref<'table' | 'card'>('table');
const regionSearch = ref('');
const regionSort = ref<'orders_count' | 'closing_R' | 'return_orders' | 'gross_revenue'>('orders_count');

const filteredRegions = computed(() => {
    const rawList = props.regions?.[regionLevel.value] || [];
    const q = regionSearch.value.trim().toLowerCase();
    const list = rawList.filter((r: any) =>
        !q
        || String(r.region_name || '').toLowerCase().includes(q)
        || String(r.parent_region || '').toLowerCase().includes(q)
        || String(r.top_product || '').toLowerCase().includes(q)
    );

    return [...list].sort((a: any, b: any) => {
        if (a.is_missing !== b.is_missing) return a.is_missing ? 1 : -1;
        return Number(b[regionSort.value] || 0) - Number(a[regionSort.value] || 0);
    });
});

const {
    pageSize: regionPerPage,
    currentPage: regionPage,
    totalPages: regionTotalPages,
    paginatedItems: paginatedRegions,
    from: regionFrom,
    to: regionTo,
} = useClientPagination(() => filteredRegions.value, 20);

const regionLevelLabel = computed(() => {
    if (regionLevel.value === 'city') return 'Kota / Kabupaten';
    if (regionLevel.value === 'subdistrict') return 'Kecamatan';
    return 'Provinsi';
});

const productChartConfig = computed(() => ({
    data: {
        labels: props.charts?.productLabels || [],
        datasets: [
            {
                label: 'Baru + FU (O/F)',
                data: props.charts?.productNewAndFu || [],
                backgroundColor: '#6366f1',
                borderRadius: 4,
                maxBarThickness: 26,
            },
            {
                label: 'Repeat (R/R-DB)',
                data: props.charts?.productRepeat || [],
                backgroundColor: '#10b981',
                borderRadius: 4,
                maxBarThickness: 26,
            },
            {
                label: 'Return',
                data: props.charts?.productReturn || [],
                backgroundColor: '#f43f5e',
                borderRadius: 4,
                maxBarThickness: 26,
            },
        ],
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        layout: baseChartLayoutPadding(),
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: chartLegendOptions('top'),
            tooltip: chartTooltipOptions((ctx) => ` ${ctx.dataset.label}: ${ctx.raw} order`),
        },
        scales: {
            x: categoryXAxisOptions(),
            y: countYAxisOptions('left', ' ord'),
        },
    },
}));

const provinceChartConfig = computed(() => ({
    data: {
        labels: props.charts?.provinceLabels || [],
        datasets: [
            {
                label: 'Total Order',
                data: props.charts?.provinceOrders || [],
                backgroundColor: '#0ea5e9',
                borderRadius: 4,
                maxBarThickness: 26,
            },
            {
                label: 'Repeat (R)',
                data: props.charts?.provinceRepeat || [],
                backgroundColor: '#10b981',
                borderRadius: 4,
                maxBarThickness: 26,
            },
            {
                label: 'Return',
                data: props.charts?.provinceReturn || [],
                backgroundColor: '#f43f5e',
                borderRadius: 4,
                maxBarThickness: 26,
            },
        ],
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        layout: baseChartLayoutPadding(),
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: chartLegendOptions('top'),
            tooltip: chartTooltipOptions((ctx) => ` ${ctx.dataset.label}: ${ctx.raw} order`),
        },
        scales: {
            x: categoryXAxisOptions(),
            y: countYAxisOptions('left', ' ord'),
        },
    },
}));
</script>

<template>
    <Head title="Analisa Produk & Wilayah Order" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Analisa Produk &amp; Persebaran Wilayah
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Produk/paket paling laris, repeat order tertinggi, produk retur, dan daerah order terbanyak (Provinsi, Kota &amp; Kecamatan)
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <MetaDateRangePicker
                        v-model:start-date="startDate"
                        v-model:end-date="endDate"
                        @apply="applyFilter"
                    />

                    <select v-if="teams.length > 1" v-model="teamId" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-semibold">
                        <option value="all">Semua Tim</option>
                        <option v-for="t in teams" :key="t.id" :value="String(t.id)">{{ t.name }}</option>
                    </select>

                    <select v-model="advertiserId" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-semibold">
                        <option value="">Semua Advertiser</option>
                        <option v-for="adv in advertisers" :key="adv.id" :value="String(adv.id)">{{ adv.name }}</option>
                    </select>

                    <select v-model="csId" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-semibold">
                        <option value="">Semua CS</option>
                        <option v-for="cs in csList" :key="cs.id" :value="String(cs.id)">{{ cs.name }}</option>
                    </select>

                    <select v-model="closingType" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-semibold">
                        <option value="">Semua Tipe Closing</option>
                        <option value="O">O — Order Baru</option>
                        <option value="F">F — Follow Up</option>
                        <option value="R">R — Repeat</option>
                        <option value="F_DB">F-DB — FU Database</option>
                        <option value="R_DB">R-DB — Repeat DB</option>
                    </select>
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <!-- Summary KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="om-kpi-card border-t-indigo-600 flex items-center justify-between">
                    <div class="min-w-0 pr-2">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Produk Terlaris</div>
                        <div class="mt-1.5">
                            <ProductBrandBadges v-if="summary.top_product_name && summary.top_product_name !== '-'" :label="summary.top_product_name" display="full" size="sm" />
                            <span v-else class="text-base font-black text-slate-900">-</span>
                        </div>
                        <div class="text-xs text-indigo-700 font-bold mt-1.5">
                            {{ summary.top_product_orders }} order • {{ summary.unique_products_count }} varian • <span class="text-violet-700 font-mono">{{ formatPv(summary.total_pv || 0) }} PV</span>
                        </div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-indigo-50 text-indigo-600 shrink-0">
                        <Award class="w-5 h-5" />
                    </div>
                </div>

                <div class="om-kpi-card border-t-emerald-500 flex items-center justify-between">
                    <div class="min-w-0 pr-2">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Juara Repeat Order</div>
                        <div class="mt-1.5">
                            <ProductBrandBadges v-if="summary.top_repeat_product_name && summary.top_repeat_product_name !== '-'" :label="summary.top_repeat_product_name" display="full" size="sm" />
                            <span v-else class="text-base font-black text-emerald-700">-</span>
                        </div>
                        <div class="text-xs text-slate-600 mt-1.5">
                            <strong class="text-emerald-700">{{ summary.repeat_orders }} repeat</strong> ({{ summary.repeat_rate }}% total order)
                        </div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-emerald-50 text-emerald-600 shrink-0">
                        <Repeat class="w-5 h-5" />
                    </div>
                </div>

                <div class="om-kpi-card border-t-sky-500 flex items-center justify-between">
                    <div class="min-w-0 pr-2">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Daerah Order Terbanyak</div>
                        <div class="text-base font-black text-sky-700 mt-1 truncate">
                            {{ summary.top_province_name }}
                        </div>
                        <div class="text-xs text-slate-600 mt-1">
                            <strong class="text-sky-700">{{ summary.top_province_orders }} order</strong> • {{ summary.unique_provinces_count }} provinsi ({{ summary.province_coverage_rate }}% terisi)
                        </div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-sky-50 text-sky-600 shrink-0">
                        <MapPin class="w-5 h-5" />
                    </div>
                </div>

                <div class="om-kpi-card border-t-rose-500 flex items-center justify-between">
                    <div class="min-w-0 pr-2">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Retur &amp; Omset Produk</div>
                        <div class="text-base font-black font-mono text-slate-900 mt-1">
                            {{ formatFullCurrency(summary.gross_revenue) }}
                        </div>
                        <div class="text-xs mt-1" :class="summary.return_rate > 5 ? 'text-rose-600 font-bold' : 'text-slate-600'">
                            Retur: {{ summary.return_orders }} paket ({{ summary.return_rate }}%)
                            <span v-if="summary.top_return_product_count > 0"> • Terbanyak: {{ summary.top_return_product_name }}</span>
                        </div>
                        <BoxStatusPills
                            :delivered="summary.delivered_box"
                            :in-process="summary.in_process_box"
                            :returned="summary.return_box"
                            compact
                            class="mt-2"
                        />
                    </div>
                    <div class="p-2.5 rounded-xl bg-rose-50 text-rose-600 shrink-0">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Charts Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-indigo-600">
                        <div>
                            <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wide">
                                Top 10 Paket/Produk (Baru vs Repeat vs Return)
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">Perbandingan order baru/FU, repeat order, dan paket retur per SKU/paket</p>
                        </div>
                        <ChartModeToggle />
                    </div>
                    <div class="p-4 h-72">
                        <Deferred data="charts">
                            <template #fallback>
                                <div class="h-full w-full rounded-xl bg-slate-100/80 animate-pulse flex flex-col items-center justify-center gap-2 text-xs text-slate-400">
                                    <div class="w-7 h-7 rounded-full border-2 border-indigo-200 border-t-indigo-600 animate-spin" />
                                    <span>Memuat grafik top produk...</span>
                                </div>
                            </template>
                            <AsyncInteractiveChart
                                v-if="charts?.productLabels?.length"
                                type="bar"
                                :data="productChartConfig.data"
                                :options="productChartConfig.options"
                            />
                            <div v-else class="h-full flex items-center justify-center text-xs text-slate-400">
                                Belum ada transaksi produk pada filter ini.
                            </div>
                        </Deferred>
                    </div>
                </div>

                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-sky-500">
                        <div>
                            <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wide">
                                Top 10 Provinsi Order Terbanyak
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">Jumlah order, repeat customer, serta angka retur per provinsi tujuan</p>
                        </div>
                        <ChartModeToggle />
                    </div>
                    <div class="p-4 h-72">
                        <Deferred data="charts">
                            <template #fallback>
                                <div class="h-full w-full rounded-xl bg-slate-100/80 animate-pulse flex flex-col items-center justify-center gap-2 text-xs text-slate-400">
                                    <div class="w-7 h-7 rounded-full border-2 border-sky-200 border-t-sky-600 animate-spin" />
                                    <span>Memuat grafik provinsi...</span>
                                </div>
                            </template>
                            <AsyncInteractiveChart
                                v-if="charts?.provinceLabels?.length"
                                type="bar"
                                :data="provinceChartConfig.data"
                                :options="provinceChartConfig.options"
                            />
                            <div v-else class="h-full flex items-center justify-center text-xs text-slate-400">
                                Belum ada data provinsi customer pada filter ini.
                            </div>
                        </Deferred>
                    </div>
                </div>
            </div>

            <!-- PANEL 1: ANALISA PRODUK -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600 flex-wrap gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-indigo-100 text-indigo-700">
                            <Package class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Ranking Penjualan, Repeat &amp; Return per Paket Produk ({{ filteredProducts.length }})
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Lihat mana produk paling laris, tinggi repeat, dan mana yang rawan return
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative">
                            <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                v-model="productSearch"
                                type="text"
                                placeholder="Cari produk / paket..."
                                class="pl-8 pr-3 py-1.5 text-xs rounded-xl border-slate-300 w-44"
                            />
                        </div>
                        <select v-model="productSort" class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold">
                            <option value="orders_count">Urut: Terlaris (Order)</option>
                            <option value="total_pv">Urut: Total PV Tertinggi</option>
                            <option value="gross_revenue">Urut: Omset Tertinggi</option>
                            <option value="closing_R">Urut: Repeat Terbanyak</option>
                            <option value="return_orders">Urut: Return Terbanyak</option>
                            <option value="gross_profit">Urut: Gross Profit Tertinggi</option>
                        </select>
                        <ViewModeToggle v-model="productViewMode" />
                    </div>
                </div>

                <div v-if="productViewMode === 'card'" class="p-5 bg-slate-200/45 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    <div v-for="(p, idx) in paginatedProducts" :key="p.label" class="om-card border-l-4" :class="primaryProductBrand(p.label).rowBorderClass">
                        <div class="om-card-header">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="h-7 w-7 rounded-lg bg-indigo-100 text-indigo-700 font-black text-xs flex items-center justify-center shrink-0">
                                    #{{ (productPage - 1) * productPerPage + idx + 1 }}
                                </span>
                                <ProductBrandBadges :label="p.label" display="full" size="sm" />
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 font-mono">
                                {{ p.order_share }}%
                            </span>
                        </div>
                        <div class="om-card-body">
                            <div class="grid grid-cols-3 gap-2">
                                <div class="om-card-tile">
                                    <div class="text-[10px] font-bold uppercase text-slate-500">Order &amp; Box</div>
                                    <div class="text-xs font-extrabold text-slate-900 mt-1">{{ p.orders_count }} Ord</div>
                                    <div class="text-[11px] font-bold text-indigo-600">{{ formatBox(p.box_qty) }} Box</div>
                                    <div class="text-[11px] font-bold font-mono text-violet-700">{{ formatPv(p.total_pv || 0) }} PV</div>
                                </div>
                                <div class="om-card-tile">
                                    <div class="text-[10px] font-bold uppercase text-slate-500">Repeat Rate</div>
                                    <div class="text-xs font-extrabold text-emerald-700 mt-1">{{ p.closing_R }} Ord</div>
                                    <div class="text-[11px] font-bold text-emerald-600">{{ p.repeat_rate }}%</div>
                                </div>
                                <div class="om-card-tile">
                                    <div class="text-[10px] font-bold uppercase text-slate-500">Return</div>
                                    <div class="text-xs font-extrabold mt-1" :class="p.return_orders > 0 ? 'text-rose-600' : 'text-slate-700'">{{ p.return_orders }} Ord</div>
                                    <div class="text-[11px] font-bold text-slate-500">{{ p.return_rate }}%</div>
                                </div>
                            </div>
                            <BoxStatusPills
                                :delivered="p.delivered_box"
                                :in-process="p.in_process_box"
                                :returned="p.return_box"
                                compact
                            />
                            <div class="flex items-center justify-between text-xs pt-1">
                                <span class="text-slate-500">Omset: <strong class="font-mono text-slate-900">{{ formatFullCurrency(p.gross_revenue) }}</strong></span>
                                <span class="font-mono font-bold text-emerald-700">GP: {{ formatFullCurrency(p.gross_profit) }} ({{ p.margin_percent }}%)</span>
                            </div>
                        </div>
                    </div>
                    <div v-if="paginatedProducts.length === 0" class="md:col-span-2 xl:col-span-3 text-center py-10 text-xs text-slate-400 bg-white rounded-xl border border-slate-200">
                        Belum ada data penjualan produk pada filter ini.
                    </div>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5 text-center w-12">#</th>
                                <th class="px-4 py-3.5">Nama Produk / Paket</th>
                                <th class="px-4 py-3.5 text-center">Terjual &amp; PV</th>
                                <th class="px-4 py-3.5 text-center">Baru (O) / FU (F) / Repeat (R)</th>
                                <th class="px-4 py-3.5 text-center">Repeat Rate</th>
                                <th class="px-4 py-3.5 text-center">Terkirim / Return</th>
                                <th class="px-4 py-3.5 text-right">Omset &amp; HPP</th>
                                <th class="px-4 py-3.5 text-right">Gross Profit &amp; Margin</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(p, idx) in paginatedProducts"
                                :key="p.label"
                                class="border-l-4"
                                :class="primaryProductBrand(p.label).rowBorderClass"
                            >
                                <td class="px-4 py-3.5 text-center font-mono font-bold text-slate-400">
                                    {{ (productPage - 1) * productPerPage + idx + 1 }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <ProductBrandBadges :label="p.label" display="full" size="xs" />
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ p.orders_count }} Order <span class="text-xs font-normal text-slate-500">({{ p.order_share }}%)</span></div>
                                    <div class="text-xs font-bold text-indigo-600">
                                        {{ formatBox(p.box_qty) }} Box &bull; <span class="text-violet-700 font-mono">{{ formatPv(p.total_pv || 0) }} PV</span>
                                    </div>
                                    <div v-if="p.unit_pv" class="text-[11px] text-slate-500 font-mono">{{ formatPv(p.unit_pv) }} PV per paket</div>
                                    <BoxStatusPills
                                        :delivered="p.delivered_box"
                                        :in-process="p.in_process_box"
                                        :returned="p.return_box"
                                        compact
                                        align="center"
                                        class="mt-1"
                                    />
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1 text-[11px] font-mono">
                                        <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-bold">O:{{ p.closing_O }}</span>
                                        <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-bold">F:{{ p.closing_F }}</span>
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold">R:{{ p.closing_R }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-black font-mono"
                                        :class="p.repeat_rate >= 30 ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-slate-100 text-slate-700'"
                                    >
                                        {{ p.repeat_rate }}%
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="text-xs font-semibold text-emerald-700">{{ p.delivered_orders }} Terkirim</div>
                                    <div
                                        class="text-xs font-bold mt-0.5"
                                        :class="p.return_orders > 0 ? 'text-rose-600' : 'text-slate-400'"
                                    >
                                        Return: {{ p.return_orders }} ({{ p.return_rate }}%)
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatFullCurrency(p.gross_revenue) }}</div>
                                    <div class="text-[11px] text-slate-500">HPP: {{ formatFullCurrency(p.cogs_total) }}</div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-extrabold" :class="p.gross_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                        {{ formatFullCurrency(p.gross_profit) }}
                                    </div>
                                    <div class="text-[11px] text-slate-500 font-bold">Margin {{ p.margin_percent }}%</div>
                                </td>
                            </tr>
                            <tr v-if="paginatedProducts.length === 0">
                                <td colspan="8" class="text-center py-12 text-slate-400">
                                    Belum ada data produk pada filter ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="client"
                    :from="productFrom"
                    :to="productTo"
                    :total="filteredProducts.length"
                    :per-page="productPerPage"
                    :current-page="productPage"
                    :total-pages="productTotalPages"
                    item-label="produk"
                    @update:current-page="productPage = $event"
                    @update:per-page="productPerPage = $event"
                />
            </div>

            <!-- PANEL 2: ANALISA WILAYAH / DAERAH -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-sky-500 flex-wrap gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-sky-100 text-sky-700">
                            <MapPin class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Ranking Daerah Order ({{ regionLevelLabel }} • {{ filteredRegions.length }} Wilayah)
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Sebaran geografis pembeli, produk terlaris di tiap daerah, serta pantauan return per daerah
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <!-- Level Switcher -->
                        <div class="inline-flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200">
                            <button
                                v-for="lvl in [
                                    { id: 'province' as const, label: 'Provinsi' },
                                    { id: 'city' as const, label: 'Kota/Kab' },
                                    { id: 'subdistrict' as const, label: 'Kecamatan' },
                                ]"
                                :key="lvl.id"
                                type="button"
                                @click="regionLevel = lvl.id"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                :class="regionLevel === lvl.id ? 'bg-white text-sky-700 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            >
                                {{ lvl.label }}
                            </button>
                        </div>

                        <div class="relative">
                            <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                v-model="regionSearch"
                                type="text"
                                :placeholder="`Cari ${regionLevelLabel}...`"
                                class="pl-8 pr-3 py-1.5 text-xs rounded-xl border-slate-300 w-44"
                            />
                        </div>

                        <select v-model="regionSort" class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold">
                            <option value="orders_count">Urut: Order Terbanyak</option>
                            <option value="closing_R">Urut: Repeat Terbanyak</option>
                            <option value="return_orders">Urut: Return Terbanyak</option>
                            <option value="gross_revenue">Urut: Omset Tertinggi</option>
                        </select>

                        <ViewModeToggle v-model="regionViewMode" />
                    </div>
                </div>

                <div v-if="regionViewMode === 'card'" class="p-5 bg-slate-200/45 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    <div v-for="(r, idx) in paginatedRegions" :key="`${r.region_name}-${r.parent_region}`" class="om-card">
                        <div class="om-card-header">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="h-7 w-7 rounded-lg bg-sky-100 text-sky-700 font-black text-xs flex items-center justify-center shrink-0">
                                    #{{ (regionPage - 1) * regionPerPage + idx + 1 }}
                                </span>
                                <div class="min-w-0">
                                    <div class="font-extrabold text-sm text-slate-900 truncate">{{ r.region_name }}</div>
                                    <div v-if="r.parent_region" class="text-[11px] text-slate-500 truncate">{{ r.parent_region }}</div>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-sky-50 text-sky-700 font-mono">
                                {{ r.order_share }}%
                            </span>
                        </div>
                        <div class="om-card-body">
                            <div class="grid grid-cols-3 gap-2">
                                <div class="om-card-tile">
                                    <div class="text-[10px] font-bold uppercase text-slate-500">Order &amp; Pembeli</div>
                                    <div class="text-xs font-extrabold text-slate-900 mt-1">{{ r.orders_count }} Ord</div>
                                    <div class="text-[11px] text-slate-500">{{ r.unique_customers }} org</div>
                                </div>
                                <div class="om-card-tile">
                                    <div class="text-[10px] font-bold uppercase text-slate-500">Repeat</div>
                                    <div class="text-xs font-extrabold text-emerald-700 mt-1">{{ r.closing_R }} Ord</div>
                                    <div class="text-[11px] text-emerald-600">{{ r.repeat_rate }}%</div>
                                </div>
                                <div class="om-card-tile">
                                    <div class="text-[10px] font-bold uppercase text-slate-500">Return</div>
                                    <div class="text-xs font-extrabold mt-1" :class="r.return_orders > 0 ? 'text-rose-600' : 'text-slate-700'">{{ r.return_orders }} Ord</div>
                                    <div class="text-[11px] text-slate-500">{{ r.return_rate }}%</div>
                                </div>
                            </div>
                            <BoxStatusPills
                                :delivered="r.delivered_box"
                                :in-process="r.in_process_box"
                                :returned="r.return_box"
                                compact
                            />
                            <div class="text-xs text-slate-600 flex items-center justify-between gap-2 pt-1">
                                <span class="flex items-center gap-1.5 min-w-0">
                                    <ProductBrandBadges v-if="r.top_product && r.top_product !== '-'" :label="r.top_product" display="full" size="xs" />
                                    <span v-else class="text-slate-400">-</span>
                                </span>
                                <span class="font-mono font-bold text-slate-900 shrink-0">{{ formatFullCurrency(r.gross_revenue) }}</span>
                            </div>
                        </div>
                    </div>
                    <div v-if="paginatedRegions.length === 0" class="md:col-span-2 xl:col-span-3 text-center py-10 text-xs text-slate-400 bg-white rounded-xl border border-slate-200">
                        Belum ada data wilayah customer pada level ini.
                    </div>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5 text-center w-12">#</th>
                                <th class="px-4 py-3.5">{{ regionLevelLabel }}</th>
                                <th class="px-4 py-3.5 text-center">Order &amp; Customer Unik</th>
                                <th class="px-4 py-3.5 text-center">Box &amp; O/F/R</th>
                                <th class="px-4 py-3.5 text-center">Terkirim / Return</th>
                                <th class="px-4 py-3.5">Produk Terlaris di Daerah</th>
                                <th class="px-4 py-3.5 text-right">Omset &amp; Gross Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(r, idx) in paginatedRegions" :key="`${r.region_name}-${r.parent_region}`" :class="r.is_missing ? 'bg-slate-50/70' : ''">
                                <td class="px-4 py-3.5 text-center font-mono font-bold text-slate-400">
                                    {{ (regionPage - 1) * regionPerPage + idx + 1 }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-bold" :class="r.is_missing ? 'text-slate-400 italic' : 'text-slate-900'">
                                        {{ r.region_name }}
                                    </div>
                                    <div v-if="r.parent_region" class="text-[11px] text-slate-500">{{ r.parent_region }}</div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="font-bold text-slate-900">
                                        {{ r.orders_count }} Order <span class="text-xs font-normal text-slate-500">({{ r.order_share }}%)</span>
                                    </div>
                                    <div class="text-[11px] text-slate-500">{{ r.unique_customers }} pembeli unik</div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="text-xs font-bold text-indigo-600">{{ formatBox(r.box_qty) }} Box</div>
                                    <BoxStatusPills
                                        :delivered="r.delivered_box"
                                        :in-process="r.in_process_box"
                                        :returned="r.return_box"
                                        compact
                                        align="center"
                                        class="mt-1"
                                    />
                                    <div class="inline-flex items-center gap-1 text-[10px] font-mono mt-1">
                                        <span class="px-1.5 py-0 rounded bg-blue-50 text-blue-700 font-bold">O:{{ r.closing_O }}</span>
                                        <span class="px-1.5 py-0 rounded bg-amber-50 text-amber-700 font-bold">F:{{ r.closing_F }}</span>
                                        <span class="px-1.5 py-0 rounded bg-emerald-50 text-emerald-700 font-bold">R:{{ r.closing_R }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="text-xs font-semibold text-emerald-700">{{ r.delivered_orders }} Terkirim</div>
                                    <div class="text-xs font-bold mt-0.5" :class="r.return_orders > 0 ? 'text-rose-600' : 'text-slate-400'">
                                        Return: {{ r.return_orders }} ({{ r.return_rate }}%)
                                    </div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <ProductBrandBadges v-if="r.top_product && r.top_product !== '-'" :label="r.top_product" display="full" size="xs" />
                                    <span v-else class="text-xs text-slate-400">-</span>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatFullCurrency(r.gross_revenue) }}</div>
                                    <div class="text-xs font-bold" :class="r.gross_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                        GP: {{ formatFullCurrency(r.gross_profit) }}
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="paginatedRegions.length === 0">
                                <td colspan="7" class="text-center py-12 text-slate-400">
                                    Belum ada data daerah order pada filter ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="client"
                    :from="regionFrom"
                    :to="regionTo"
                    :total="filteredRegions.length"
                    :per-page="regionPerPage"
                    :current-page="regionPage"
                    :total-pages="regionTotalPages"
                    :item-label="regionLevelLabel.toLowerCase()"
                    @update:current-page="regionPage = $event"
                    @update:per-page="regionPerPage = $event"
                />
            </div>
        </div>
    </AuthenticatedLayout>
</template>

