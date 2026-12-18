<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { Users, ShoppingBag, TrendingUp, Award, AlertTriangle, ArrowLeft, BarChart3, PieChart, Megaphone } from 'lucide-vue-next';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ViewModeToggle from '@/Components/ViewModeToggle.vue';
import ChartModeToggle from '@/Components/ChartModeToggle.vue';
import InteractiveChart from '@/Components/InteractiveChart.vue';
import BoxStatusPills from '@/Components/BoxStatusPills.vue';
import { formatBox, formatPv } from '@/utils/number';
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
const csViewMode = ref<'card' | 'table'>('card');
const pvLeaderboardTab = ref<'cs' | 'adv'>('cs');
const expandedPvSellerKey = ref<string | null>(null);
const expandedCsCards = ref<Record<number, boolean>>({});

function toggleCsCardDetails(userId: number) {
    expandedCsCards.value[userId] = !expandedCsCards.value[userId];
}

function togglePvSellerProducts(key: string) {
    expandedPvSellerKey.value = expandedPvSellerKey.value === key ? null : key;
}

const props = defineProps<{
    scorecard: any[];
    advertiserScorecard?: any[];
    summary: {
        totalOrders: number;
        totalBox: number;
        allBox?: number;
        deliveredBox?: number;
        inProcessBox?: number;
        returnBox?: number;
        totalPv?: number;
        deliveredPv?: number;
        inProcessPv?: number;
        returnPv?: number;
        totalRevenue: number;
        totalProfit: number;
        totalAdSpend?: number;
        totalNetProfitAfterAds?: number;
        totalReturn: number;
        avgReturnRate: number;
        avgReturnBoxRate?: number;
        totalIncomingChats?: number;
        totalFollowupChats?: number;
        avgCsClosingRate?: number;
        avgBoxClosingRate?: number;
        closingBreakdown: Record<string, number>;
        closingBoxBreakdown?: Record<string, number>;
        fuComplianceTotals?: Record<string, number>;
        totalCsCount: number;
        totalAdvCount?: number;
    };
    chartData: {
        csNames: string[];
        orders: number[];
        boxes?: number[];
        profits: number[];
        closing_O: number[];
        closing_F: number[];
        closing_R: number[];
        closing_box_O?: number[];
        closing_box_F?: number[];
        closing_box_R?: number[];
        advNames?: string[];
        advSpend?: number[];
        advRevenue?: number[];
        advNetProfit?: number[];
        advBoxes?: number[];
    };
    teams: any[];
    filters: {
        team_id: any;
        start_date: string;
        end_date: string;
    };
}>();

const startDate = ref(props.filters.start_date);
const endDate = ref(props.filters.end_date);
const selectedTeamId = ref(props.filters.team_id || '');

// Client-side pagination (default 20, options 20 / 50 / 100) for CS & Advertiser tables
const csPerPage = ref<number>(20);
const csPage = ref<number>(1);
const paginatedScorecard = computed(() => {
    const start = (csPage.value - 1) * csPerPage.value;
    return (props.scorecard || []).slice(start, start + csPerPage.value);
});
const csTotalPages = computed(() => Math.max(1, Math.ceil((props.scorecard?.length || 0) / csPerPage.value)));
const csFrom = computed(() => (props.scorecard?.length ? (csPage.value - 1) * csPerPage.value + 1 : 0));
const csTo = computed(() => Math.min(csPage.value * csPerPage.value, props.scorecard?.length || 0));

const advPerPage = ref<number>(20);
const advPage = ref<number>(1);
const paginatedAdvertiserScorecard = computed(() => {
    const list = props.advertiserScorecard || [];
    const start = (advPage.value - 1) * advPerPage.value;
    return list.slice(start, start + advPerPage.value);
});
const advTotalPages = computed(() => Math.max(1, Math.ceil((props.advertiserScorecard?.length || 0) / advPerPage.value)));
const advFrom = computed(() => (props.advertiserScorecard?.length ? (advPage.value - 1) * advPerPage.value + 1 : 0));
const advTo = computed(() => Math.min(advPage.value * advPerPage.value, props.advertiserScorecard?.length || 0));

watch([() => props.scorecard, csPerPage], () => {
    csPage.value = 1;
});
watch([() => props.advertiserScorecard, advPerPage], () => {
    advPage.value = 1;
});

const pvLeaderboardRows = computed(() => {
    const source = pvLeaderboardTab.value === 'cs'
        ? (props.scorecard || [])
        : (props.advertiserScorecard || []);

    return [...source].sort((a, b) => Number(b.total_pv || 0) - Number(a.total_pv || 0));
});

const pvLeaderboardTotal = computed(() =>
    pvLeaderboardRows.value.reduce((sum, item) => sum + Number(item.total_pv || 0), 0)
);

const formatHandlingLabel = formatHandlingMode;

const activeSectionTab = ref<'cs' | 'pv' | 'adv'>('cs');
const showCharts = ref(false);

function formatRoleLabel(item: any): string {
    if (item.is_advertiser && item.is_cs) return 'Advertiser + CS Mandiri';
    if (item.handling_mode === 'dedicated_cs') return 'CS Khusus Advertiser';
    return 'CS Pool Tim';
}

function formatCurrency(val: number): string {
    return formatFullCurrency(val);
}

