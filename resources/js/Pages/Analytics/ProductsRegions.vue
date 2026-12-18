<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ChartModeToggle from '@/Components/ChartModeToggle.vue';
import AsyncInteractiveChart from '@/Components/AsyncInteractiveChart.vue';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';
import BoxStatusPills from '@/Components/BoxStatusPills.vue';
import { primaryProductBrand } from '@/utils/badges';
import { Deferred, Head, router } from '@inertiajs/vue3';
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
    SlidersHorizontal,
    BarChart3,
} from 'lucide-vue-next';

const props = defineProps<{
    summary: {
        total_orders: number;
        total_box: number;
        all_box?: number;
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
        new_box?: number;
        followup_box?: number;
        repeat_box?: number;
        repeat_box_rate?: number;
        return_orders: number;
        return_rate: number;
        return_box_rate?: number;
        unique_products_count: number;
        unique_provinces_count: number;
        province_coverage_rate: number;
        province_box_coverage_rate?: number;
        top_product_name: string;
        top_product_orders: number;
        top_product_box?: number;
        top_repeat_product_name: string;
        top_repeat_product_count: number;
        top_repeat_product_box?: number;
        top_return_product_name: string;
        top_return_product_count: number;
        top_return_product_box?: number;
        top_province_name: string;
        top_province_orders: number;
        top_province_box?: number;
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
        productNewAndFuBox?: number[];
        productRepeatBox?: number[];
        productReturnBox?: number[];
        provinceLabels: string[];
        provinceOrders: number[];
        provinceRepeat: number[];
        provinceReturn: number[];
        provinceBox?: number[];
        provinceRepeatBox?: number[];
        provinceReturnBox?: number[];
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

const activeTab = ref<'products' | 'regions'>('products');
const showChart = ref(false);
const showMobileFilters = ref(false);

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

const activeExtraFilterCount = computed(() => {
    let count = 0;
    if (props.teams.length > 1 && teamId.value && teamId.value !== 'all') count++;
    if (advertiserId.value) count++;
    if (csId.value) count++;
    if (closingType.value) count++;
    return count;
});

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

function resetSecondaryFilters() {
    if (props.teams.length > 1) teamId.value = 'all';
    advertiserId.value = '';
    csId.value = '';
    closingType.value = '';
    applyFilter();
}

// Product Search, Sort (Box-first) & Pagination
const productSearch = ref('');
const productSort = ref<'box_qty' | 'total_pv' | 'gross_revenue' | 'closing_box_R' | 'return_box' | 'gross_profit'>('box_qty');

const filteredProducts = computed(() => {
    const q = productSearch.value.trim().toLowerCase();
    const list = (props.products || []).filter((p: any) =>
        !q || String(p.label || '').toLowerCase().includes(q)
    );
    return [...list].sort((a: any, b: any) => {
        const diff = Number(b[productSort.value] || 0) - Number(a[productSort.value] || 0);
        if (diff !== 0) return diff;
        return Number(b.all_box || 0) - Number(a.all_box || 0);
    });
});

const {
    pageSize: productPerPage,
    currentPage: productPage,
    totalPages: productTotalPages,
    paginatedItems: paginatedProducts,
    from: productFrom,
    to: productTo,
} = useClientPagination(() => filteredProducts.value, 20);

// Region Level, Search, Sort (Box-first) & Pagination
const regionLevel = ref<'province' | 'city' | 'subdistrict'>('province');
const regionSearch = ref('');
const regionSort = ref<'box_qty' | 'closing_box_R' | 'return_box' | 'gross_revenue'>('box_qty');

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
        const diff = Number(b[regionSort.value] || 0) - Number(a[regionSort.value] || 0);
        if (diff !== 0) return diff;
        return Number(b.all_box || 0) - Number(a.all_box || 0);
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
                label: 'Baru + FU (Box)',
                data: props.charts?.productNewAndFuBox || props.charts?.productNewAndFu || [],
                backgroundColor: '#4f46e5',
                borderRadius: 4,
                maxBarThickness: 28,
            },
            {
                label: 'Repeat (Box)',
                data: props.charts?.productRepeatBox || props.charts?.productRepeat || [],
                backgroundColor: '#10b981',
                borderRadius: 4,
                maxBarThickness: 28,
            },
            {
                label: 'Return (Box)',
                data: props.charts?.productReturnBox || props.charts?.productReturn || [],
                backgroundColor: '#f43f5e',
                borderRadius: 4,
                maxBarThickness: 28,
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
            tooltip: chartTooltipOptions((ctx) => ` ${ctx.dataset.label}: ${formatBox(Number(ctx.raw))} Box`),
        },
        scales: {
            x: categoryXAxisOptions(),
            y: countYAxisOptions('left', ' box'),
        },
    },
}));

