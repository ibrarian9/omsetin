<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue';
import Chart from 'chart.js/auto';
import {
    Users, ShoppingBag, TrendingUp, DollarSign, Megaphone,
    Award, BarChart3, PieChart, ArrowRight, Crown, Eye, X, ExternalLink
} from 'lucide-vue-next';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ViewModeToggle from '@/Components/ViewModeToggle.vue';
import { formatBox } from '@/utils/number';
import {
    formatHandlingMode,
    handlingModeBadgeClass,
    roasBadgeClass,
    cogsTierBadgeClass,
    cogsTierLabel,
    modalRoleLabel,
    modalRoleBadgeClass,
} from '@/utils/performance';
import {
    formatFullCurrency,
    chartLegendOptions,
    chartTooltipOptions,
    currencyYAxisOptions,
    countYAxisOptions,
    categoryXAxisOptions,
    baseChartLayoutPadding,
} from '@/utils/chart';

const advViewMode = ref<'card' | 'table'>('card');
const teamViewMode = ref<'card' | 'table'>('card');

const props = defineProps<{
    comparison: any[];
    advertisers?: any[];
    summary?: {
        totalAdvertisers: number;
        totalOrders: number;
        totalBox: number;
        totalRevenue: number;
        totalAdSpend: number;
        totalChats: number;
        avgCpl: number;
        totalReturn: number;
        avgReturnRate: number;
        totalGrossProfit: number;
        totalNetProfit: number;
        avgRoas: number;
        topAdvertiserName: string;
        topAdvertiserProfit: number;
    };
    chartData?: {
        advNames: string[];
        revenue: number[];
        adSpend: number[];
        netProfit: number[];
        orders: number[];
        chats: number[];
        roas: number[];
    };
    filters: {
        start_date: string;
        end_date: string;
    };
}>();

const startDate = ref(props.filters.start_date);
const endDate = ref(props.filters.end_date);

// Client-side pagination for Advertisers & Team summary (default 20, options 20 / 50 / 100)
const advPerPage = ref<number>(20);
const advPage = ref<number>(1);
const visibleAdvertisers = computed(() => {
    const list = props.advertisers || [];
    const start = (advPage.value - 1) * advPerPage.value;
    return list.slice(start, start + advPerPage.value);
});
const advTotalPages = computed(() => Math.max(1, Math.ceil((props.advertisers?.length || 0) / advPerPage.value)));
const advFrom = computed(() => (props.advertisers?.length ? (advPage.value - 1) * advPerPage.value + 1 : 0));
const advTo = computed(() => Math.min(advPage.value * advPerPage.value, props.advertisers?.length || 0));

const teamPerPage = ref<number>(20);
const teamPage = ref<number>(1);
const paginatedComparison = computed(() => {
    const start = (teamPage.value - 1) * teamPerPage.value;
    return (props.comparison || []).slice(start, start + teamPerPage.value);
});
const teamTotalPages = computed(() => Math.max(1, Math.ceil((props.comparison?.length || 0) / teamPerPage.value)));
const teamFrom = computed(() => (props.comparison?.length ? (teamPage.value - 1) * teamPerPage.value + 1 : 0));
const teamTo = computed(() => Math.min(teamPage.value * teamPerPage.value, props.comparison?.length || 0));

watch([() => props.advertisers, advPerPage], () => {
    advPage.value = 1;
});
watch([() => props.comparison, teamPerPage], () => {
    teamPage.value = 1;
});

// Detail Modal states (Advertiser & Team)
const selectedAdvDetail = ref<any | null>(null);
const selectedTeamDetail = ref<any | null>(null);

function openAdvDetail(adv: any) {
    selectedAdvDetail.value = adv;
}

function closeAdvDetail() {
    selectedAdvDetail.value = null;
}

function openTeamDetail(team: any) {
    selectedTeamDetail.value = team;
}

function closeTeamDetail() {
    selectedTeamDetail.value = null;
}

const financialChartCanvas = ref<HTMLCanvasElement | null>(null);
const volumeChartCanvas = ref<HTMLCanvasElement | null>(null);
let financialChart: Chart | null = null;
let volumeChart: Chart | null = null;

function formatCurrency(val: number): string {
    return formatFullCurrency(val);
}

const formatHandlingLabel = formatHandlingMode;

