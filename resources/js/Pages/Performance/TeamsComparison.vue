<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import {
    Users, ShoppingBag, TrendingUp, DollarSign, Megaphone,
    Award, BarChart3, PieChart, ArrowRight, Crown, Eye
} from 'lucide-vue-next';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ViewModeToggle from '@/Components/ViewModeToggle.vue';
import ChartModeToggle from '@/Components/ChartModeToggle.vue';
import InteractiveChart from '@/Components/InteractiveChart.vue';
import TeamsComparisonAdvModal from '@/Components/Performance/TeamsComparisonAdvModal.vue';
import TeamsComparisonTeamModal from '@/Components/Performance/TeamsComparisonTeamModal.vue';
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
const teamViewMode = ref<'card' | 'table'>('card');
const activeSectionTab = ref<'advertisers' | 'teams'>('advertisers');
const showCharts = ref(false);

const props = defineProps<{
    comparison: any[];
    advertisers?: any[];
    summary?: {
        totalAdvertisers: number;
        totalOrders: number;
        totalBox: number;
        deliveredBox?: number;
        inProcessBox?: number;
        returnBox?: number;
        totalPv?: number;
        deliveredPv?: number;
        inProcessPv?: number;
        returnPv?: number;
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
        boxes?: number[];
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

const financialChartConfig = computed(() => {
    const cd = props.chartData;
    return {
        data: {
            labels: cd?.advNames || [],
            datasets: [
                {
                    label: 'Omset Penjualan • Rp',
                    data: cd?.revenue || [],
                    backgroundColor: 'rgba(79, 70, 229, 0.8)',
                    borderColor: '#4338ca',
                    borderWidth: 1.5,
                    borderRadius: 6,
                    maxBarThickness: 28,
                },
                {
                    label: 'Spend Iklan + PPN • Rp',
                    data: cd?.adSpend || [],
                    backgroundColor: 'rgba(245, 158, 11, 0.85)',
                    borderColor: '#d97706',
                    borderWidth: 1.5,
                    borderRadius: 6,
                    maxBarThickness: 28,
                },
                {
                    label: 'Net Untung Bersih • Rp',
                    data: cd?.netProfit || [],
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

const volumeChartConfig = computed(() => {
    const cd = props.chartData;
    return {
        data: {
            labels: cd?.advNames || [],
            datasets: [
                {
                    label: 'Total Chat Leads',
                    data: cd?.chats || [],
                    backgroundColor: 'rgba(14, 165, 233, 0.78)',
                    borderColor: '#0284c7',
                    borderWidth: 1.5,
                    borderRadius: 6,
                    maxBarThickness: 28,
                    yAxisID: 'yVolume',
                    order: 2,
                },
                {
                    label: 'Closing Box',
                    data: cd?.boxes || cd?.orders || [],
                    backgroundColor: 'rgba(139, 92, 246, 0.82)',
                    borderColor: '#7c3aed',
                    borderWidth: 1.5,
                    borderRadius: 6,
                    maxBarThickness: 28,
                    yAxisID: 'yVolume',
                    order: 1,
                },
                {
                    label: 'ROAS',
                    data: cd?.roas || [],
                    type: 'line' as const,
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
                    if (ctx.datasetIndex === 1) return ` Closing: ${formatBox(Number(ctx.raw))} Box`;
                    return ` ${ctx.dataset.label}: ${ctx.raw}`;
                }),
            },
            scales: {
                yVolume: countYAxisOptions('left', ''),
                yRoas: countYAxisOptions('right', 'x'),
                x: categoryXAxisOptions(),
            },
        },
    };
});
</script>

<template>
    <Head title="Komparasi Tim & Seluruh Advertiser" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Komparasi Tim &amp; Seluruh Advertiser
                    </h2>
                    <p class="text-xs text-slate-600 mt-1">
                        Peringkat performa tim dan seluruh pengiklan berdasarkan Box, Omset, Spend Iklan, ROAS, dan Profit Bersih.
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

        <div class="space-y-5">
            <!-- 1. 4 Kartu KPI Ringkas (Box-first) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4" v-if="summary">
                <div class="om-kpi-card border-t-indigo-500">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Total Box &amp; Pengiklan</span>
                        <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600 ring-1 ring-inset ring-indigo-200/70">
                            <Users class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2.5 flex items-baseline gap-2">
                        <span class="text-2xl font-black text-slate-900">{{ formatBox(summary.totalBox) }}</span>
                        <span class="text-xs text-indigo-700 font-bold">Box</span>
                    </div>
                    <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100 font-medium space-y-1.5">
                        <div>
                            {{ summary.totalAdvertisers }} pengiklan &middot; {{ summary.totalOrders }} ord &middot; <strong class="text-violet-700 font-mono">{{ formatPv(summary.totalPv || 0) }} PV</strong>
                        </div>
                        <BoxStatusPills
                            :delivered="summary.deliveredBox"
                            :in-process="summary.inProcessBox"
                            :returned="summary.returnBox"
                            compact
                        />
                    </div>
                </div>

                <div class="om-kpi-card border-t-violet-500">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Total Omset</span>
                        <div class="p-2 rounded-xl bg-violet-50 text-violet-600 ring-1 ring-inset ring-violet-200/70">
                            <TrendingUp class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2.5 text-xl font-black text-slate-900 font-mono">
                        {{ formatCurrency(summary.totalRevenue) }}
                    </div>
                    <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100">
                        Gross Profit: <strong class="text-emerald-700 font-mono">{{ formatCurrency(summary.totalGrossProfit) }}</strong>
                    </div>
                </div>

                <div class="om-kpi-card border-t-amber-500">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Spend Iklan + PPN</span>
                        <div class="p-2 rounded-xl bg-amber-50 text-amber-600 ring-1 ring-inset ring-amber-200/70">
                            <Megaphone class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2.5 text-xl font-black text-amber-800 font-mono">
                        {{ formatCurrency(summary.totalAdSpend) }}
                    </div>
                    <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100">
                        {{ summary.totalChats }} Chat &middot; CPL <strong class="font-mono text-slate-800">{{ formatCurrency(summary.avgCpl) }}</strong>
                    </div>
                </div>

                <div class="om-kpi-card" :class="summary.totalNetProfit >= 0 ? 'border-t-emerald-500' : 'border-t-rose-500'">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Net Profit &amp; ROAS</span>
                        <div class="p-2 rounded-xl ring-1 ring-inset" :class="summary.totalNetProfit >= 0 ? 'bg-emerald-50 text-emerald-600 ring-emerald-200/70' : 'bg-rose-50 text-rose-600 ring-rose-200/70'">
                            <DollarSign class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2.5 text-xl font-black font-mono" :class="summary.totalNetProfit >= 0 ? 'text-emerald-700' : 'text-rose-700'">
                        {{ formatCurrency(summary.totalNetProfit) }}
                    </div>
                    <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100">
                        ROAS <strong class="text-indigo-700">{{ summary.avgRoas }}x</strong> &middot; Retur {{ summary.avgReturnRate }}%
                    </div>
                </div>
            </div>

            <!-- Bar Tab Utama (Peringkat Advertiser | Ringkasan Tim) + Toggle Grafik -->
            <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-2 rounded-2xl border border-slate-200 shadow-2xs">
                <div class="inline-flex items-center gap-1 bg-slate-100 p-1 rounded-xl" role="tablist">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeSectionTab === 'advertisers'"
                        @click="activeSectionTab = 'advertisers'"
                        class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="activeSectionTab === 'advertisers' ? 'bg-white text-indigo-700 shadow-xs ring-1 ring-slate-200/80' : 'text-slate-600 hover:text-slate-900'"
                    >
                        <ShoppingBag class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Peringkat Advertiser</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[11px] font-mono" :class="activeSectionTab === 'advertisers' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-200 text-slate-700'">
                            {{ advertisers?.length || 0 }}
                        </span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeSectionTab === 'teams'"
                        @click="activeSectionTab = 'teams'"
                        class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="activeSectionTab === 'teams' ? 'bg-white text-emerald-700 shadow-xs ring-1 ring-slate-200/80' : 'text-slate-600 hover:text-slate-900'"
                    >
                        <Users class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Ringkasan Tim</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[11px] font-mono" :class="activeSectionTab === 'teams' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700'">
                            {{ comparison?.length || 0 }}
                        </span>
                    </button>
                </div>

                <button
                    v-if="chartData && chartData.advNames?.length"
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

            <!-- 2. Interactive Charts Section (Collapsible) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6" v-if="showCharts && chartData && chartData.advNames?.length">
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
                        <div class="flex items-center gap-2">
                            <span class="text-[11px] text-slate-500 font-semibold bg-slate-100 px-2.5 py-0.5 rounded-full">Termasuk Dealer</span>
                            <ChartModeToggle />
                        </div>
                    </div>
                    <div class="h-80 w-full">
                        <InteractiveChart
                            type="bar"
                            :data="financialChartConfig.data"
                            :options="financialChartConfig.options"
                        />
                    </div>
                </div>

                <div class="om-panel p-6 space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-emerald-50 text-emerald-600">
                                <PieChart class="w-4 h-4" />
                            </div>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                Leads Chat vs Closing Box &amp; ROAS
                            </h3>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-[11px] text-slate-500 font-semibold bg-slate-100 px-2.5 py-0.5 rounded-full">Efektivitas Konversi</span>
                            <ChartModeToggle />
                        </div>
                    </div>
                    <div class="h-80 w-full">
                        <InteractiveChart
                            type="bar"
                            :data="volumeChartConfig.data"
                            :options="volumeChartConfig.options"
                        />
                    </div>
                </div>
            </div>

            <!-- 3. Peringkat Advertiser (Tab 1) -->
            <div v-if="activeSectionTab === 'advertisers'" class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-indigo-100/80 text-indigo-700 shrink-0">
                            <ShoppingBag class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Peringkat Komparasi Advertiser &amp; Dealer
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
                                class="h-1 w-full"
                                :class="idx === 0 && advPage === 1
                                    ? 'bg-amber-400'
                                    : (adv.is_profitable ? 'bg-emerald-500' : 'bg-rose-500')"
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
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 text-[11px] font-bold"
                                            >
                                                <Crown class="w-3 h-3" />
                                                <span>Dealer</span>
                                            </span>
                                            <span
                                                v-else
                                                class="px-2 py-0.5 rounded-md text-[11px] font-bold"
                                                :class="modalRoleBadgeClass(false, adv.is_junior_dealer)"
                                            >
                                                {{ modalRoleLabel(false, adv.is_junior_dealer) }}
                                            </span>
                                        </div>
                                        <div class="mt-1 text-xs text-slate-500">
                                            {{ formatHandlingLabel(adv.handling_mode) }} &bull; {{ adv.cs_details?.length || 0 }} CS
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
                                        <div class="text-[11px] font-bold text-slate-600">Box &amp; Chat</div>
                                        <div class="text-sm font-extrabold text-indigo-700 mt-1">{{ formatBox(adv.total_box) }} Box</div>
                                        <div class="text-xs text-slate-600 mt-0.5">{{ adv.total_orders }} ord &middot; <span class="text-violet-700 font-mono font-bold">{{ formatPv(adv.total_pv || 0) }} PV</span></div>
                                        <div class="text-xs text-sky-700 mt-0.5">{{ adv.total_chats }} Chat</div>
                                        <BoxStatusPills
                                            :delivered="adv.delivered_box"
                                            :in-process="adv.in_process_box"
                                            :returned="adv.return_box"
                                            compact
                                            class="mt-1.5"
                                        />
                                    </div>
                                    <div class="om-card-tile">
                                        <div class="text-[11px] font-bold text-slate-600">Omset</div>
                                        <div class="text-sm font-extrabold font-mono text-slate-900 mt-1">{{ formatCurrency(adv.gross_revenue) }}</div>
                                        <div class="text-xs text-slate-500 font-mono mt-0.5">GP {{ formatCurrency(adv.gross_profit) }}</div>
                                    </div>
                                    <div class="om-card-tile">
                                        <div class="text-[11px] font-bold text-slate-600">Spend + PPN</div>
                                        <div class="text-sm font-extrabold font-mono text-amber-700 mt-1">{{ formatCurrency(adv.ad_spend) }}</div>
                                        <div class="text-xs text-slate-500 font-mono mt-0.5">CPL {{ formatCurrency(adv.cpl) }}</div>
                                    </div>
                                    <div
                                        class="rounded-xl border p-3"
                                        :class="adv.is_profitable ? 'bg-emerald-50/70 border-emerald-200' : 'bg-rose-50/70 border-rose-200'"
                                    >
                                        <div class="text-[11px] font-bold" :class="adv.is_profitable ? 'text-emerald-700' : 'text-rose-700'">Net Profit</div>
                                        <div class="text-sm font-black font-mono mt-1" :class="adv.is_profitable ? 'text-emerald-700' : 'text-rose-700'">
                                            {{ formatCurrency(adv.net_profit) }}
                                        </div>
                                        <div class="text-xs font-semibold mt-0.5" :class="adv.is_profitable ? 'text-emerald-600' : 'text-rose-600'">
                                            {{ adv.is_profitable ? 'Untung' : 'Defisit' }}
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
                                <th class="px-4 py-3.5 text-right">Omset &amp; Spend + PPN</th>
                                <th class="px-4 py-3.5 text-center">ROAS &amp; Retur</th>
                                <th class="px-4 py-3.5 text-right">Gross Profit</th>
                                <th class="px-4 py-3.5 text-right">Net Profit</th>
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
                                                    <span>Dealer</span>
                                                </span>
                                            </div>
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px]">
                                                <span
                                                    class="px-2 py-0.5 rounded-full font-bold"
                                                    :class="cogsTierBadgeClass(adv.cogs_tier)"
                                                >
                                                    {{ modalRoleLabel(adv.is_leader || adv.team_role === 'leader', adv.is_junior_dealer) }} &middot; {{ cogsTierLabel(adv.cogs_tier) }}
                                                </span>
                                                <span class="text-slate-600">
                                                    {{ formatHandlingLabel(adv.handling_mode) }} ({{ adv.cs_details?.length || 0 }} CS)
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-extrabold text-indigo-700">{{ formatBox(adv.total_box) }} Box <span class="font-normal text-slate-600 text-xs">({{ adv.total_orders }} ord)</span></div>
                                    <div class="text-xs font-bold font-mono text-violet-700 mt-0.5">{{ formatPv(adv.total_pv || 0) }} PV</div>
                                    <BoxStatusPills
                                        :delivered="adv.delivered_box"
                                        :in-process="adv.in_process_box"
                                        :returned="adv.return_box"
                                        compact
                                        class="mt-1"
                                    />
                                    <div class="text-xs text-sky-700 mt-1">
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

            <!-- 4. Ringkasan Performa Agregat Tim (Tab 2) -->
            <div v-else class="om-panel">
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
                                    ? 'bg-indigo-600'
                                    : (team.is_profitable ? 'bg-emerald-500' : 'bg-rose-500')"
                            ></div>

                            <div class="om-card-header">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="h-8 w-8 rounded-xl bg-indigo-100 text-indigo-800 ring-1 ring-indigo-200 flex items-center justify-center font-black text-xs shrink-0">
                                        #{{ (teamPage - 1) * teamPerPage + idx + 1 }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-extrabold text-sm text-slate-900 truncate">{{ team.team_name }}</div>
                                        <div class="text-xs text-slate-500 truncate">Dealer: {{ team.leader_name }} • {{ team.team_code }}</div>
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
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Box &amp; PV</div>
                                        <div class="text-xs font-extrabold text-indigo-700 mt-1">{{ formatBox(team.total_box) }} Box</div>
                                        <div class="text-[11px] font-semibold text-slate-600 mt-0.5">{{ team.total_orders }} ord &middot; <span class="text-violet-700 font-mono font-bold">{{ formatPv(team.total_pv || 0) }} PV</span></div>
                                        <BoxStatusPills
                                            :delivered="team.delivered_box"
                                            :in-process="team.in_process_box"
                                            :returned="team.return_box"
                                            compact
                                            class="mt-1.5"
                                        />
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
                                <th class="px-4 py-3.5">Tim &amp; Dealer</th>
                                <th class="px-4 py-3.5 text-center">Order &amp; Box</th>
                                <th class="px-4 py-3.5 text-right">Omset</th>
                                <th class="px-4 py-3.5 text-right">Spend Iklan</th>
                                <th class="px-4 py-3.5 text-center">ROAS &amp; Retur</th>
                                <th class="px-4 py-3.5 text-right">Gross Profit</th>
                                <th class="px-4 py-3.5 text-right">Net Profit</th>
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
                                            <div class="text-xs text-slate-500">Dealer: {{ team.leader_name }} • {{ team.team_code }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ team.total_orders }} Order</div>
                                    <div class="text-xs font-bold text-indigo-600">{{ formatBox(team.total_box) }} Box</div>
                                    <BoxStatusPills
                                        :delivered="team.delivered_box"
                                        :in-process="team.in_process_box"
                                        :returned="team.return_box"
                                        compact
                                        align="center"
                                        class="mt-1"
                                    />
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

        <TeamsComparisonAdvModal
            :adv="selectedAdvDetail"
            :start-date="startDate"
            :end-date="endDate"
            @close="closeAdvDetail"
        />

        <TeamsComparisonTeamModal
            :team="selectedTeamDetail"
            :start-date="startDate"
            :end-date="endDate"
            @close="closeTeamDetail"
        />
    </AuthenticatedLayout>
</template>