const provinceChartConfig = computed(() => ({
    data: {
        labels: props.charts?.provinceLabels || [],
        datasets: [
            {
                label: 'Box Aktif',
                data: props.charts?.provinceBox || props.charts?.provinceOrders || [],
                backgroundColor: '#0ea5e9',
                borderRadius: 4,
                maxBarThickness: 28,
            },
            {
                label: 'Repeat (Box)',
                data: props.charts?.provinceRepeatBox || props.charts?.provinceRepeat || [],
                backgroundColor: '#10b981',
                borderRadius: 4,
                maxBarThickness: 28,
            },
            {
                label: 'Return (Box)',
                data: props.charts?.provinceReturnBox || props.charts?.provinceReturn || [],
                backgroundColor: '#f43f5e',
                borderRadius: 4,
                maxBarThickness: 28,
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
            tooltip: chartTooltipOptions((ctx) => ` ${ctx.dataset.label}: ${formatBox(Number(ctx.raw))} Box`),
        },
        scales: {
            x: categoryXAxisOptions(),
            y: countYAxisOptions('left', ' box'),
        },
    },
}));
</script>

<template>
    <Head title="Produk & Wilayah (Berbasis Box)" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Produk &amp; Wilayah
                    </h2>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Peringkat penjualan produk, repeat, retur, dan sebaran daerah dalam satuan Box.
                    </p>
                </div>

                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <MetaDateRangePicker
                        v-model:start-date="startDate"
                        v-model:end-date="endDate"
                        align="right"
                        @apply="applyFilter"
                    />
                    <button
                        type="button"
                        @click="showMobileFilters = !showMobileFilters"
                        :aria-expanded="showMobileFilters"
                        class="md:hidden min-h-[44px] inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 cursor-pointer shrink-0"
                    >
                        <SlidersHorizontal class="w-4 h-4 text-indigo-600" aria-hidden="true" />
                        <span>Filter</span>
                        <span
                            v-if="activeExtraFilterCount > 0"
                            class="px-1.5 py-0.5 rounded-full bg-indigo-600 text-white text-[10px] font-mono"
                        >
                            {{ activeExtraFilterCount }}
                        </span>
                    </button>
                </div>
            </div>
        </template>

        <div class="space-y-5">
            <!-- Filter Bar (1 baris tenang di desktop, drawer di mobile) -->
            <div
                :class="showMobileFilters ? 'block' : 'hidden md:block'"
                class="bg-white p-3.5 rounded-2xl border border-slate-200 shadow-2xs"
            >
                <div class="flex flex-wrap items-center gap-2.5">
                    <select
                        v-if="teams.length > 1"
                        v-model="teamId"
                        @change="applyFilter"
                        aria-label="Filter Tim"
                        class="min-h-[44px] md:min-h-0 flex-1 sm:flex-initial text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-semibold text-slate-700"
                    >
                        <option value="all">Semua Tim</option>
                        <option v-for="t in teams" :key="t.id" :value="String(t.id)">{{ t.name }}</option>
                    </select>

                    <select
                        v-model="advertiserId"
                        @change="applyFilter"
                        aria-label="Filter Advertiser"
                        class="min-h-[44px] md:min-h-0 flex-1 sm:flex-initial text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-semibold text-slate-700"
                    >
                        <option value="">Semua Advertiser</option>
                        <option v-for="adv in advertisers" :key="adv.id" :value="String(adv.id)">{{ adv.name }}</option>
                    </select>

                    <select
                        v-model="csId"
                        @change="applyFilter"
                        aria-label="Filter CS"
                        class="min-h-[44px] md:min-h-0 flex-1 sm:flex-initial text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-semibold text-slate-700"
                    >
                        <option value="">Semua CS</option>
                        <option v-for="cs in csList" :key="cs.id" :value="String(cs.id)">{{ cs.name }}</option>
                    </select>

                    <select
                        v-model="closingType"
                        @change="applyFilter"
                        aria-label="Filter Tipe Closing"
                        class="min-h-[44px] md:min-h-0 flex-1 sm:flex-initial text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-semibold text-slate-700"
                    >
                        <option value="">Semua Tipe Closing</option>
                        <option value="O">O: Order Baru</option>
                        <option value="F">F: Follow Up</option>
                        <option value="R">R: Repeat</option>
                        <option value="F_DB">F-DB: FU Database</option>
                        <option value="R_DB">R-DB: Repeat DB</option>
                    </select>

                    <button
                        v-if="activeExtraFilterCount > 0"
                        type="button"
                        @click="resetSecondaryFilters"
                        class="min-h-[44px] md:min-h-0 inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition cursor-pointer"
                    >
                        <RotateCcw class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- 4 Kartu KPI Berbasis Box -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="om-kpi-card border-t-indigo-600 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Produk Terlaris</div>
                        <div class="mt-1.5">
                            <ProductBrandBadges v-if="summary.top_product_name && summary.top_product_name !== '-'" :label="summary.top_product_name" display="full" size="sm" />
                            <span v-else class="text-base font-black text-slate-900">-</span>
                        </div>
                        <div class="text-xs text-indigo-700 font-bold mt-1.5">
                            {{ formatBox(summary.top_product_box ?? 0) }} Box
                            <span class="font-normal text-slate-600">&middot; {{ summary.unique_products_count }} varian &middot;</span>
                            <span class="text-violet-700 font-mono"> {{ formatPv(summary.total_pv || 0) }} PV</span>
                        </div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-indigo-50 text-indigo-600 shrink-0">
                        <Award class="w-5 h-5" aria-hidden="true" />
                    </div>
                </div>

                <div class="om-kpi-card border-t-emerald-500 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Repeat Tertinggi (Box)</div>
                        <div class="mt-1.5">
                            <ProductBrandBadges v-if="summary.top_repeat_product_name && summary.top_repeat_product_name !== '-'" :label="summary.top_repeat_product_name" display="full" size="sm" />
                            <span v-else class="text-base font-black text-emerald-700">-</span>
                        </div>
                        <div class="text-xs text-slate-600 mt-1.5">
                            <strong class="text-emerald-700">{{ formatBox(summary.repeat_box ?? 0) }} Box</strong>
                            ({{ summary.repeat_box_rate ?? summary.repeat_rate }}% dari total Box)
                        </div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-emerald-50 text-emerald-600 shrink-0">
                        <Repeat class="w-5 h-5" aria-hidden="true" />
                    </div>
                </div>

                <div class="om-kpi-card border-t-sky-500 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Wilayah Terbanyak</div>
                        <div class="text-base font-black text-sky-700 mt-1 truncate">
                            {{ summary.top_province_name }}
                        </div>
                        <div class="text-xs text-slate-600 mt-1">
                            <strong class="text-sky-700">{{ formatBox(summary.top_province_box ?? 0) }} Box</strong>
                            &middot; {{ summary.unique_provinces_count }} provinsi ({{ summary.province_box_coverage_rate ?? summary.province_coverage_rate }}% terisi)
                        </div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-sky-50 text-sky-600 shrink-0">
                        <MapPin class="w-5 h-5" aria-hidden="true" />
                    </div>
                </div>

                <div class="om-kpi-card border-t-rose-500 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Omset &amp; Retur Box</div>
                        <div class="text-base font-black font-mono text-slate-900 mt-1">
                            {{ formatFullCurrency(summary.gross_revenue) }}
                        </div>
                        <div class="text-xs mt-1" :class="(summary.return_box_rate ?? summary.return_rate) > 5 ? 'text-rose-700 font-bold' : 'text-slate-600'">
                            Retur: {{ formatBox(summary.return_box ?? 0) }} Box ({{ summary.return_box_rate ?? summary.return_rate }}%)
                        </div>
                        <BoxStatusPills
                            :delivered="summary.delivered_box"
                            :in-process="summary.in_process_box"
                            :returned="summary.return_box"
                            compact
                            class="mt-1.5"
                        />
                    </div>
                    <div class="p-2.5 rounded-xl bg-rose-50 text-rose-600 shrink-0">
                        <AlertTriangle class="w-5 h-5" aria-hidden="true" />
                    </div>
                </div>
            </div>

            <!-- Bar Tab Utama + Toggle Grafik Kontekstual -->
            <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-2 rounded-2xl border border-slate-200 shadow-2xs">
                <div class="inline-flex items-center gap-1 bg-slate-100 p-1 rounded-xl" role="tablist">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'products'"
                        @click="activeTab = 'products'"
                        class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="activeTab === 'products' ? 'bg-white text-indigo-700 shadow-xs ring-1 ring-slate-200/80' : 'text-slate-600 hover:text-slate-900'"
                    >
                        <Package class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Analisa Produk</span>
                        <span
                            class="px-1.5 py-0.5 rounded-full text-[11px] font-mono"
                            :class="activeTab === 'products' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-200 text-slate-700'"
                        >
                            {{ filteredProducts.length }}
                        </span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'regions'"
                        @click="activeTab = 'regions'"
                        class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="activeTab === 'regions' ? 'bg-white text-sky-700 shadow-xs ring-1 ring-slate-200/80' : 'text-slate-600 hover:text-slate-900'"
                    >
                        <MapPin class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Persebaran Wilayah</span>
                        <span
                            class="px-1.5 py-0.5 rounded-full text-[11px] font-mono"
                            :class="activeTab === 'regions' ? 'bg-sky-100 text-sky-800' : 'bg-slate-200 text-slate-700'"
                        >
                            {{ filteredRegions.length }}
                        </span>
                    </button>
                </div>

                <button
                    type="button"
                    @click="showChart = !showChart"
                    :aria-expanded="showChart"
                    class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold border transition cursor-pointer"
                    :class="showChart
                        ? 'bg-indigo-50 text-indigo-700 border-indigo-200 hover:bg-indigo-100'
                        : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                >
                    <BarChart3 class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>{{ showChart ? 'Tutup Grafik' : 'Lihat Grafik' }}</span>
                </button>
            </div>

            <!-- 1 Grafik Kontekstual Berbasis Box (Mengikuti Tab Aktif) -->
            <div v-if="showChart" class="om-panel">
                <div class="om-panel-header" :class="activeTab === 'products' ? 'border-l-4 border-l-indigo-600' : 'border-l-4 border-l-sky-500'">
                    <div>
                        <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wide">
                            {{ activeTab === 'products' ? 'Top 10 Produk Berdasarkan Box (Baru/FU vs Repeat vs Return)' : 'Top 10 Provinsi Berdasarkan Box (Aktif vs Repeat vs Return)' }}
                        </h3>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Seluruh batang grafik dihitung dalam satuan Box.
                        </p>
                    </div>
                    <ChartModeToggle />
                </div>
                <div class="p-4 h-72">
                    <Deferred data="charts">
                        <template #fallback>
                            <div class="h-full w-full rounded-xl bg-slate-100/80 animate-pulse flex flex-col items-center justify-center gap-2 text-xs text-slate-600">
                                <div class="w-7 h-7 rounded-full border-2 border-indigo-200 border-t-indigo-600 animate-spin" />
                                <span>Memuat grafik berbasis Box...</span>
                            </div>
                        </template>
                        <AsyncInteractiveChart
                            v-if="activeTab === 'products' && charts?.productLabels?.length"
                            type="bar"
                            :data="productChartConfig.data"
                            :options="productChartConfig.options"
                        />
                        <AsyncInteractiveChart
                            v-else-if="activeTab === 'regions' && charts?.provinceLabels?.length"
                            type="bar"
                            :data="provinceChartConfig.data"
                            :options="provinceChartConfig.options"
                        />
                        <div v-else class="h-full flex items-center justify-center text-xs text-slate-600">
                            Belum ada data Box pada periode dan filter ini.
                        </div>
                    </Deferred>
                </div>
            </div>

            <!-- TAB 1: ANALISA PRODUK (BERBASIS BOX) -->
            <div v-if="activeTab === 'products'" class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600 flex-wrap gap-3">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">
                            Peringkat Produk per Box ({{ filteredProducts.length }})
                        </h3>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Urutan default berdasarkan Box aktif terjual terbanyak.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                        <div class="relative flex-1 sm:flex-initial">
                            <Search class="w-3.5 h-3.5 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                            <input
                                v-model="productSearch"
                                type="text"
                                aria-label="Cari produk atau paket"
                                placeholder="Cari produk..."
                                class="w-full sm:w-48 min-h-[44px] md:min-h-0 pl-8 pr-3 py-1.5 text-xs rounded-xl border-slate-300"
                            />
                        </div>
                        <select
                            v-model="productSort"
                            aria-label="Urutkan produk"
                            class="min-h-[44px] md:min-h-0 text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold text-slate-700"
                        >
                            <option value="box_qty">Urut: Box Terbanyak</option>
                            <option value="total_pv">Urut: PV Tertinggi</option>
                            <option value="closing_box_R">Urut: Repeat (Box)</option>
                            <option value="return_box">Urut: Return (Box)</option>
                            <option value="gross_revenue">Urut: Omset Tertinggi</option>
                            <option value="gross_profit">Urut: Gross Profit</option>
                        </select>
                    </div>
                </div>

                <!-- Kartu Mobile Otomatis -->
                <div class="md:hidden p-4 bg-slate-100/70 space-y-3">
                    <div
                        v-for="(p, idx) in paginatedProducts"
                        :key="p.label"
                        class="bg-white rounded-xl border border-slate-200 border-l-4 p-3.5 space-y-3 shadow-2xs"
                        :class="primaryProductBrand(p.label).rowBorderClass"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="h-7 w-7 rounded-lg bg-indigo-100 text-indigo-700 font-black text-xs flex items-center justify-center shrink-0">
                                    #{{ (productPage - 1) * productPerPage + idx + 1 }}
                                </span>
                                <ProductBrandBadges :label="p.label" display="full" size="sm" />
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 font-mono shrink-0">
                                {{ p.box_share ?? p.order_share }}%
                            </span>
                        </div>

                        <div class="grid grid-cols-3 gap-2">
                            <div class="om-card-tile">
                                <div class="text-[11px] font-bold text-slate-600">Box Aktif</div>
                                <div class="text-sm font-black text-indigo-700 mt-0.5">{{ formatBox(p.box_qty) }}</div>
                                <div class="text-[11px] text-slate-600">{{ formatPv(p.total_pv || 0) }} PV</div>
                            </div>
                            <div class="om-card-tile">
                                <div class="text-[11px] font-bold text-slate-600">Repeat</div>
                                <div class="text-sm font-black text-emerald-700 mt-0.5">{{ formatBox(p.closing_box_R ?? 0) }}</div>
                                <div class="text-[11px] text-emerald-700 font-semibold">{{ p.repeat_box_rate ?? p.repeat_rate }}%</div>
                            </div>
                            <div class="om-card-tile">
                                <div class="text-[11px] font-bold text-slate-600">Return</div>
                                <div class="text-sm font-black mt-0.5" :class="(p.return_box || 0) > 0 ? 'text-rose-700' : 'text-slate-700'">{{ formatBox(p.return_box ?? 0) }}</div>
                                <div class="text-[11px] text-slate-600">{{ p.return_box_rate ?? p.return_rate }}%</div>
                            </div>
                        </div>

                        <BoxStatusPills
                            :delivered="p.delivered_box"
                            :in-process="p.in_process_box"
                            :returned="p.return_box"
                            compact
                        />

                        <div class="flex items-center justify-between text-xs pt-2 border-t border-slate-100">
                            <span class="text-slate-600">Omset <strong class="font-mono text-slate-900">{{ formatFullCurrency(p.gross_revenue) }}</strong></span>
                            <span class="font-mono font-bold text-emerald-700">GP {{ formatFullCurrency(p.gross_profit) }}</span>
                        </div>
                    </div>

                    <div v-if="paginatedProducts.length === 0" class="text-center py-10 text-xs text-slate-600 bg-white rounded-xl border border-slate-200">
                        Belum ada data produk pada filter ini. Coba perluas rentang tanggal.
                    </div>
                </div>

                <!-- Tabel Desktop Ringkas (6 Kolom) -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5 text-center w-12">#</th>
                                <th class="px-4 py-3.5">Produk / Paket</th>
                                <th class="px-4 py-3.5 text-center">Box &amp; PV</th>
                                <th class="px-4 py-3.5 text-center">Tipe Closing (Box)</th>
                                <th class="px-4 py-3.5 text-center">Repeat &amp; Return (Box)</th>
                                <th class="px-4 py-3.5 text-right">Omset &amp; Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(p, idx) in paginatedProducts"
                                :key="p.label"
                                class="border-l-4"
                                :class="primaryProductBrand(p.label).rowBorderClass"
                            >
                                <td class="px-4 py-3.5 text-center font-mono font-bold text-slate-500">
                                    {{ (productPage - 1) * productPerPage + idx + 1 }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <ProductBrandBadges :label="p.label" display="full" size="xs" />
                                    <div v-if="p.unit_pv" class="text-[11px] text-slate-600 font-mono mt-1">
                                        {{ formatPv(p.unit_pv) }} PV / paket
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="font-extrabold text-slate-900">
                                        {{ formatBox(p.box_qty) }} Box
                                        <span class="text-xs font-semibold text-indigo-700">({{ p.box_share ?? p.order_share }}%)</span>
                                    </div>
                                    <div class="text-xs text-slate-600 mt-0.5">
                                        <span class="text-violet-700 font-mono font-bold">{{ formatPv(p.total_pv || 0) }} PV</span>
                                        &middot; {{ p.orders_count }} order
                                    </div>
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
                                        <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-bold">O: {{ formatBox(p.closing_box_O ?? 0) }}</span>
                                        <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 font-bold">F: {{ formatBox(p.closing_box_F ?? 0) }}</span>
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold">R: {{ formatBox(p.closing_box_R ?? 0) }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="text-xs font-bold text-emerald-700">
                                        Repeat: {{ p.repeat_box_rate ?? p.repeat_rate }}%
                                    </div>
                                    <div
                                        class="text-xs font-bold mt-0.5"
                                        :class="(p.return_box || 0) > 0 ? 'text-rose-700' : 'text-slate-600'"
                                    >
                                        Return: {{ formatBox(p.return_box ?? 0) }} Box ({{ p.return_box_rate ?? p.return_rate }}%)
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatFullCurrency(p.gross_revenue) }}</div>
                                    <div class="text-xs font-bold mt-0.5" :class="p.gross_profit >= 0 ? 'text-emerald-700' : 'text-rose-700'">
                                        GP {{ formatFullCurrency(p.gross_profit) }} ({{ p.margin_percent }}%)
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="paginatedProducts.length === 0">
                                <td colspan="6" class="text-center py-12 text-slate-600">
                                    Belum ada data produk pada filter ini. Coba perluas rentang tanggal.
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

            <!-- TAB 2: PERSEBARAN WILAYAH (BERBASIS BOX) -->
            <div v-else class="om-panel">
                <div class="om-panel-header border-l-4 border-l-sky-500 flex-wrap gap-3">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">
                            Peringkat Wilayah per Box ({{ regionLevelLabel }} &middot; {{ filteredRegions.length }})
                        </h3>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Sebaran Box aktif, produk terlaris per daerah (Box), dan rasio return Box.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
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
                                class="min-h-[36px] md:min-h-0 px-2.5 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="regionLevel === lvl.id ? 'bg-white text-sky-700 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            >
                                {{ lvl.label }}
                            </button>
                        </div>

                        <div class="relative flex-1 sm:flex-initial">
                            <Search class="w-3.5 h-3.5 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
                            <input
                                v-model="regionSearch"
                                type="text"
                                :aria-label="`Cari ${regionLevelLabel}`"
                                :placeholder="`Cari ${regionLevelLabel}...`"
                                class="w-full sm:w-44 min-h-[44px] md:min-h-0 pl-8 pr-3 py-1.5 text-xs rounded-xl border-slate-300"
                            />
                        </div>

                        <select
                            v-model="regionSort"
                            aria-label="Urutkan wilayah"
                            class="min-h-[44px] md:min-h-0 text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold text-slate-700"
                        >
                            <option value="box_qty">Urut: Box Terbanyak</option>
                            <option value="closing_box_R">Urut: Repeat (Box)</option>
                            <option value="return_box">Urut: Return (Box)</option>
                            <option value="gross_revenue">Urut: Omset Tertinggi</option>
                        </select>
                    </div>
                </div>

                <!-- Kartu Mobile Otomatis -->
                <div class="md:hidden p-4 bg-slate-100/70 space-y-3">
                    <div
                        v-for="(r, idx) in paginatedRegions"
                        :key="`${r.region_name}-${r.parent_region}`"
                        class="bg-white rounded-xl border border-slate-200 p-3.5 space-y-3 shadow-2xs"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="h-7 w-7 rounded-lg bg-sky-100 text-sky-700 font-black text-xs flex items-center justify-center shrink-0">
                                    #{{ (regionPage - 1) * regionPerPage + idx + 1 }}
                                </span>
                                <div class="min-w-0">
                                    <div class="font-extrabold text-sm text-slate-900 truncate">{{ r.region_name }}</div>
                                    <div v-if="r.parent_region" class="text-xs text-slate-600 truncate">{{ r.parent_region }}</div>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-sky-50 text-sky-700 font-mono shrink-0">
                                {{ r.box_share ?? r.order_share }}%
                            </span>
                        </div>

                        <div class="grid grid-cols-3 gap-2">
                            <div class="om-card-tile">
                                <div class="text-[11px] font-bold text-slate-600">Box Aktif</div>
                                <div class="text-sm font-black text-sky-700 mt-0.5">{{ formatBox(r.box_qty) }}</div>
                                <div class="text-[11px] text-slate-600">{{ r.unique_customers }} pembeli</div>
                            </div>
                            <div class="om-card-tile">
                                <div class="text-[11px] font-bold text-slate-600">Repeat</div>
                                <div class="text-sm font-black text-emerald-700 mt-0.5">{{ formatBox(r.closing_box_R ?? 0) }}</div>
                                <div class="text-[11px] text-emerald-700 font-semibold">{{ r.repeat_box_rate ?? r.repeat_rate }}%</div>
                            </div>
                            <div class="om-card-tile">
                                <div class="text-[11px] font-bold text-slate-600">Return</div>
                                <div class="text-sm font-black mt-0.5" :class="(r.return_box || 0) > 0 ? 'text-rose-700' : 'text-slate-700'">{{ formatBox(r.return_box ?? 0) }}</div>
                                <div class="text-[11px] text-slate-600">{{ r.return_box_rate ?? r.return_rate }}%</div>
                            </div>
                        </div>

                        <BoxStatusPills
                            :delivered="r.delivered_box"
                            :in-process="r.in_process_box"
                            :returned="r.return_box"
                            compact
                        />

                        <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100 text-xs">
                            <div class="flex items-center gap-1.5 min-w-0">
                                <ProductBrandBadges v-if="r.top_product && r.top_product !== '-'" :label="r.top_product" display="full" size="xs" />
                                <span v-else class="text-slate-500">-</span>
                            </div>
                            <span class="font-mono font-bold text-slate-900 shrink-0">{{ formatFullCurrency(r.gross_revenue) }}</span>
                        </div>
                    </div>

                    <div v-if="paginatedRegions.length === 0" class="text-center py-10 text-xs text-slate-600 bg-white rounded-xl border border-slate-200">
                        Belum ada data wilayah pada filter ini.
                    </div>
                </div>

                <!-- Tabel Desktop Ringkas (6 Kolom) -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5 text-center w-12">#</th>
                                <th class="px-4 py-3.5">{{ regionLevelLabel }}</th>
                                <th class="px-4 py-3.5 text-center">Box &amp; Pembeli</th>
                                <th class="px-4 py-3.5 text-center">Repeat &amp; Return (Box)</th>
                                <th class="px-4 py-3.5">Produk Terlaris (Box)</th>
                                <th class="px-4 py-3.5 text-right">Omset &amp; Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(r, idx) in paginatedRegions"
                                :key="`${r.region_name}-${r.parent_region}`"
                                :class="r.is_missing ? 'bg-slate-50/70' : ''"
                            >
                                <td class="px-4 py-3.5 text-center font-mono font-bold text-slate-500">
                                    {{ (regionPage - 1) * regionPerPage + idx + 1 }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-bold" :class="r.is_missing ? 'text-slate-500 italic' : 'text-slate-900'">
                                        {{ r.region_name }}
                                    </div>
                                    <div v-if="r.parent_region" class="text-xs text-slate-600">{{ r.parent_region }}</div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="font-extrabold text-slate-900">
                                        {{ formatBox(r.box_qty) }} Box
                                        <span class="text-xs font-semibold text-sky-700">({{ r.box_share ?? r.order_share }}%)</span>
                                    </div>
                                    <div class="text-xs text-slate-600 mt-0.5">
                                        {{ r.unique_customers }} pembeli &middot; {{ r.orders_count }} order
                                    </div>
                                    <BoxStatusPills
                                        :delivered="r.delivered_box"
                                        :in-process="r.in_process_box"
                                        :returned="r.return_box"
                                        compact
                                        align="center"
                                        class="mt-1"
                                    />
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="text-xs font-bold text-emerald-700">
                                        Repeat: {{ formatBox(r.closing_box_R ?? 0) }} Box ({{ r.repeat_box_rate ?? r.repeat_rate }}%)
                                    </div>
                                    <div class="text-xs font-bold mt-0.5" :class="(r.return_box || 0) > 0 ? 'text-rose-700' : 'text-slate-600'">
                                        Return: {{ formatBox(r.return_box ?? 0) }} Box ({{ r.return_box_rate ?? r.return_rate }}%)
                                    </div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div v-if="r.top_product && r.top_product !== '-'" class="space-y-0.5">
                                        <ProductBrandBadges :label="r.top_product" display="full" size="xs" />
                                        <div v-if="r.top_product_box" class="text-[11px] font-semibold text-indigo-700">
                                            {{ formatBox(r.top_product_box) }} Box
                                        </div>
                                    </div>
                                    <span v-else class="text-xs text-slate-500">-</span>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatFullCurrency(r.gross_revenue) }}</div>
                                    <div class="text-xs font-bold mt-0.5" :class="r.gross_profit >= 0 ? 'text-emerald-700' : 'text-rose-700'">
                                        GP {{ formatFullCurrency(r.gross_profit) }}
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="paginatedRegions.length === 0">
                                <td colspan="6" class="text-center py-12 text-slate-600">
                                    Belum ada data wilayah pada filter ini.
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