function applyFilter() {
    router.get(route('performance.teams'), {
        start_date: startDate.value,
        end_date: endDate.value,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function initCharts() {
    if (!props.chartData || !props.chartData.advNames?.length) return;

    if (financialChart) financialChart.destroy();
    if (volumeChart) volumeChart.destroy();

    if (financialChartCanvas.value) {
        financialChart = new Chart(financialChartCanvas.value, {
            type: 'bar',
            data: {
                labels: props.chartData.advNames,
                datasets: [
                    {
                        label: 'Omset Penjualan (Rp)',
                        data: props.chartData.revenue,
                        backgroundColor: 'rgba(79, 70, 229, 0.8)',
                        borderColor: '#4338ca',
                        borderWidth: 1.5,
                        borderRadius: 6,
                        maxBarThickness: 28,
                    },
                    {
                        label: 'Spend Iklan + PPN (Rp)',
                        data: props.chartData.adSpend,
                        backgroundColor: 'rgba(245, 158, 11, 0.85)',
                        borderColor: '#d97706',
                        borderWidth: 1.5,
                        borderRadius: 6,
                        maxBarThickness: 28,
                    },
                    {
                        label: 'Net Untung Bersih (Rp)',
                        data: props.chartData.netProfit,
                        backgroundColor: 'rgba(16, 185, 129, 0.85)',
                        borderColor: '#059669',
                        borderWidth: 1.5,
                        borderRadius: 6,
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
                    tooltip: chartTooltipOptions(),
                },
                scales: {
                    y: currencyYAxisOptions('left'),
                    x: categoryXAxisOptions(),
                },
            },
        });
    }

    if (volumeChartCanvas.value) {
        volumeChart = new Chart(volumeChartCanvas.value, {
            type: 'bar',
            data: {
                labels: props.chartData.advNames,
                datasets: [
                    {
                        label: 'Total Chat Leads',
                        data: props.chartData.chats,
                        backgroundColor: 'rgba(14, 165, 233, 0.78)',
                        borderColor: '#0284c7',
                        borderWidth: 1.5,
                        borderRadius: 6,
                        maxBarThickness: 28,
                        yAxisID: 'yVolume',
                        order: 2,
                    },
                    {
                        label: 'Closing Order (Paket)',
                        data: props.chartData.orders,
                        backgroundColor: 'rgba(139, 92, 246, 0.82)',
                        borderColor: '#7c3aed',
                        borderWidth: 1.5,
                        borderRadius: 6,
                        maxBarThickness: 28,
                        yAxisID: 'yVolume',
                        order: 1,
                    },
                    {
                        label: 'ROAS (x)',
                        data: props.chartData.roas,
                        type: 'line',
                        borderColor: '#10b981',
                        backgroundColor: '#059669',
                        borderWidth: 2.5,
                        pointRadius: 5,
                        pointHoverRadius: 7,
                        yAxisID: 'yRoas',
                        order: 0,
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
                    tooltip: chartTooltipOptions((ctx) => {
                        if (ctx.datasetIndex === 2) return ` ROAS: ${ctx.raw}x`;
                        return ` ${ctx.dataset.label}: ${ctx.raw}`;
                    }),
                },
                scales: {
                    yVolume: countYAxisOptions('left', ''),
                    yRoas: countYAxisOptions('right', 'x'),
                    x: categoryXAxisOptions(),
                },
            },
        });
    }
}

function calcRatioPercent(part: number, total: number): number {
    if (!total || total <= 0) return 0;
    return Math.round((part / total) * 1000) / 10;
}

function calcAvgPerOrder(total: number, orders: number): number {
    if (!orders || orders <= 0) return 0;
    return Math.round(total / orders);
}

function handleEscapeKey(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        closeAdvDetail();
        closeTeamDetail();
    }
}

onMounted(() => {
    initCharts();
    window.addEventListener('keydown', handleEscapeKey);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleEscapeKey);
});

watch(() => props.chartData, () => {
    initCharts();
}, { deep: true });
</script>

<template>
    <Head title="Komparasi Tim & Seluruh Advertiser" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Komparasi Tim &amp; Seluruh Advertiser (Termasuk Ketua Tim)
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Peringkat performa Tim Aziz beserta seluruh pengiklan berdasarkan Omset, Spend Iklan, ROAS, dan Profit Bersih
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('performance.members')"
                        class="bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold px-3 py-1.5 rounded-xl transition flex items-center gap-1.5 shadow-2xs"
                    >
                        <span>Lihat Scorecard CS</span>
                        <ArrowRight class="w-3.5 h-3.5" />
                    </Link>
                    <MetaDateRangePicker
                        v-model:start-date="startDate"
                        v-model:end-date="endDate"
                        align="right"
                        @apply="applyFilter"
                    />
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <!-- 1. KPI Summary Metric Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4" v-if="summary">
                <div class="om-kpi-card border-t-indigo-500">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Pengiklan &amp; Order</span>
                        <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600 ring-1 ring-inset ring-indigo-200/70">
                            <Users class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5 flex items-baseline gap-2">
                        <span class="text-2xl font-black text-slate-900">{{ summary.totalAdvertisers }}</span>
                        <span class="text-xs text-slate-500 font-semibold">Advertiser</span>
                    </div>
                    <div class="text-[11px] text-slate-500 mt-1.5 pt-2 border-t border-slate-100 font-medium">
                        <strong class="text-indigo-600">{{ summary.totalOrders }} Order</strong> ({{ formatBox(summary.totalBox) }} Box)
                    </div>
                </div>

                <div class="om-kpi-card border-t-violet-500">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total Omset Tim</span>
                        <div class="p-2 rounded-xl bg-violet-50 text-violet-600 ring-1 ring-inset ring-violet-200/70">
                            <TrendingUp class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5 text-xl font-black text-slate-900 font-mono">
                        {{ formatCurrency(summary.totalRevenue) }}
                    </div>
                    <div class="text-[11px] text-slate-500 mt-1.5 pt-2 border-t border-slate-100">
                        Gross Profit: <strong class="text-emerald-600 font-mono">{{ formatCurrency(summary.totalGrossProfit) }}</strong>
                    </div>
                </div>

                <div class="om-kpi-card border-t-amber-500">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total Spend (+PPN)</span>
                        <div class="p-2 rounded-xl bg-amber-50 text-amber-600 ring-1 ring-inset ring-amber-200/70">
                            <Megaphone class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5 text-xl font-black text-amber-700 font-mono">
                        {{ formatCurrency(summary.totalAdSpend) }}
                    </div>
                    <div class="text-[11px] text-slate-500 mt-1.5 pt-2 border-t border-slate-100">
                        {{ summary.totalChats }} Chat &bull; Avg CPL <strong class="font-mono text-slate-700">{{ formatCurrency(summary.avgCpl) }}</strong>
                    </div>
                </div>

                <div class="om-kpi-card" :class="summary.totalNetProfit >= 0 ? 'border-t-emerald-500' : 'border-t-rose-500'">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Net Profit &amp; ROAS</span>
                        <div class="p-2 rounded-xl ring-1 ring-inset" :class="summary.totalNetProfit >= 0 ? 'bg-emerald-50 text-emerald-600 ring-emerald-200/70' : 'bg-rose-50 text-rose-600 ring-rose-200/70'">
                            <DollarSign class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5 text-xl font-black font-mono" :class="summary.totalNetProfit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                        {{ formatCurrency(summary.totalNetProfit) }}
                    </div>
                    <div class="text-[11px] text-slate-500 mt-1.5 pt-2 border-t border-slate-100">
                        ROAS: <strong class="text-indigo-600">{{ summary.avgRoas }}x</strong> &bull; Return {{ summary.avgReturnRate }}%
                    </div>
                </div>

                <div class="om-kpi-card border-t-amber-400 bg-gradient-to-br from-white to-amber-50/40">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-amber-700 uppercase tracking-wider">Top Advertiser #1</span>
                        <div class="p-2 rounded-xl bg-amber-100 text-amber-700 ring-1 ring-inset ring-amber-300/70">
                            <Award class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5 text-base font-black text-slate-900 truncate">
                        {{ summary.topAdvertiserName }}
                    </div>
                    <div class="text-[11px] text-emerald-700 font-bold font-mono mt-1.5 pt-2 border-t border-amber-100">
                        Net: {{ formatCurrency(summary.topAdvertiserProfit) }}
                    </div>
                </div>
            </div>

            <!-- 2. Interactive Charts Section -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6" v-if="chartData && chartData.advNames?.length">
                <div class="om-panel p-6 space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-indigo-50 text-indigo-600">
                                <BarChart3 class="w-4 h-4" />
                            </div>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                Komparasi Omset, Spend Iklan &amp; Net Profit
                            </h3>
                        </div>
                        <span class="text-[11px] text-slate-500 font-semibold bg-slate-100 px-2.5 py-0.5 rounded-full">Termasuk Ketua Tim</span>
                    </div>
                    <div class="h-80 w-full">
                        <canvas ref="financialChartCanvas"></canvas>
                    </div>
                </div>

                <div class="om-panel p-6 space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-emerald-50 text-emerald-600">
                                <PieChart class="w-4 h-4" />
                            </div>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                Leads Chat vs Closing Order &amp; ROAS
                            </h3>
                        </div>
                        <span class="text-[11px] text-slate-500 font-semibold bg-slate-100 px-2.5 py-0.5 rounded-full">Efektivitas Konversi</span>
                    </div>
                    <div class="h-80 w-full">
                        <canvas ref="volumeChartCanvas"></canvas>
                    </div>
                </div>
            </div>

            <!-- 3. Peringkat Advertiser (Default Card + Toggle Tabel, Pagination 20/50/100 & Tombol Detail) -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-indigo-100/80 text-indigo-700 shrink-0">
                            <ShoppingBag class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Peringkat Komparasi Advertiser (Termasuk Ketua Tim)
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">Menampilkan {{ advFrom }}-{{ advTo }} dari {{ advertisers?.length || 0 }} pengiklan; klik Detail untuk rincian performa &amp; CS penangan</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2.5 self-start sm:self-auto">
                        <span class="text-[11px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200/80 px-2.5 py-1 rounded-full">{{ advertisers?.length || 0 }} Pengiklan Aktif</span>
                        <ViewModeToggle v-model="advViewMode" />
                    </div>
                </div>

                <!-- Default: Tampilan Kartu Advertiser (Separated Card Canvas + Accent Stripe + Recessed Metric Tiles) -->
                <div v-if="advViewMode === 'card'" class="p-5 sm:p-6 bg-slate-200/45">
                    <div v-if="visibleAdvertisers.length > 0" class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                        <div
                            v-for="(adv, idx) in visibleAdvertisers"
                            :key="adv.user_id"
                            class="om-card"
                        >
                            <!-- Colored Top Rank / Profit Accent Bar -->
                            <div
                                class="h-1.5 w-full"
                                :class="idx === 0 && advPage === 1
                                    ? 'bg-gradient-to-r from-amber-400 via-amber-500 to-orange-400'
                                    : (adv.is_profitable ? 'bg-gradient-to-r from-emerald-500 to-teal-500' : 'bg-gradient-to-r from-rose-500 to-pink-500')"
                            ></div>

                            <!-- Card Header -->
                            <div class="om-card-header">
                                <div class="flex items-start gap-3 min-w-0">
                                    <span
                                        class="h-8 w-8 rounded-xl flex items-center justify-center font-black text-xs shrink-0"
                                        :class="idx === 0 && advPage === 1 ? 'bg-amber-100 text-amber-800 ring-1 ring-amber-300' : 'bg-indigo-100/80 text-indigo-800 ring-1 ring-indigo-200'"
                                    >
                                        #{{ (advPage - 1) * advPerPage + idx + 1 }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-extrabold text-sm text-slate-900 flex flex-wrap items-center gap-1.5">
                                            <span>{{ adv.name }}</span>
                                            <span
                                                v-if="adv.is_leader || adv.team_role === 'leader'"
                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-extrabold uppercase"
                                            >
                                                <Crown class="w-2.5 h-2.5" />
                                                <span>Ketua Tim</span>
                                            </span>
                                        </div>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1 text-[10px]">
                                            <span
                                                v-if="!adv.is_leader && adv.team_role !== 'leader'"
                                                class="px-1.5 py-0.5 rounded font-bold"
                                                :class="modalRoleBadgeClass(adv.is_leader || adv.team_role === 'leader', adv.is_junior_dealer)"
                                            >
                                                {{ modalRoleLabel(adv.is_leader || adv.team_role === 'leader', adv.is_junior_dealer) }}
                                            </span>
                                            <span
                                                class="inline-flex items-center px-2 py-0.5 rounded-full font-bold ring-1 ring-inset"
                                                :class="handlingModeBadgeClass(adv.handling_mode)"
                                            >
                                                {{ formatHandlingLabel(adv.handling_mode) }}
                                            </span>
                                            <span
                                                class="px-1.5 py-0.5 rounded font-bold"
                                                :class="cogsTierBadgeClass(adv.cogs_tier)"
                                            >
                                                {{ cogsTierLabel(adv.cogs_tier) }}
                                            </span>
                                            <span class="px-1.5 py-0.5 rounded bg-slate-200/70 text-slate-700 font-bold">
                                                {{ adv.cs_details?.length || 0 }} CS
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-right shrink-0">
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-extrabold ring-1 ring-inset"
                                        :class="roasBadgeClass(adv.roas)"
                                    >
                                        ROAS {{ adv.roas }}x
                                    </span>
                                    <div class="text-[11px] font-semibold mt-1" :class="(adv.return_rate || 0) > 5 ? 'text-rose-600' : 'text-slate-500'">
                                        Retur: {{ adv.return_rate || 0 }}%
                                    </div>
                                </div>
                            </div>

                            <!-- Card Body: 4 Recessed Individual Metric Tiles -->
                            <div class="om-card-body">
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                    <div class="om-card-tile">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Order &amp; Chat</div>
                                        <div class="text-xs font-extrabold text-slate-900 mt-1">{{ adv.total_orders }} Order</div>
                                        <div class="text-[11px] text-indigo-600 font-semibold mt-0.5">{{ formatBox(adv.total_box) }} Box &bull; {{ adv.total_chats }} Chat</div>
                                    </div>
                                    <div class="om-card-tile">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Omset</div>
                                        <div class="text-xs font-extrabold font-mono text-slate-900 mt-1">{{ formatCurrency(adv.gross_revenue) }}</div>
                                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">GP: {{ formatCurrency(adv.gross_profit) }}</div>
                                    </div>
                                    <div class="om-card-tile">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Spend (+PPN)</div>
                                        <div class="text-xs font-extrabold font-mono text-amber-700 mt-1">{{ formatCurrency(adv.ad_spend) }}</div>
                                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">CPL: {{ formatCurrency(adv.cpl) }}</div>
                                    </div>
                                    <div
                                        class="rounded-xl border p-3"
                                        :class="adv.is_profitable ? 'bg-emerald-50/70 border-emerald-200' : 'bg-rose-50/70 border-rose-200'"
                                    >
                                        <div class="text-[10px] font-bold uppercase tracking-wider" :class="adv.is_profitable ? 'text-emerald-700' : 'text-rose-700'">Net Untung</div>
                                        <div class="text-xs font-black font-mono mt-1" :class="adv.is_profitable ? 'text-emerald-700' : 'text-rose-700'">
                                            {{ formatCurrency(adv.net_profit) }}
                                        </div>
                                        <div class="text-[10px] font-semibold mt-0.5" :class="adv.is_profitable ? 'text-emerald-600' : 'text-rose-600'">
                                            {{ adv.is_profitable ? 'Profit' : 'Defisit' }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Card Footer -->
                            <div class="om-card-footer">
                                <span class="text-xs text-slate-500">
                                    Closing Rate: <strong class="text-slate-800">{{ adv.closing_rate ?? 0 }}%</strong>
                                    &bull; <strong class="text-indigo-700">{{ adv.cs_details?.length || 0 }} CS Penangan</strong>
                                </span>
                                <button
                                    @click="openAdvDetail(adv)"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-bold text-indigo-700 bg-white hover:bg-indigo-600 hover:text-white border border-indigo-200 transition cursor-pointer shrink-0 shadow-2xs"
                                >
                                    <Eye class="w-3.5 h-3.5" />
                                    <span>Detail</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-else class="text-center py-10 text-sm text-slate-400 bg-white rounded-xl border border-slate-200">
                        Belum ada data advertiser pada periode ini.
                    </div>
                </div>

                <!-- Opsional: Tampilan Tabel Advertiser -->
                <div v-else class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">Rank &amp; Pengiklan</th>
                                <th class="px-4 py-3.5">Order &amp; Chat</th>
                                <th class="px-4 py-3.5 text-right">Omset &amp; Spend (+PPN)</th>
                                <th class="px-4 py-3.5 text-center">ROAS &amp; Retur</th>
                                <th class="px-4 py-3.5 text-right">Gross Profit</th>
                                <th class="px-4 py-3.5 text-right">Net Untung/Buntung</th>
                                <th class="px-4 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(adv, idx) in visibleAdvertisers" :key="adv.user_id">
                                <td class="px-4 py-3.5">
                                    <div class="flex items-center gap-2.5">
                                        <span
                                            class="h-7 w-7 rounded-full flex items-center justify-center font-bold text-xs shrink-0"
                                            :class="idx === 0 && advPage === 1 ? 'bg-amber-100 text-amber-800 ring-1 ring-amber-300' : 'bg-slate-200/80 text-slate-700'"
                                        >
                                            #{{ (advPage - 1) * advPerPage + idx + 1 }}
                                        </span>
                                        <div>
                                            <div class="font-bold text-slate-900 flex items-center gap-1.5">
                                                <span>{{ adv.name }}</span>
                                                <span
                                                    v-if="adv.is_leader || adv.team_role === 'leader'"
                                                    class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-extrabold uppercase"
                                                >
                                                    <Crown class="w-2.5 h-2.5" />
                                                    <span>Ketua Tim</span>
                                                </span>
                                            </div>
                                            <div class="mt-1 flex flex-wrap items-center gap-1 text-[10px]">
                                                <span
                                                    v-if="!adv.is_leader && adv.team_role !== 'leader'"
                                                    class="px-1.5 py-0.5 rounded font-bold"
                                                    :class="modalRoleBadgeClass(adv.is_leader || adv.team_role === 'leader', adv.is_junior_dealer)"
                                                >
                                                    {{ modalRoleLabel(adv.is_leader || adv.team_role === 'leader', adv.is_junior_dealer) }}
                                                </span>
                                                <span
                                                    class="inline-flex items-center px-2 py-0.5 rounded-full font-bold ring-1 ring-inset"
                                                    :class="handlingModeBadgeClass(adv.handling_mode)"
                                                >
                                                    {{ formatHandlingLabel(adv.handling_mode) }}
                                                </span>
                                                <span
                                                    class="px-1.5 py-0.5 rounded font-bold"
                                                    :class="cogsTierBadgeClass(adv.cogs_tier)"
                                                >
                                                    {{ cogsTierLabel(adv.cogs_tier) }}
                                                </span>
                                                <span class="px-1.5 py-0.5 rounded bg-slate-200/70 text-slate-700 font-bold">
                                                    {{ adv.cs_details?.length || 0 }} CS
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ adv.total_orders }} Order <span class="text-indigo-600">({{ formatBox(adv.total_box) }} Box)</span></div>
                                    <div class="text-xs text-sky-700 mt-0.5">
                                        {{ adv.total_chats }} Chat &bull; <span class="font-mono text-slate-500">CPL {{ formatCurrency(adv.cpl) }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatCurrency(adv.gross_revenue) }}</div>
                                    <div class="text-xs text-slate-500 mt-0.5">
                                        Spend: <span class="font-semibold text-amber-700">{{ formatCurrency(adv.ad_spend) }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-extrabold ring-1 ring-inset"
                                        :class="roasBadgeClass(adv.roas)"
                                    >
                                        ROAS {{ adv.roas }}x
                                    </span>
                                    <div class="text-xs font-semibold mt-1" :class="(adv.return_rate || 0) > 5 ? 'text-rose-600' : 'text-slate-500'">
                                        Retur: {{ adv.return_rate || 0 }}%
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono font-semibold text-slate-900 whitespace-nowrap">
                                    {{ formatCurrency(adv.gross_profit) }}
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center px-3 py-1 rounded-full text-xs font-black ring-1 ring-inset shadow-2xs"
                                        :class="adv.is_profitable ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/30' : 'bg-rose-50 text-rose-700 ring-rose-600/30'"
                                    >
                                        {{ formatCurrency(adv.net_profit) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <button
                                        @click="openAdvDetail(adv)"
                                        type="button"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-600 hover:text-white border border-indigo-200/80 transition cursor-pointer"
                                    >
                                        <Eye class="w-3.5 h-3.5" />
                                        <span>Detail</span>
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!advertisers || advertisers.length === 0">
                                <td colspan="7" class="text-center py-10 text-slate-400">
                                    Belum ada data advertiser pada periode ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    v-if="(advertisers?.length || 0) > 0"
                    mode="client"
                    :from="advFrom"
                    :to="advTo"
                    :total="advertisers?.length || 0"
                    :per-page="advPerPage"
                    :current-page="advPage"
                    :total-pages="advTotalPages"
                    item-label="pengiklan"
                    @update:current-page="advPage = $event"
                    @update:per-page="advPerPage = $event"
                />
            </div>

            <!-- 4. Ringkasan Performa Agregat Tim (Default Card + Toggle Tabel & Tombol Detail) -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-emerald-600">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-emerald-100/80 text-emerald-700 shrink-0">
                            <Users class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Ringkasan Agregat Tim Operasional
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">Perbandingan performa total per tim ({{ comparison?.length || 0 }} Tim)</p>
                        </div>
                    </div>
                    <ViewModeToggle v-model="teamViewMode" />
                </div>

                <!-- Default: Tampilan Kartu Tim -->
                <div v-if="teamViewMode === 'card'" class="p-5 sm:p-6 bg-slate-200/45">
                    <div v-if="paginatedComparison.length > 0" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
                        <div
                            v-for="(team, idx) in paginatedComparison"
                            :key="team.team_id"
                            class="om-card"
                        >
                            <div
                                class="h-1.5 w-full"
                                :class="idx === 0 && teamPage === 1
                                    ? 'bg-gradient-to-r from-indigo-500 to-violet-500'
                                    : (team.is_profitable ? 'bg-emerald-500' : 'bg-rose-500')"
                            ></div>

                            <div class="om-card-header">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="h-8 w-8 rounded-xl bg-indigo-100 text-indigo-800 ring-1 ring-indigo-200 flex items-center justify-center font-black text-xs shrink-0">
                                        #{{ (teamPage - 1) * teamPerPage + idx + 1 }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-extrabold text-sm text-slate-900 truncate">{{ team.team_name }}</div>
                                        <div class="text-xs text-slate-500 truncate">Leader: {{ team.leader_name }} ({{ team.team_code }})</div>
                                    </div>
                                </div>

                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-black font-mono ring-1 ring-inset shrink-0"
                                    :class="team.is_profitable
                                        ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/30'
                                        : 'bg-rose-50 text-rose-700 ring-rose-600/30'"
                                >
                                    {{ formatCurrency(team.net_profit_after_ads) }}
                                </span>
                            </div>

                            <div class="om-card-body">
                                <div class="grid grid-cols-2 gap-2.5">
                                    <div class="om-card-tile">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Order &amp; Box</div>
                                        <div class="text-xs font-extrabold text-slate-900 mt-1">{{ team.total_orders }} Order</div>
                                        <div class="text-[11px] font-bold text-indigo-600 mt-0.5">{{ formatBox(team.total_box) }} Box</div>
                                    </div>
                                    <div class="om-card-tile">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">ROAS &amp; Retur</div>
                                        <div class="text-xs font-extrabold text-indigo-600 mt-1">{{ team.roas }}x ROAS</div>
                                        <div class="text-[11px] font-semibold mt-0.5" :class="team.return_rate > 5 ? 'text-rose-600' : 'text-slate-500'">
                                            Retur: {{ team.return_rate }}%
                                        </div>
                                    </div>
                                    <div class="om-card-tile">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Omset</div>
                                        <div class="text-xs font-extrabold font-mono text-slate-900 mt-1">{{ formatCurrency(team.gross_revenue) }}</div>
                                    </div>
                                    <div class="om-card-tile">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Spend Iklan</div>
                                        <div class="text-xs font-bold font-mono text-amber-700 mt-1">{{ formatCurrency(team.ad_spend_total) }}</div>
                                    </div>
                                </div>
                            </div>

                            <div class="om-card-footer text-xs">
                                <div>
                                    <span class="text-slate-500 font-medium">Gross Profit: </span>
                                    <span class="font-mono font-bold text-slate-900">{{ formatCurrency(team.gross_profit) }}</span>
                                </div>
                                <button
                                    @click="openTeamDetail(team)"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-indigo-700 bg-white hover:bg-indigo-600 hover:text-white border border-indigo-200 transition cursor-pointer shrink-0 shadow-2xs"
                                >
                                    <Eye class="w-3.5 h-3.5" />
                                    <span>Detail</span>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div v-else class="text-center py-12 text-sm text-slate-400 bg-white rounded-xl border border-slate-200">
                        Belum ada data untuk periode ini.
                    </div>
                </div>

                <!-- Opsional: Tampilan Tabel Tim -->
                <div v-else class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">Tim &amp; Ketua Tim</th>
                                <th class="px-4 py-3.5 text-center">Order &amp; Box</th>
                                <th class="px-4 py-3.5 text-right">Omset</th>
                                <th class="px-4 py-3.5 text-right">Spend Iklan</th>
                                <th class="px-4 py-3.5 text-center">ROAS &amp; Retur</th>
                                <th class="px-4 py-3.5 text-right">Gross Profit</th>
                                <th class="px-4 py-3.5 text-right">Net Untung/Buntung</th>
                                <th class="px-4 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(team, idx) in paginatedComparison" :key="team.team_id">
                                <td class="px-4 py-3.5">
                                    <div class="flex items-center gap-2.5">
                                        <span class="h-7 w-7 rounded-full bg-indigo-100 flex items-center justify-center font-bold text-indigo-700 text-xs shrink-0">
                                            #{{ (teamPage - 1) * teamPerPage + idx + 1 }}
                                        </span>
                                        <div>
                                            <div class="font-bold text-slate-900">{{ team.team_name }}</div>
                                            <div class="text-xs text-slate-500">Leader: {{ team.leader_name }} ({{ team.team_code }})</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ team.total_orders }} Order</div>
                                    <div class="text-xs font-bold text-indigo-600">{{ formatBox(team.total_box) }} Box</div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-semibold text-slate-900 font-mono whitespace-nowrap">{{ formatCurrency(team.gross_revenue) }}</td>
                                <td class="px-4 py-3.5 text-right text-slate-700 font-mono whitespace-nowrap">{{ formatCurrency(team.ad_spend_total) }}</td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="font-bold text-indigo-600">{{ team.roas }}x ROAS</div>
                                    <div class="text-xs font-semibold" :class="team.return_rate > 5 ? 'text-rose-600' : 'text-slate-500'">
                                        Retur: {{ team.return_rate }}%
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-semibold text-slate-900 font-mono whitespace-nowrap">{{ formatCurrency(team.gross_profit) }}</td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-black ring-1 ring-inset shadow-2xs"
                                        :class="team.is_profitable
                                            ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/30'
                                            : 'bg-rose-50 text-rose-700 ring-rose-600/30'"
                                    >
                                        {{ formatCurrency(team.net_profit_after_ads) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <button
                                        @click="openTeamDetail(team)"
                                        type="button"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-600 hover:text-white border border-indigo-200/80 transition cursor-pointer"
                                    >
                                        <Eye class="w-3.5 h-3.5" />
                                        <span>Detail</span>
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="paginatedComparison.length === 0">
                                <td colspan="8" class="text-center py-12 text-slate-400">
                                    Belum ada data untuk periode ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="client"
                    :from="teamFrom"
                    :to="teamTo"
                    :total="comparison?.length || 0"
                    :per-page="teamPerPage"
                    :current-page="teamPage"
                    :total-pages="teamTotalPages"
                    item-label="tim"
                    @update:current-page="teamPage = $event"
                    @update:per-page="teamPerPage = $event"
                />
            </div>
        </div>

        <!-- Modal Detail Advertiser & Rincian CS Penangan -->
        <div
            v-if="selectedAdvDetail"
            @click.self="closeAdvDetail"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/65 backdrop-blur-xs p-3 sm:p-5"
        >
            <div class="bg-white w-full max-w-5xl max-h-[90vh] flex flex-col rounded-2xl border border-slate-200 shadow-2xl overflow-hidden">
                <!-- Executive Header -->
                <div class="px-6 py-5 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white flex items-start justify-between gap-4 shrink-0">
                    <div class="flex items-start gap-3.5 min-w-0">
                        <div class="h-11 w-11 rounded-2xl bg-indigo-500/20 border border-indigo-400/30 text-indigo-100 flex items-center justify-center font-black text-base shrink-0">
                            {{ (selectedAdvDetail.name || 'A').charAt(0).toUpperCase() }}
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-base sm:text-lg font-extrabold text-white tracking-tight">
                                    {{ selectedAdvDetail.name }}
                                </h3>
                                <span
                                    v-if="selectedAdvDetail.is_leader || selectedAdvDetail.team_role === 'leader'"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-400/20 text-amber-200 ring-1 ring-amber-400/30 text-[10px] font-extrabold uppercase"
                                >
                                    <Crown class="w-3 h-3" />
                                    <span>Ketua Tim</span>
                                </span>
                                <span
                                    v-else
                                    class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold"
                                    :class="selectedAdvDetail.is_junior_dealer ? 'bg-emerald-400/20 text-emerald-200 ring-1 ring-emerald-400/30' : 'bg-white/15 text-slate-100'"
                                >
                                    {{ modalRoleLabel(false, selectedAdvDetail.is_junior_dealer) }}
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full bg-white/10 text-slate-100 text-[10px] font-bold">
                                    {{ formatHandlingLabel(selectedAdvDetail.handling_mode) }}
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full bg-indigo-500/25 text-indigo-100 ring-1 ring-indigo-400/30 text-[10px] font-bold">
                                    {{ cogsTierLabel(selectedAdvDetail.cogs_tier) }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-300 mt-1.5">
                                Periode <span class="font-semibold text-white">{{ startDate }}</span> s/d <span class="font-semibold text-white">{{ endDate }}</span>
                                &bull; Ringkasan performa iklan &amp; kontribusi {{ selectedAdvDetail.cs_details?.length || 0 }} CS penangan
                            </p>
                        </div>
                    </div>

                    <button
                        @click="closeAdvDetail"
                        type="button"
                        title="Tutup (Esc)"
                        class="p-1.5 rounded-xl text-slate-300 hover:text-white hover:bg-white/10 transition cursor-pointer shrink-0"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <!-- Scrollable Content -->
                <div class="p-6 space-y-5 overflow-y-auto flex-1 bg-slate-50/60">
                    <!-- 3 Hero KPI Cards -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <!-- Omset & Volume -->
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Omset &amp; Volume Closing</span>
                                <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600">
                                    <ShoppingBag class="w-4 h-4" />
                                </div>
                            </div>
                            <div class="text-xl font-black font-mono text-slate-900">
                                {{ formatCurrency(selectedAdvDetail.gross_revenue) }}
                            </div>
                            <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100 text-xs">
                                <div>
                                    <div class="text-[10px] text-slate-400 font-semibold uppercase">Total Closing</div>
                                    <div class="font-bold text-slate-800 mt-0.5">
                                        {{ selectedAdvDetail.total_orders }} Order
                                        <span class="text-indigo-600">({{ formatBox(selectedAdvDetail.total_box) }} Box)</span>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-[10px] text-slate-400 font-semibold uppercase">Rata-rata / Order</div>
                                    <div class="font-mono font-bold text-slate-800 mt-0.5">
                                        {{ formatCurrency(calcAvgPerOrder(selectedAdvDetail.gross_revenue, selectedAdvDetail.total_orders)) }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Iklan & Leads -->
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Efisiensi Iklan &amp; Leads</span>
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-extrabold ring-1 ring-inset"
                                    :class="roasBadgeClass(selectedAdvDetail.roas)"
                                >
                                    ROAS {{ selectedAdvDetail.roas }}x
                                </span>
                            </div>
                            <div class="flex items-baseline justify-between gap-2">
                                <div class="text-xl font-black font-mono text-amber-700">
                                    {{ formatCurrency(selectedAdvDetail.ad_spend) }}
                                </div>
                                <span class="text-[11px] font-semibold text-sky-700">
                                    {{ selectedAdvDetail.total_chats }} Chat
                                </span>
                            </div>
                            <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100 text-xs">
                                <div>
                                    <div class="text-[10px] text-slate-400 font-semibold uppercase">Dasar + PPN</div>
                                    <div class="font-mono text-[11px] font-semibold text-slate-700 mt-0.5">
                                        {{ formatCurrency(selectedAdvDetail.ad_spend_before_tax || 0) }} + {{ formatCurrency(selectedAdvDetail.ad_tax_amount || 0) }}
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-[10px] text-slate-400 font-semibold uppercase">CPL &amp; Closing Rate</div>
                                    <div class="font-mono text-[11px] font-bold text-slate-800 mt-0.5">
                                        {{ formatCurrency(selectedAdvDetail.cpl) }} &bull; {{ selectedAdvDetail.closing_rate ?? 0 }}%
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Profitabilitas Bersih -->
                        <div
                            class="rounded-2xl border p-4 shadow-2xs space-y-3"
                            :class="selectedAdvDetail.is_profitable
                                ? 'border-emerald-200 bg-gradient-to-br from-white to-emerald-50/60'
                                : 'border-rose-200 bg-gradient-to-br from-white to-rose-50/60'"
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Net Untung / Buntung</span>
                                <span
                                    class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase"
                                    :class="selectedAdvDetail.is_profitable ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'"
                                >
                                    {{ selectedAdvDetail.is_profitable ? 'Profit Positif' : 'Defisit' }}
                                </span>
                            </div>
                            <div
                                class="text-xl font-black font-mono"
                                :class="selectedAdvDetail.is_profitable ? 'text-emerald-700' : 'text-rose-700'"
                            >
                                {{ formatCurrency(selectedAdvDetail.net_profit) }}
                            </div>
                            <div class="grid grid-cols-2 gap-2 pt-2 border-t text-xs" :class="selectedAdvDetail.is_profitable ? 'border-emerald-100' : 'border-rose-100'">
                                <div>
                                    <div class="text-[10px] text-slate-500 font-semibold uppercase">Gross Profit</div>
                                    <div class="font-mono font-bold text-slate-800 mt-0.5">{{ formatCurrency(selectedAdvDetail.gross_profit) }}</div>
                                </div>
                                <div class="text-right">
                                    <div class="text-[10px] text-slate-500 font-semibold uppercase">Margin &amp; Retur</div>
                                    <div class="font-mono font-bold mt-0.5">
                                        <span :class="selectedAdvDetail.is_profitable ? 'text-emerald-700' : 'text-rose-700'">
                                            {{ calcRatioPercent(selectedAdvDetail.net_profit, selectedAdvDetail.gross_revenue) }}%
                                        </span>
                                        <span class="text-slate-400 mx-1">&bull;</span>
                                        <span :class="(selectedAdvDetail.return_rate || 0) > 5 ? 'text-rose-600' : 'text-slate-600'">
                                            {{ selectedAdvDetail.return_rate || 0 }}% retur
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Visual Proporsi Spend & Profit terhadap Omset -->
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="font-bold text-slate-800">Rasio Efisiensi terhadap Omset Penjualan</span>
                            <div class="flex flex-wrap items-center gap-4 text-[11px] font-semibold">
                                <span class="inline-flex items-center gap-1.5 text-amber-700">
                                    <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                                    Spend Iklan: {{ calcRatioPercent(selectedAdvDetail.ad_spend, selectedAdvDetail.gross_revenue) }}%
                                </span>
                                <span class="inline-flex items-center gap-1.5" :class="selectedAdvDetail.is_profitable ? 'text-emerald-700' : 'text-rose-700'">
                                    <span class="w-2.5 h-2.5 rounded-full" :class="selectedAdvDetail.is_profitable ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                                    Net Profit: {{ calcRatioPercent(selectedAdvDetail.net_profit, selectedAdvDetail.gross_revenue) }}%
                                </span>
                                <span class="inline-flex items-center gap-1.5 text-slate-600">
                                    <span class="w-2.5 h-2.5 rounded-full bg-slate-300"></span>
                                    Retur: {{ selectedAdvDetail.return_orders || 0 }} dari {{ selectedAdvDetail.total_orders }} order
                                </span>
                            </div>
                        </div>
                        <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden flex">
                            <div
                                class="h-full bg-amber-500 transition-all duration-300"
                                :style="{ width: Math.min(100, Math.max(0, calcRatioPercent(selectedAdvDetail.ad_spend, selectedAdvDetail.gross_revenue))) + '%' }"
                            ></div>
                            <div
                                v-if="selectedAdvDetail.net_profit > 0"
                                class="h-full bg-emerald-500 transition-all duration-300"
                                :style="{ width: Math.min(100, Math.max(0, calcRatioPercent(selectedAdvDetail.net_profit, selectedAdvDetail.gross_revenue))) + '%' }"
                            ></div>
                        </div>
                    </div>

                    <!-- Tabel Seluruh CS Penangan -->
                    <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-2xs">
                        <div class="px-5 py-3.5 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <Users class="w-4 h-4 text-indigo-600" />
                                <span class="text-xs font-bold text-slate-800 uppercase tracking-wide">
                                    Rincian Kontribusi CS Penangan ({{ selectedAdvDetail.cs_details?.length || 0 }} CS)
                                </span>
                            </div>
                            <span class="text-[11px] text-slate-500 font-medium">Porsi omset &amp; profit kotor per CS</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="om-table">
                                <thead>
                                    <tr>
                                        <th class="px-4 py-3">Nama CS</th>
                                        <th class="px-4 py-3 text-center">Order &amp; Box</th>
                                        <th class="px-4 py-3 text-center">Retur</th>
                                        <th class="px-4 py-3 text-right">Omset &amp; Gross Profit</th>
                                        <th class="px-4 py-3 text-center">Margin</th>
                                        <th class="px-4 py-3 w-44">Porsi Omset</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="cs in (selectedAdvDetail.cs_details || [])"
                                        :key="cs.cs_user_id"
                                    >
                                        <td class="px-4 py-3.5">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-bold text-slate-900">{{ cs.name }}</span>
                                                <span class="text-[11px] font-mono text-slate-400">({{ cs.cs_code }})</span>
                                                <span v-if="cs.is_self_cs" class="px-1.5 py-0.5 rounded bg-purple-100 text-purple-800 text-[10px] font-bold">
                                                    Adv + CS Mandiri
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                            <div class="font-bold text-slate-900">{{ cs.total_orders }} Order</div>
                                            <div class="text-xs font-bold text-indigo-600">{{ formatBox(cs.total_box) }} Box</div>
                                        </td>
                                        <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                            <span
                                                class="px-2 py-0.5 rounded-full text-xs font-bold"
                                                :class="cs.return_orders > 0 ? 'bg-rose-50 text-rose-700' : 'text-slate-400'"
                                            >
                                                {{ cs.return_orders }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                            <div class="font-bold text-slate-900">{{ formatCurrency(cs.gross_revenue) }}</div>
                                            <div class="text-xs font-bold text-emerald-600 mt-0.5">GP {{ formatCurrency(cs.gross_profit) }}</div>
                                        </td>
                                        <td class="px-4 py-3.5 text-center font-mono font-bold text-emerald-700 whitespace-nowrap">
                                            {{ cs.product_margin_percent }}%
                                        </td>
                                        <td class="px-4 py-3.5">
                                            <div class="flex items-center gap-2">
                                                <div class="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden">
                                                    <div
                                                        class="h-full rounded-full bg-indigo-600 transition-all duration-300"
                                                        :style="{ width: Math.min(100, Math.max(0, cs.share_percent || 0)) + '%' }"
                                                    ></div>
                                                </div>
                                                <span class="w-12 text-right font-mono text-xs font-bold text-indigo-700">
                                                    {{ cs.share_percent }}%
                                                </span>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!selectedAdvDetail.cs_details || selectedAdvDetail.cs_details.length === 0">
                                        <td colspan="6" class="px-4 py-8 text-center text-slate-400">
                                            Belum ada order closing CS untuk advertiser ini pada periode filter.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Pinned Footer -->
                <div class="px-6 py-4 bg-white border-t border-slate-200 flex flex-wrap items-center justify-between gap-3 shrink-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="route('orders.index', { advertiser_id: selectedAdvDetail.user_id, start_date: startDate, end_date: endDate })"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 transition shadow-xs"
                        >
                            <ExternalLink class="w-3.5 h-3.5" />
                            <span>Lihat Daftar Order Pengiklan Ini</span>
                        </Link>
                        <Link
                            :href="route('performance.members', { start_date: startDate, end_date: endDate })"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-50 border border-slate-200 hover:bg-slate-100 transition"
                        >
                            <Users class="w-3.5 h-3.5" />
                            <span>Buka Scorecard CS</span>
                        </Link>
                    </div>
                    <button
                        @click="closeAdvDetail"
                        type="button"
                        class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-100 transition cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Detail Tim Operasional -->
        <div
            v-if="selectedTeamDetail"
            @click.self="closeTeamDetail"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/65 backdrop-blur-xs p-3 sm:p-5"
        >
            <div class="bg-white w-full max-w-3xl max-h-[90vh] flex flex-col rounded-2xl border border-slate-200 shadow-2xl overflow-hidden">
                <!-- Executive Header -->
                <div class="px-6 py-5 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white flex items-start justify-between gap-4 shrink-0">
                    <div class="flex items-start gap-3.5 min-w-0">
                        <div class="h-11 w-11 rounded-2xl bg-indigo-500/20 border border-indigo-400/30 text-indigo-100 flex items-center justify-center font-black text-base shrink-0">
                            {{ (selectedTeamDetail.team_name || 'T').charAt(0).toUpperCase() }}
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-base sm:text-lg font-extrabold text-white tracking-tight">
                                    {{ selectedTeamDetail.team_name }}
                                </h3>
                                <span class="px-2.5 py-0.5 rounded-full bg-white/10 text-slate-100 text-[10px] font-mono font-bold">
                                    {{ selectedTeamDetail.team_code }}
                                </span>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-400/20 text-amber-200 ring-1 ring-amber-400/30 text-[10px] font-extrabold">
                                    <Crown class="w-3 h-3" />
                                    <span>Leader: {{ selectedTeamDetail.leader_name }}</span>
                                </span>
                            </div>
                            <p class="text-xs text-slate-300 mt-1.5">
                                Periode <span class="font-semibold text-white">{{ startDate }}</span> s/d <span class="font-semibold text-white">{{ endDate }}</span>
                                &bull; Ringkasan agregat performa tim operasional
                            </p>
                        </div>
                    </div>

                    <button
                        @click="closeTeamDetail"
                        type="button"
                        title="Tutup (Esc)"
                        class="p-1.5 rounded-xl text-slate-300 hover:text-white hover:bg-white/10 transition cursor-pointer shrink-0"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <!-- Scrollable Content -->
                <div class="p-6 space-y-5 overflow-y-auto flex-1 bg-slate-50/60">
                    <!-- 3 Hero Cards -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Omset Tim</span>
                                <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600">
                                    <ShoppingBag class="w-4 h-4" />
                                </div>
                            </div>
                            <div class="text-xl font-black font-mono text-slate-900">{{ formatCurrency(selectedTeamDetail.gross_revenue) }}</div>
                            <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                                <span class="font-bold text-slate-700">{{ selectedTeamDetail.total_orders }} Order ({{ formatBox(selectedTeamDetail.total_box) }} Box)</span>
                                <span class="font-mono text-slate-500">{{ formatCurrency(calcAvgPerOrder(selectedTeamDetail.gross_revenue, selectedTeamDetail.total_orders)) }}/ord</span>
                            </div>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Spend Iklan &amp; ROAS</span>
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-extrabold ring-1 ring-inset"
                                    :class="roasBadgeClass(selectedTeamDetail.roas)"
                                >
                                    ROAS {{ selectedTeamDetail.roas }}x
                                </span>
                            </div>
                            <div class="text-xl font-black font-mono text-amber-700">{{ formatCurrency(selectedTeamDetail.ad_spend_total) }}</div>
                            <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                                <span class="text-slate-500">Avg CPL</span>
                                <span class="font-mono font-bold text-slate-800">{{ formatCurrency(selectedTeamDetail.cpl || 0) }}</span>
                            </div>
                        </div>

                        <div
                            class="rounded-2xl border p-4 shadow-2xs space-y-2.5"
                            :class="selectedTeamDetail.is_profitable
                                ? 'border-emerald-200 bg-gradient-to-br from-white to-emerald-50/60'
                                : 'border-rose-200 bg-gradient-to-br from-white to-rose-50/60'"
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Net Untung / Buntung</span>
                                <div class="p-2 rounded-xl" :class="selectedTeamDetail.is_profitable ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'">
                                    <TrendingUp class="w-4 h-4" />
                                </div>
                            </div>
                            <div class="text-xl font-black font-mono" :class="selectedTeamDetail.is_profitable ? 'text-emerald-700' : 'text-rose-700'">
                                {{ formatCurrency(selectedTeamDetail.net_profit_after_ads) }}
                            </div>
                            <div class="pt-2 border-t flex items-center justify-between text-xs" :class="selectedTeamDetail.is_profitable ? 'border-emerald-100' : 'border-rose-100'">
                                <span class="text-slate-600">GP: <strong class="font-mono">{{ formatCurrency(selectedTeamDetail.gross_profit) }}</strong></span>
                                <span class="font-bold" :class="selectedTeamDetail.return_rate > 5 ? 'text-rose-600' : 'text-slate-600'">
                                    Retur {{ selectedTeamDetail.return_rate }}%
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Efisiensi & Kesehatan Tim -->
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="font-bold text-slate-800">Rasio Efisiensi &amp; Kesehatan Tim</span>
                            <div class="flex flex-wrap items-center gap-4 text-[11px] font-semibold">
                                <span class="text-amber-700">
                                    Porsi Spend: {{ calcRatioPercent(selectedTeamDetail.ad_spend_total, selectedTeamDetail.gross_revenue) }}%
                                </span>
                                <span :class="selectedTeamDetail.is_profitable ? 'text-emerald-700' : 'text-rose-700'">
                                    Net Margin: {{ calcRatioPercent(selectedTeamDetail.net_profit_after_ads, selectedTeamDetail.gross_revenue) }}%
                                </span>
                                <span :class="selectedTeamDetail.return_rate > 5 ? 'text-rose-600' : 'text-emerald-700'">
                                    Status Retur: {{ selectedTeamDetail.return_rate > 5 ? 'Perlu Evaluasi (> 5%)' : 'Sehat (<= 5%)' }}
                                </span>
                            </div>
                        </div>
                        <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden flex">
                            <div
                                class="h-full bg-amber-500 transition-all duration-300"
                                :style="{ width: Math.min(100, Math.max(0, calcRatioPercent(selectedTeamDetail.ad_spend_total, selectedTeamDetail.gross_revenue))) + '%' }"
                            ></div>
                            <div
                                v-if="selectedTeamDetail.net_profit_after_ads > 0"
                                class="h-full bg-emerald-500 transition-all duration-300"
                                :style="{ width: Math.min(100, Math.max(0, calcRatioPercent(selectedTeamDetail.net_profit_after_ads, selectedTeamDetail.gross_revenue))) + '%' }"
                            ></div>
                        </div>
                    </div>
                </div>

                <!-- Pinned Footer -->
                <div class="px-6 py-4 bg-white border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 shrink-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="route('performance.members', { team_id: selectedTeamDetail.team_id, start_date: startDate, end_date: endDate })"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 transition shadow-xs"
                        >
                            <ExternalLink class="w-3.5 h-3.5" />
                            <span>Scorecard CS Tim Ini</span>
                        </Link>
                        <Link
                            :href="route('teams.show', selectedTeamDetail.team_id)"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-50 border border-slate-200 hover:bg-slate-100 transition"
                        >
                            <Users class="w-3.5 h-3.5" />
                            <span>Kelola Anggota Tim</span>
                        </Link>
                    </div>
                    <button
                        @click="closeTeamDetail"
                        type="button"
                        class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-100 transition cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