function applyFilter() {
    router.get(route('performance.members'), {
        team_id: selectedTeamId.value || undefined,
        start_date: startDate.value,
        end_date: endDate.value,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

const advChartConfig = computed(() => {
    const cd = props.chartData;
    return {
        data: {
            labels: cd?.advNames || [],
            datasets: [
                {
                    label: 'Omset Dihasilkan • Rp',
                    data: cd?.advRevenue || [],
                    backgroundColor: 'rgba(79, 70, 229, 0.8)',
                    borderColor: '#4338ca',
                    borderWidth: 1.5,
                    borderRadius: 6,
                    maxBarThickness: 28,
                },
                {
                    label: 'Spend Iklan + PPN • Rp',
                    data: cd?.advSpend || [],
                    backgroundColor: 'rgba(245, 158, 11, 0.85)',
                    borderColor: '#d97706',
                    borderWidth: 1.5,
                    borderRadius: 6,
                    maxBarThickness: 28,
                },
                {
                    label: 'Net Profit Setelah Iklan • Rp',
                    data: cd?.advNetProfit || [],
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
    };
});

const profitChartConfig = computed(() => {
    const cd = props.chartData;
    return {
        data: {
            labels: cd?.csNames || [],
            datasets: [
                {
                    label: 'Gross Profit • Rp',
                    data: cd?.profits || [],
                    backgroundColor: 'rgba(16, 185, 129, 0.82)',
                    borderColor: '#059669',
                    borderWidth: 1.5,
                    borderRadius: 6,
                    maxBarThickness: 32,
                    yAxisID: 'yProfit',
                    order: 2,
                },
                {
                    label: 'Total Box Closing',
                    data: cd?.boxes || cd?.orders || [],
                    type: 'line' as const,
                    borderColor: '#4f46e5',
                    backgroundColor: 'rgba(79, 70, 229, 0.2)',
                    borderWidth: 2.5,
                    pointRadius: 4.5,
                    pointHoverRadius: 7,
                    pointBackgroundColor: '#4f46e5',
                    yAxisID: 'yOrders',
                    order: 1,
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
                    if (ctx.datasetIndex === 1) return ` Total Closing: ${formatBox(Number(ctx.raw))} Box`;
                    return ` Gross Profit: ${formatCurrency(Number(ctx.raw))}`;
                }),
            },
            scales: {
                yProfit: currencyYAxisOptions('left'),
                yOrders: countYAxisOptions('right', ' box'),
                x: categoryXAxisOptions(),
            },
        },
    };
});

const breakdownChartConfig = computed(() => {
    const cd = props.chartData;
    return {
        data: {
            labels: cd?.csNames || [],
            datasets: [
                {
                    label: 'On The Spot • O',
                    data: cd?.closing_box_O || cd?.closing_O || [],
                    backgroundColor: '#3b82f6',
                    borderRadius: 4,
                    maxBarThickness: 34,
                },
                {
                    label: 'Follow Up • F',
                    data: cd?.closing_box_F || cd?.closing_F || [],
                    backgroundColor: '#f59e0b',
                    borderRadius: 4,
                    maxBarThickness: 34,
                },
                {
                    label: 'Repeat Order • R',
                    data: cd?.closing_box_R || cd?.closing_R || [],
                    backgroundColor: '#10b981',
                    borderRadius: 4,
                    maxBarThickness: 34,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            layout: baseChartLayoutPadding(),
            interaction: { mode: 'index', intersect: false },
            scales: {
                x: {
                    ...categoryXAxisOptions(),
                    stacked: true,
                },
                y: {
                    ...countYAxisOptions('left', ''),
                    stacked: true,
                },
            },
            plugins: {
                legend: chartLegendOptions('top'),
                tooltip: chartTooltipOptions((ctx) => ` ${ctx.dataset.label}: ${formatBox(Number(ctx.raw))} Box`),
            },
        },
    };
});
</script>

<template>
    <Head title="Scorecard Performa CS & Anggota Tim" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Scorecard Performa CS (Berbasis Box)
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Peringkat CS berdasarkan volume Box closing, status kirim Box, rasio return Box, serta kontribusi Advertiser.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('performance.teams')"
                        class="bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold px-3 py-1.5 rounded-xl transition flex items-center gap-1.5 shadow-2xs"
                    >
                        <ArrowLeft class="w-3.5 h-3.5" />
                        <span>Komparasi Tim</span>
                    </Link>
                    <select v-model="selectedTeamId" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-1.5 px-3 bg-white font-medium shadow-2xs">
                        <option value="">Semua Tim</option>
                        <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                    <MetaDateRangePicker
                        v-model:start-date="startDate"
                        v-model:end-date="endDate"
                        align="right"
                        @apply="applyFilter"
                    />
                </div>
            </div>
        </template>

        <div class="space-y-5">
            <!-- 1. 4 Kartu KPI Ringkas (Box-First) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="om-kpi-card border-t-indigo-500">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Total Closing Box</span>
                        <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600 ring-1 ring-inset ring-indigo-200/70">
                            <ShoppingBag class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2 flex items-baseline gap-2">
                        <span class="text-2xl font-black text-slate-900">{{ formatBox(summary?.totalBox || 0) }}</span>
                        <span class="text-xs text-indigo-700 font-bold">Box</span>
                        <span class="text-[11px] font-mono font-bold text-violet-700 bg-violet-50 px-1.5 py-0.5 rounded-full">
                            {{ formatPv(summary?.totalPv || 0) }} PV
                        </span>
                    </div>
                    <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-1 text-[10px] font-bold">
                            <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700">O: {{ formatBox(summary?.closingBoxBreakdown?.O ?? summary?.closingBreakdown?.O ?? 0) }}</span>
                            <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800">F: {{ formatBox((summary?.closingBoxBreakdown?.F ?? 0) + (summary?.closingBoxBreakdown?.F_DB ?? 0)) }}</span>
                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700">R: {{ formatBox((summary?.closingBoxBreakdown?.R ?? 0) + (summary?.closingBoxBreakdown?.R_DB ?? 0)) }}</span>
                            <span class="text-slate-600 font-normal">&middot; {{ summary?.totalOrders || 0 }} ord</span>
                        </div>
                        <BoxStatusPills
                            :delivered="summary?.deliveredBox"
                            :in-process="summary?.inProcessBox"
                            :returned="summary?.returnBox"
                            compact
                        />
                    </div>
                </div>

                <div class="om-kpi-card border-t-emerald-500">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Omset Closing</span>
                        <div class="p-2 rounded-xl bg-emerald-50 text-emerald-600 ring-1 ring-inset ring-emerald-200/70">
                            <TrendingUp class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2.5 text-xl font-black text-slate-900 font-mono">
                        {{ formatCurrency(summary?.totalRevenue || 0) }}
                    </div>
                    <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100">
                        <strong class="text-slate-800">{{ summary?.totalCsCount || 0 }} CS aktif</strong>
                        <span v-if="summary?.totalIncomingChats"> &middot; {{ summary.totalIncomingChats }} Chat</span>
                    </div>
                </div>

                <div class="om-kpi-card border-t-teal-500">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Gross Profit CS</span>
                        <div class="p-2 rounded-xl bg-teal-50 text-teal-600 ring-1 ring-inset ring-teal-200/70">
                            <Award class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2.5 text-xl font-black text-emerald-700 font-mono">
                        {{ formatCurrency(summary?.totalProfit || 0) }}
                    </div>
                    <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100">
                        Laba kotor sebelum potong iklan
                    </div>
                </div>

                <div class="om-kpi-card" :class="(summary?.avgReturnBoxRate ?? summary?.avgReturnRate ?? 0) > 5 ? 'border-t-rose-500' : 'border-t-slate-400'">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Rasio Return Box</span>
                        <div class="p-2 rounded-xl bg-rose-50 text-rose-600 ring-1 ring-inset ring-rose-200/70">
                            <AlertTriangle class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2.5 flex items-baseline gap-2">
                        <span class="text-2xl font-black" :class="(summary?.avgReturnBoxRate ?? summary?.avgReturnRate ?? 0) > 5 ? 'text-rose-700' : 'text-slate-800'">
                            {{ summary?.avgReturnBoxRate ?? summary?.avgReturnRate ?? 0 }}%
                        </span>
                        <span class="text-xs text-slate-600 font-semibold font-mono">({{ formatBox(summary?.returnBox || 0) }} Box)</span>
                    </div>
                    <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100">
                        {{ summary?.totalReturn || 0 }} paket return &middot; Target &lt; 5,0%
                    </div>
                </div>
            </div>

            <!-- Bar Tab Utama (Peringkat CS | Rekap PV Penjual | Pengiklan) + Toggle Grafik -->
            <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-2 rounded-2xl border border-slate-200 shadow-2xs">
                <div class="inline-flex flex-wrap items-center gap-1 bg-slate-100 p-1 rounded-xl" role="tablist">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeSectionTab === 'cs'"
                        @click="activeSectionTab = 'cs'"
                        class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="activeSectionTab === 'cs' ? 'bg-white text-emerald-700 shadow-xs ring-1 ring-slate-200/80' : 'text-slate-600 hover:text-slate-900'"
                    >
                        <Users class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Peringkat CS ({{ scorecard.length }})</span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeSectionTab === 'pv'"
                        @click="activeSectionTab = 'pv'"
                        class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="activeSectionTab === 'pv' ? 'bg-white text-violet-700 shadow-xs ring-1 ring-slate-200/80' : 'text-slate-600 hover:text-slate-900'"
                    >
                        <Award class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Rekap PV ({{ formatPv(summary?.totalPv || 0) }})</span>
                    </button>
                    <button
                        v-if="advertiserScorecard && advertiserScorecard.length"
                        type="button"
                        role="tab"
                        :aria-selected="activeSectionTab === 'adv'"
                        @click="activeSectionTab = 'adv'"
                        class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="activeSectionTab === 'adv' ? 'bg-white text-indigo-700 shadow-xs ring-1 ring-slate-200/80' : 'text-slate-600 hover:text-slate-900'"
                    >
                        <Megaphone class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Pengiklan ({{ advertiserScorecard.length }})</span>
                    </button>
                </div>

                <button
                    type="button"
                    @click="showCharts = !showCharts"
                    :aria-expanded="showCharts"
                    class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold border transition cursor-pointer"
                    :class="showCharts ? 'bg-indigo-50 text-indigo-700 border-indigo-200 hover:bg-indigo-100' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                >
                    <BarChart3 class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>{{ showCharts ? 'Tutup Grafik' : 'Lihat Grafik' }}</span>
                </button>
            </div>

            <!-- 1.5 Rekap PV Penjual (Tab PV) -->
            <div v-if="activeSectionTab === 'pv'" class="om-panel">
                <div class="om-panel-header border-l-4 border-l-violet-600">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-violet-100/80 text-violet-700 shrink-0">
                            <Award class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">
                                Rekap PV Penjual &bull; Total {{ formatPv(summary?.totalPv || 0) }} PV Aktif
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Akumulasi Point Value (PV) masing-masing penjual dari produk non-return (Terkirim {{ formatPv(summary?.deliveredPv || 0) }} PV, Proses {{ formatPv(summary?.inProcessPv || 0) }} PV).
                            </p>
                        </div>
                    </div>

                    <div class="inline-flex rounded-xl bg-slate-100 p-1">
                        <button
                            type="button"
                            @click="pvLeaderboardTab = 'cs'"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                            :class="pvLeaderboardTab === 'cs' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600'"
                        >
                            Per CS ({{ scorecard.length }})
                        </button>
                        <button
                            type="button"
                            @click="pvLeaderboardTab = 'adv'"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                            :class="pvLeaderboardTab === 'adv' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600'"
                        >
                            Per Pengiklan ({{ advertiserScorecard?.length || 0 }})
                        </button>
                    </div>
                </div>

                <!-- Kartu Mobile Rekap PV Penjual -->
                <div class="md:hidden p-4 bg-slate-100/70 space-y-3">
                    <div
                        v-for="(seller, idx) in pvLeaderboardRows"
                        :key="`m-pv-${pvLeaderboardTab}:${seller.user_id}`"
                        class="bg-white rounded-xl border border-slate-200 p-3.5 space-y-2.5 shadow-2xs"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="h-7 w-7 rounded-lg bg-violet-100 text-violet-700 font-black text-xs flex items-center justify-center shrink-0">#{{ idx + 1 }}</span>
                                <div class="min-w-0">
                                    <div class="font-bold text-sm text-slate-900 truncate">{{ seller.name }}</div>
                                    <div class="text-xs text-slate-600">{{ formatBox(seller.total_box) }} Box ({{ seller.total_orders }} ord)</div>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="font-mono font-black text-violet-700 text-sm">{{ formatPv(seller.total_pv || 0) }} PV</div>
                                <div v-if="pvLeaderboardTotal > 0" class="text-[11px] text-slate-600">
                                    {{ ((Number(seller.total_pv || 0) / pvLeaderboardTotal) * 100).toFixed(1) }}% porsi
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center justify-between text-xs pt-2 border-t border-slate-100">
                            <span class="text-emerald-700 font-semibold">Terkirim: {{ formatPv(seller.delivered_pv || 0) }} PV</span>
                            <span class="text-amber-800 font-semibold">Proses: {{ formatPv(seller.in_process_pv || 0) }} PV</span>
                        </div>

                        <div v-if="seller.pv_by_product && seller.pv_by_product.length">
                            <button
                                type="button"
                                @click="togglePvSellerProducts(`${pvLeaderboardTab}:${seller.user_id}`)"
                                class="w-full min-h-[40px] px-3 py-1.5 rounded-lg text-xs font-bold border border-violet-200 bg-violet-50 text-violet-700 hover:bg-violet-100 transition cursor-pointer"
                            >
                                {{ expandedPvSellerKey === `${pvLeaderboardTab}:${seller.user_id}` ? 'Tutup Rincian Produk' : `Lihat ${seller.pv_by_product.length} Produk` }}
                            </button>
                            <div v-if="expandedPvSellerKey === `${pvLeaderboardTab}:${seller.user_id}`" class="mt-2 space-y-1.5">
                                <div
                                    v-for="prod in seller.pv_by_product"
                                    :key="`m-${prod.label}`"
                                    class="flex items-center justify-between rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-xs"
                                >
                                    <div class="min-w-0 pr-2">
                                        <div class="font-bold text-slate-900 truncate">{{ prod.label }}</div>
                                        <div class="text-[11px] text-slate-600">{{ formatBox(prod.box) }} Box &middot; {{ prod.orders }} ord</div>
                                    </div>
                                    <span class="font-mono font-bold text-violet-700 shrink-0">{{ formatPv(prod.total_pv) }} PV</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="pvLeaderboardRows.length === 0" class="text-center py-8 text-xs text-slate-600 bg-white rounded-xl border border-slate-200">
                        Belum ada perolehan PV penjual pada periode ini.
                    </div>
                </div>

                <div class="hidden md:block overflow-x-auto">
                    <table class="om-table text-xs">
                        <thead>
                            <tr>
                                <th class="px-4 py-3 text-center w-12">#</th>
                                <th class="px-4 py-3">Penjual</th>
                                <th class="px-4 py-3 text-center">Box &amp; Order</th>
                                <th class="px-4 py-3 text-right">Total PV Aktif</th>
                                <th class="px-4 py-3 text-right">PV Terkirim</th>
                                <th class="px-4 py-3 text-right">PV Proses</th>
                                <th class="px-4 py-3 text-right">Rata-rata PV/Box</th>
                                <th class="px-4 py-3 text-center">Rincian Produk</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="(seller, idx) in pvLeaderboardRows" :key="`${pvLeaderboardTab}:${seller.user_id}`">
                                <tr>
                                    <td class="px-4 py-3 text-center font-mono font-bold text-slate-500">{{ idx + 1 }}</td>
                                    <td class="px-4 py-3">
                                        <div class="font-bold text-slate-900">{{ seller.name }}</div>
                                        <div class="text-[11px] text-slate-500">
                                            {{ seller.cs_code || '-' }}
                                            <span v-if="pvLeaderboardTotal > 0" class="ml-1.5 text-violet-700 font-semibold">
                                                ({{ ((Number(seller.total_pv || 0) / pvLeaderboardTotal) * 100).toFixed(1) }}% porsi PV)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <span class="font-bold text-indigo-700">{{ formatBox(seller.total_box) }} Box</span>
                                        <span class="text-slate-500 ml-1">({{ seller.total_orders }} ord)</span>
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono font-black text-violet-700 whitespace-nowrap">
                                        {{ formatPv(seller.total_pv || 0) }} PV
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono font-semibold text-emerald-700 whitespace-nowrap">
                                        {{ formatPv(seller.delivered_pv || 0) }} PV
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono font-semibold text-amber-700 whitespace-nowrap">
                                        {{ formatPv(seller.in_process_pv || 0) }} PV
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono text-slate-600 whitespace-nowrap">
                                        {{ seller.avg_pv_per_box ?? (Number(seller.total_box || 0) > 0 ? (Number(seller.total_pv || 0) / Number(seller.total_box)).toFixed(1) : 0) }} PV/Box
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <button
                                            v-if="seller.pv_by_product && seller.pv_by_product.length"
                                            type="button"
                                            @click="togglePvSellerProducts(`${pvLeaderboardTab}:${seller.user_id}`)"
                                            class="px-2.5 py-1 rounded-lg text-[11px] font-bold border border-violet-200 bg-violet-50 text-violet-700 hover:bg-violet-100 transition cursor-pointer"
                                        >
                                            {{ expandedPvSellerKey === `${pvLeaderboardTab}:${seller.user_id}` ? 'Tutup Produk' : `${seller.pv_by_product.length} Produk` }}
                                        </button>
                                        <span v-else class="text-slate-400">-</span>
                                    </td>
                                </tr>
                                <tr v-if="expandedPvSellerKey === `${pvLeaderboardTab}:${seller.user_id}`" class="bg-violet-50/40">
                                    <td colspan="8" class="px-5 py-3">
                                        <div class="text-[11px] font-bold text-violet-900 mb-2">
                                            Rincian PV per Produk ({{ seller.name }})
                                        </div>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                                            <div
                                                v-for="prod in seller.pv_by_product"
                                                :key="prod.label"
                                                class="flex items-center justify-between rounded-xl bg-white border border-violet-200/80 px-3 py-2 text-xs"
                                            >
                                                <div class="min-w-0 pr-2">
                                                    <div class="font-bold text-slate-900 truncate">{{ prod.label }}</div>
                                                    <div class="text-[11px] text-slate-500">
                                                        {{ prod.orders }} order &bull; {{ formatBox(prod.box) }} Box &bull; {{ formatPv(prod.unit_pv) }} PV/paket
                                                    </div>
                                                </div>
                                                <span class="font-mono font-black text-violet-700 shrink-0">{{ formatPv(prod.total_pv) }} PV</span>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                            <tr v-if="pvLeaderboardRows.length === 0">
                                <td colspan="8" class="py-10 text-center text-slate-400">
                                    Belum ada perolehan PV penjual pada periode ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 2. Charts Section (Collapsible, mengikuti tab CS) -->
            <div v-if="showCharts && activeSectionTab === 'cs'" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="om-panel p-6 space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-emerald-50 text-emerald-600">
                                <BarChart3 class="w-4 h-4" />
                            </div>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                Kontribusi Gross Profit &amp; Box Closing per CS
                            </h3>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-[11px] text-slate-500 font-semibold bg-slate-100 px-2.5 py-0.5 rounded-full">Laba Kotor vs Box</span>
                            <ChartModeToggle />
                        </div>
                    </div>
                    <div class="h-80 w-full">
                        <InteractiveChart
                            v-if="chartData.csNames?.length"
                            type="bar"
                            :data="profitChartConfig.data"
                            :options="profitChartConfig.options"
                        />
                        <div v-else class="flex items-center justify-center h-full text-slate-400 text-xs">
                            Belum ada data CS pada periode ini.
                        </div>
                    </div>
                </div>

                <div class="om-panel p-6 space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-indigo-50 text-indigo-600">
                                <PieChart class="w-4 h-4" />
                            </div>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                Komposisi Box Closing per CS (O / F / R)
                            </h3>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-[11px] text-slate-500 font-semibold bg-slate-100 px-2.5 py-0.5 rounded-full">Stacked Box</span>
                            <ChartModeToggle />
                        </div>
                    </div>
                    <div class="h-80 w-full">
                        <InteractiveChart
                            v-if="chartData.csNames?.length"
                            type="bar"
                            :data="breakdownChartConfig.data"
                            :options="breakdownChartConfig.options"
                        />
                        <div v-else class="flex items-center justify-center h-full text-slate-400 text-xs">
                            Belum ada data komposisi closing pada periode ini.
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2.5 Scorecard Pengiklan / Advertiser (Tab Pengiklan) -->
            <div v-if="activeSectionTab === 'adv' && advertiserScorecard && advertiserScorecard.length" class="space-y-6">
                <div v-if="showCharts" class="om-panel p-6 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-indigo-50 text-indigo-600">
                                <Megaphone class="w-4 h-4" />
                            </div>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                Komparasi Omset, Spend Iklan &amp; Net Profit per Advertiser
                            </h3>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-[11px] text-slate-500 font-semibold bg-slate-100 px-2.5 py-0.5 rounded-full w-fit">Termasuk Dealer &amp; Advertiser</span>
                            <ChartModeToggle />
                        </div>
                    </div>
                    <div class="h-80 w-full">
                        <InteractiveChart
                            v-if="chartData.advNames?.length"
                            type="bar"
                            :data="advChartConfig.data"
                            :options="advChartConfig.options"
                        />
                    </div>
                </div>

                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-indigo-600">
                        <div class="flex items-center gap-2.5">
                            <div class="p-2 rounded-xl bg-indigo-100/80 text-indigo-700 shrink-0">
                                <Megaphone class="w-4 h-4" />
                            </div>
                            <div>
                                <div class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                    Scorecard Pengiklan / Advertiser ({{ advertiserScorecard.length }} Pengiklan Aktif)
                                </div>
                                <div class="text-[11px] text-slate-500 font-medium mt-0.5">
                                    Performa spend iklan, leads chat, ROAS, dan CS penangan
                                </div>
                            </div>
                        </div>
                        <ViewModeToggle v-model="advViewMode" />
                    </div>

                    <!-- Default: Tampilan Kartu Advertiser -->
                    <div v-if="advViewMode === 'card'" class="p-5 sm:p-6 bg-slate-200/45">
                        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
                            <div
                                v-for="(adv, idx) in paginatedAdvertiserScorecard"
                                :key="adv.user_id"
                                class="om-card"
                            >
                                <div
                                    class="h-1.5 w-full"
                                    :class="idx === 0 && advPage === 1
                                        ? 'bg-gradient-to-r from-amber-400 to-amber-500'
                                        : (adv.net_profit >= 0 ? 'bg-emerald-500' : 'bg-rose-500')"
                                ></div>

                                <div class="om-card-header">
                                    <div class="flex items-start gap-2.5 min-w-0">
                                        <span class="h-7 w-7 rounded-lg bg-indigo-100 text-indigo-800 ring-1 ring-indigo-200 flex items-center justify-center text-xs font-black shrink-0">
                                            #{{ (advPage - 1) * advPerPage + idx + 1 }}
                                        </span>
                                        <div class="min-w-0">
                                            <div class="font-extrabold text-sm text-slate-900 flex flex-wrap items-center gap-1.5">
                                                <span>{{ adv.name }}</span>
                                                <span v-if="adv.team_role === 'leader'" class="px-2 py-0.5 text-[11px] font-bold rounded-md bg-amber-100 text-amber-800">Dealer</span>
                                                <span
                                                    v-else
                                                    class="px-2 py-0.5 text-[11px] font-bold rounded-md"
                                                    :class="modalRoleBadgeClass(false, adv.is_junior_dealer)"
                                                >
                                                    {{ modalRoleLabel(false, adv.is_junior_dealer) }}
                                                </span>
                                            </div>
                                            <div class="mt-1 text-xs text-slate-500">
                                                {{ formatHandlingLabel(adv.handling_mode) }} &bull; {{ cogsTierLabel(adv.cogs_tier) }}
                                            </div>
                                        </div>
                                    </div>

                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-extrabold ring-1 ring-inset shrink-0"
                                        :class="roasBadgeClass(adv.roas)"
                                    >
                                        ROAS {{ adv.roas }}x
                                    </span>
                                </div>

                                <div class="om-card-body">
                                    <div class="grid grid-cols-2 gap-2.5">
                                        <div class="om-card-tile">
                                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Omset Closing</div>
                                            <div class="text-xs font-extrabold font-mono text-slate-900 mt-1">{{ formatCurrency(adv.gross_revenue) }}</div>
                                            <div class="text-[11px] text-slate-500 mt-0.5">
                                                {{ adv.total_orders }} Order ({{ formatBox(adv.total_box) }} Box &bull; <strong class="text-violet-700 font-mono">{{ formatPv(adv.total_pv || 0) }} PV</strong>)
                                            </div>
                                            <BoxStatusPills
                                                :delivered="adv.delivered_box"
                                                :in-process="adv.in_process_box"
                                                :returned="adv.return_box"
                                                compact
                                                class="mt-1.5"
                                            />
                                        </div>
                                        <div
                                            class="rounded-xl border p-3"
                                            :class="adv.net_profit >= 0 ? 'bg-emerald-50/70 border-emerald-200' : 'bg-rose-50/70 border-rose-200'"
                                        >
                                            <div class="text-[10px] font-bold uppercase tracking-wider" :class="adv.net_profit >= 0 ? 'text-emerald-700' : 'text-rose-700'">Net Profit</div>
                                            <div class="text-xs font-black font-mono mt-1" :class="adv.net_profit >= 0 ? 'text-emerald-700' : 'text-rose-700'">
                                                {{ formatCurrency(adv.net_profit) }}
                                            </div>
                                        </div>
                                        <div class="om-card-tile">
                                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Spend + PPN</div>
                                            <div class="text-xs font-extrabold font-mono text-amber-700 mt-1">{{ formatCurrency(adv.ad_spend) }}</div>
                                            <div class="text-[11px] text-slate-500 font-mono mt-0.5">Harian: {{ formatCurrency(adv.ad_spend_before_tax || 0) }}</div>
                                        </div>
                                        <div class="om-card-tile">
                                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Chat &amp; CPL</div>
                                            <div class="text-xs font-extrabold text-sky-700 mt-1">{{ adv.total_chats }} Chat</div>
                                            <div class="text-[11px] text-slate-500 font-mono mt-0.5">CPL: {{ formatCurrency(adv.cpl) }}</div>
                                        </div>
                                    </div>
                                </div>

                                <div v-if="adv.cs_breakdown && Object.keys(adv.cs_breakdown).length" class="om-card-footer flex-wrap justify-start gap-1.5">
                                    <span class="text-[10px] font-bold text-slate-500 uppercase mr-1">CS:</span>
                                    <span
                                        v-for="(cnt, csName) in adv.cs_breakdown"
                                        :key="csName"
                                        class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-slate-700 text-[10px] font-semibold"
                                    >
                                        {{ csName }}: {{ cnt }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Opsional: Tampilan Tabel Advertiser -->
                    <div v-else class="overflow-x-auto">
                        <table class="om-table">
                            <thead>
                                <tr>
                                    <th class="px-4 py-3.5">Advertiser &amp; Pola CS</th>
                                    <th class="px-4 py-3.5 text-right">Spend Harian &amp; Total + PPN</th>
                                    <th class="px-4 py-3.5 text-center">Chat &amp; CPL</th>
                                    <th class="px-4 py-3.5 text-center">Closing &amp; CS Penangan</th>
                                    <th class="px-4 py-3.5 text-right">Omset Closing</th>
                                    <th class="px-4 py-3.5 text-right">Net Profit</th>
                                    <th class="px-4 py-3.5 text-center">ROAS</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="adv in paginatedAdvertiserScorecard" :key="adv.user_id">
                                    <td class="px-4 py-3.5">
                                        <div class="font-bold text-slate-900 flex items-center gap-1.5">
                                            <span>{{ adv.name }}</span>
                                            <span v-if="adv.team_role === 'leader'" class="px-1.5 py-0.5 text-[10px] font-bold rounded bg-amber-100 text-amber-800">DEALER</span>
                                            <span
                                                v-else
                                                class="px-1.5 py-0.5 text-[10px] font-bold rounded"
                                                :class="modalRoleBadgeClass(false, adv.is_junior_dealer)"
                                            >
                                                {{ modalRoleLabel(false, adv.is_junior_dealer) }}
                                            </span>
                                        </div>
                                        <div class="mt-1 flex flex-wrap items-center gap-1">
                                            <span
                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold ring-1 ring-inset"
                                                :class="handlingModeBadgeClass(adv.handling_mode)"
                                            >
                                                {{ formatHandlingLabel(adv.handling_mode) }}
                                            </span>
                                            <span
                                                class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold"
                                                :class="cogsTierBadgeClass(adv.cogs_tier)"
                                            >
                                                {{ cogsTierLabel(adv.cogs_tier) }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                        <div class="font-bold text-slate-900">{{ formatCurrency(adv.ad_spend) }}</div>
                                        <div class="text-xs text-slate-400">Harian: {{ formatCurrency(adv.ad_spend_before_tax || 0) }}</div>
                                    </td>
                                    <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                        <div class="font-bold text-sky-700">{{ adv.total_chats }} Chat</div>
                                        <div class="text-xs text-slate-400 font-mono">CPL: {{ formatCurrency(adv.cpl) }}</div>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        <div class="font-bold text-slate-900">{{ adv.total_orders }} Order ({{ formatBox(adv.total_box) }} Box)</div>
                                        <div class="text-xs font-bold font-mono text-violet-700 mt-0.5">{{ formatPv(adv.total_pv || 0) }} PV</div>
                                        <BoxStatusPills
                                            :delivered="adv.delivered_box"
                                            :in-process="adv.in_process_box"
                                            :returned="adv.return_box"
                                            compact
                                            align="center"
                                            class="mt-1"
                                        />
                                        <div class="flex flex-wrap justify-center gap-1 mt-1">
                                            <span
                                                v-for="(cnt, csName) in adv.cs_breakdown"
                                                :key="csName"
                                                class="px-1.5 py-0.5 rounded bg-slate-200/70 text-slate-700 text-[10px] font-medium"
                                            >
                                                {{ csName }}: {{ cnt }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5 text-right font-mono font-semibold text-slate-900 whitespace-nowrap">
                                        {{ formatCurrency(adv.gross_revenue) }}
                                    </td>
                                    <td class="px-4 py-3.5 text-right font-mono font-bold whitespace-nowrap" :class="adv.net_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                        {{ formatCurrency(adv.net_profit) }}
                                    </td>
                                    <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-extrabold ring-1 ring-inset"
                                            :class="roasBadgeClass(adv.roas)"
                                        >
                                            {{ adv.roas }}x
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <TablePaginationBar
                        mode="client"
                        :from="advFrom"
                        :to="advTo"
                        :total="advertiserScorecard.length"
                        :per-page="advPerPage"
                        :current-page="advPage"
                        :total-pages="advTotalPages"
                        item-label="pengiklan"
                        @update:current-page="advPage = $event"
                        @update:per-page="advPerPage = $event"
                    />
                </div>
            </div>

            <!-- 3. Detail Scorecard CS (Tab CS) -->
            <div v-if="activeSectionTab === 'cs'" class="om-panel">
                <div class="om-panel-header border-l-4 border-l-emerald-600">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-emerald-100/80 text-emerald-700 shrink-0">
                            <Users class="w-4 h-4" />
                        </div>
                        <div>
                            <span class="text-sm font-extrabold text-slate-900 uppercase tracking-wide block">Rincian Performa Individu CS ({{ scorecard.length }} Anggota)</span>
                            <span class="text-xs text-slate-500 font-medium">Diurutkan berdasarkan peringkat volume Box closing &amp; omset</span>
                        </div>
                    </div>
                    <ViewModeToggle v-model="csViewMode" />
                </div>

                <!-- Default: Tampilan Kartu CS -->
                <div v-if="csViewMode === 'card'" class="p-5 sm:p-6 bg-slate-200/45">
                    <div v-if="paginatedScorecard.length > 0" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
                        <div
                            v-for="(cs, idx) in paginatedScorecard"
                            :key="cs.user_id"
                            class="om-card"
                        >
                            <div
                                class="h-1 w-full"
                                :class="idx === 0 && csPage === 1
                                    ? 'bg-amber-400'
                                    : ((cs.return_box_rate ?? cs.return_rate) > 5 ? 'bg-rose-500' : 'bg-indigo-500')"
                            ></div>

                            <!-- Card Header -->
                            <div class="om-card-header">
                                <div class="flex items-start gap-2.5 min-w-0">
                                    <span
                                        class="h-8 w-8 rounded-xl flex items-center justify-center font-black text-xs shrink-0"
                                        :class="idx === 0 && csPage === 1 ? 'bg-amber-100 text-amber-800 ring-1 ring-amber-300' : 'bg-indigo-100 text-indigo-700 ring-1 ring-indigo-200'"
                                    >
                                        #{{ (csPage - 1) * csPerPage + idx + 1 }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-extrabold text-sm text-slate-900 truncate">{{ cs.name }}</div>
                                        <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                            <span class="text-[11px] text-indigo-700 font-bold font-mono">{{ cs.cs_code }}</span>
                                            <span
                                                class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                                :class="cs.is_advertiser && cs.is_cs ? 'bg-purple-50 text-purple-700 ring-1 ring-purple-200' : (cs.handling_mode === 'dedicated_cs' ? 'bg-cyan-50 text-cyan-700 ring-1 ring-cyan-200' : 'bg-slate-200/70 text-slate-700')"
                                            >
                                                {{ formatRoleLabel(cs) }}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold ring-1 ring-inset shrink-0"
                                    :class="(cs.return_box_rate ?? cs.return_rate) > 5 ? 'bg-rose-50 text-rose-700 ring-rose-600/20' : 'bg-white text-slate-700 ring-slate-300'"
                                >
                                    Retur {{ cs.return_box_rate ?? cs.return_rate }}% ({{ formatBox(cs.return_box) }} Box)
                                </span>
                            </div>

                            <!-- Card Metrics & Breakdown -->
                            <div class="om-card-body">
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    <div class="om-card-tile">
                                        <div class="text-[11px] font-bold text-slate-600">Closing Box</div>
                                        <div class="text-base font-black text-indigo-700 mt-1">{{ formatBox(cs.total_box) }} Box</div>
                                        <div class="text-xs font-semibold text-slate-600">{{ cs.total_orders }} Order</div>
                                        <div class="text-[11px] font-bold font-mono text-violet-700 mt-0.5">{{ formatPv(cs.total_pv || 0) }} PV</div>
                                    </div>
                                    <div class="om-card-tile">
                                        <div class="text-[11px] font-bold text-slate-600">Omset</div>
                                        <div class="text-xs font-extrabold font-mono text-slate-900 mt-1 break-words">{{ formatCurrency(cs.gross_revenue) }}</div>
                                    </div>
                                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3">
                                        <div class="text-[11px] font-bold text-emerald-700">Gross Profit</div>
                                        <div class="text-xs font-black font-mono text-emerald-700 mt-1 break-words">{{ formatCurrency(cs.gross_profit) }}</div>
                                    </div>
                                </div>

                                <div class="space-y-2.5 pt-1">
                                    <BoxStatusPills
                                        :delivered="cs.delivered_box"
                                        :in-process="cs.in_process_box"
                                        :returned="cs.return_box"
                                        compact
                                    />

                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                        <span class="font-semibold text-slate-600">Tipe Closing (Box)</span>
                                        <div class="inline-flex flex-wrap items-center gap-1.5 font-mono text-[11px]">
                                            <span class="bg-blue-50 text-blue-700 ring-1 ring-inset ring-blue-600/20 px-2 py-0.5 rounded-full font-bold">O: {{ formatBox(cs.closing_box_breakdown?.O ?? cs.closing_breakdown.O) }} Box</span>
                                            <span class="bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20 px-2 py-0.5 rounded-full font-bold">F: {{ formatBox(cs.closing_box_breakdown?.F ?? cs.closing_breakdown.F) }} Box</span>
                                            <span class="bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 px-2 py-0.5 rounded-full font-bold">R: {{ formatBox(cs.closing_box_breakdown?.R ?? cs.closing_breakdown.R) }} Box</span>
                                        </div>
                                    </div>

                                    <!-- Detail CRM, Chat CR & Sumber Advertiser (dibuka bila perlu agar kartu tetap lega) -->
                                    <div v-if="expandedCsCards[cs.user_id]" class="space-y-2 pt-2 border-t border-slate-100 text-xs">
                                        <div v-if="(cs.incoming_chats || 0) > 0" class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="font-semibold text-slate-600">Chat &amp; CR Box</span>
                                            <div class="inline-flex items-center gap-1.5 font-mono text-[11px]">
                                                <span class="bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-200 px-2 py-0.5 rounded-full font-bold">{{ cs.incoming_chats || 0 }} Chat</span>
                                                <span class="bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-200 px-2 py-0.5 rounded-full font-bold">{{ cs.box_closing_rate ?? cs.cs_closing_rate ?? 0 }}% Box/Chat</span>
                                            </div>
                                        </div>

                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="font-semibold text-slate-600">Checklist CRM</span>
                                            <div class="inline-flex flex-wrap items-center justify-end gap-1.5 text-[11px] font-mono font-bold text-slate-600 bg-slate-100 px-2.5 py-1 rounded-xl border border-slate-200">
                                                <span class="text-blue-700">O:{{ cs.fu_compliance.crm_order ?? 0 }}</span>
                                                <span class="text-emerald-700">R:{{ cs.fu_compliance.crm_repeat ?? 0 }}</span>
                                                <span class="text-amber-700">F:{{ cs.fu_compliance.crm_fu ?? 0 }}</span>
                                                <span class="text-purple-700">DB:{{ cs.fu_compliance.crm_fu_db ?? 0 }}</span>
                                            </div>
                                        </div>

                                        <div v-if="(cs.by_advertiser_box || cs.by_advertiser) && Object.keys(cs.by_advertiser_box || cs.by_advertiser).length" class="flex flex-wrap items-center gap-1.5 pt-1">
                                            <span class="text-[11px] font-semibold text-slate-500 mr-1">Sumber Box:</span>
                                            <span
                                                v-for="(val, advName) in (cs.by_advertiser_box || cs.by_advertiser)"
                                                :key="advName"
                                                class="text-[11px] bg-slate-50 border border-slate-200 px-2 py-0.5 rounded-md text-slate-700 font-semibold"
                                            >
                                                {{ advName }}: {{ formatBox(val) }} Box
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="om-card-footer justify-between">
                                <span v-if="(cs.incoming_chats || 0) > 0" class="text-xs font-semibold text-sky-700">
                                    {{ cs.incoming_chats }} Chat &bull; {{ cs.box_closing_rate ?? cs.cs_closing_rate ?? 0 }}% Box/Chat
                                </span>
                                <span v-else class="text-xs text-slate-500">
                                    {{ Object.keys(cs.by_advertiser_box || cs.by_advertiser || {}).length }} sumber iklan
                                </span>
                                <button
                                    type="button"
                                    @click="toggleCsCardDetails(cs.user_id)"
                                    class="min-h-[40px] sm:min-h-0 px-3 py-1.5 rounded-lg text-xs font-bold text-indigo-700 bg-white border border-indigo-200 hover:bg-indigo-50 transition cursor-pointer"
                                >
                                    {{ expandedCsCards[cs.user_id] ? 'Tutup Detail' : 'Lihat Detail CRM' }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-else class="text-center py-12 text-sm text-slate-400 bg-white rounded-xl border border-slate-200">
                        Belum ada aktivitas closing CS pada periode ini.
                    </div>
                </div>

                <!-- Opsional: Tampilan Tabel CS -->
                <div v-else class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">Nama CS &amp; Sumber Box</th>
                                <th class="px-4 py-3.5 text-center">Closing Box, Chat &amp; CR</th>
                                <th class="px-4 py-3.5 text-right">Omset &amp; Gross Profit</th>
                                <th class="px-4 py-3.5 text-center">Tipe Closing (Box)</th>
                                <th class="px-4 py-3.5 text-center">Rasio Return Box</th>
                                <th class="px-4 py-3.5 text-center">Checklist CRM</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="cs in paginatedScorecard" :key="cs.user_id">
                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-slate-900">{{ cs.name }}</div>
                                    <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                        <span class="text-xs text-indigo-600 font-semibold font-mono">{{ cs.cs_code }}</span>
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                            :class="cs.is_advertiser && cs.is_cs ? 'bg-purple-50 text-purple-700' : (cs.handling_mode === 'dedicated_cs' ? 'bg-cyan-50 text-cyan-700' : 'bg-slate-200/70 text-slate-700')"
                                        >
                                            {{ formatRoleLabel(cs) }}
                                        </span>
                                    </div>
                                    <div v-if="(cs.by_advertiser_box || cs.by_advertiser) && Object.keys(cs.by_advertiser_box || cs.by_advertiser).length" class="flex flex-wrap gap-1 mt-1.5">
                                        <span
                                            v-for="(val, advName) in (cs.by_advertiser_box || cs.by_advertiser)"
                                            :key="advName"
                                            class="text-[10px] bg-white border border-slate-200 px-1.5 py-0.5 rounded text-slate-600"
                                        >
                                            Adv {{ advName }}: {{ formatBox(val) }} Box
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="font-bold text-indigo-700">{{ formatBox(cs.total_box) }} Box</div>
                                    <div class="text-xs font-semibold text-slate-600">{{ cs.total_orders }} Order &bull; <span class="text-violet-700 font-mono">{{ formatPv(cs.total_pv || 0) }} PV</span></div>
                                    <BoxStatusPills
                                        :delivered="cs.delivered_box"
                                        :in-process="cs.in_process_box"
                                        :returned="cs.return_box"
                                        compact
                                        align="center"
                                        class="mt-1"
                                    />
                                    <div v-if="(cs.incoming_chats || 0) > 0" class="text-[11px] font-mono text-sky-700 font-bold mt-1">
                                        {{ cs.incoming_chats }} Chat • {{ cs.box_closing_rate ?? cs.cs_closing_rate ?? 0 }}% Box/Chat
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-semibold text-slate-900">{{ formatCurrency(cs.gross_revenue) }}</div>
                                    <div class="text-xs font-bold text-emerald-600 mt-0.5">GP: {{ formatCurrency(cs.gross_profit) }}</div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5 text-[11px] font-mono">
                                        <span class="bg-blue-50 text-blue-700 ring-1 ring-inset ring-blue-600/20 px-2 py-0.5 rounded-full font-bold" title="On The Spot (Box)">O: {{ formatBox(cs.closing_box_breakdown?.O ?? cs.closing_breakdown.O) }} Box</span>
                                        <span class="bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20 px-2 py-0.5 rounded-full font-bold" title="Follow Up (Box)">F: {{ formatBox(cs.closing_box_breakdown?.F ?? cs.closing_breakdown.F) }} Box</span>
                                        <span class="bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 px-2 py-0.5 rounded-full font-bold" title="Repeat (Box)">R: {{ formatBox(cs.closing_box_breakdown?.R ?? cs.closing_breakdown.R) }} Box</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold ring-1 ring-inset" :class="(cs.return_box_rate ?? cs.return_rate) > 5 ? 'bg-rose-50 text-rose-700 ring-rose-600/20' : 'bg-slate-100 text-slate-700 ring-slate-300'">
                                        {{ cs.return_box_rate ?? cs.return_rate }}% ({{ formatBox(cs.return_box) }} Box)
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5 text-[11px] font-mono font-bold text-slate-600 bg-white px-3 py-1 rounded-xl border border-slate-200">
                                        <span class="text-blue-700">O:{{ cs.fu_compliance.crm_order ?? 0 }}</span>
                                        <span class="text-slate-300">•</span>
                                        <span class="text-emerald-700">R:{{ cs.fu_compliance.crm_repeat ?? 0 }}</span>
                                        <span class="text-slate-300">•</span>
                                        <span class="text-amber-700">F:{{ cs.fu_compliance.crm_fu ?? 0 }}</span>
                                        <span class="text-slate-300">•</span>
                                        <span class="text-purple-700">DB:{{ cs.fu_compliance.crm_fu_db ?? 0 }}</span>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="paginatedScorecard.length === 0">
                                <td colspan="6" class="text-center py-12 text-slate-400">
                                    Belum ada aktivitas closing CS pada periode ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="client"
                    :from="csFrom"
                    :to="csTo"
                    :total="scorecard.length"
                    :per-page="csPerPage"
                    :current-page="csPage"
                    :total-pages="csTotalPages"
                    item-label="CS"
                    @update:current-page="csPage = $event"
                    @update:per-page="csPerPage = $event"
                />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
