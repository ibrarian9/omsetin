<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Deferred, router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import {
    Plus, Layers, CheckCircle2, Clock, Trash2,
    Wallet, DollarSign, MessageSquare, BarChart3, Users,
    Eye, ShoppingBag, ChevronDown, ChevronRight, Lock,
    FileText, SlidersHorizontal,
} from 'lucide-vue-next';
import ActionMenuDropdown from '@/Components/ActionMenuDropdown.vue';
import { formatDate, formatDayName, todayJakartaYmd } from '@/utils/date';
import { formatBox, formatCurrency } from '@/utils/number';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import ChartModeToggle from '@/Components/ChartModeToggle.vue';
import AsyncInteractiveChart from '@/Components/AsyncInteractiveChart.vue';
import DailyAnalysisDetailModal from '@/Components/Ads/DailyAnalysisDetailModal.vue';
import DailyAnalysisMetricModal from '@/Components/Ads/DailyAnalysisMetricModal.vue';
import DailyAnalysisBatchModal from '@/Components/Ads/DailyAnalysisBatchModal.vue';
import DailyAnalysisAiModal from '@/Components/Ads/DailyAnalysisAiModal.vue';
import BoxStatusPills from '@/Components/BoxStatusPills.vue';
import { adPlatformMeta } from '@/utils/badges';
import { useClientPagination } from '@/composables/useClientPagination';
import {
    formatFullCurrency,
    chartLegendOptions,
    chartTooltipOptions,
    currencyYAxisOptions,
    countYAxisOptions,
    categoryXAxisOptions,
    baseChartLayoutPadding,
} from '@/utils/chart';

const props = defineProps<{
    metrics: any[];
    snapshots?: Record<string, any>;
    advertisers?: any[];
    advertiserStats?: any[];
    stats?: {
        totalSpendBeforeTax: number;
        totalTaxAmount: number;
        totalSpendWithTax: number;
        totalChats: number;
        avgCpl: number;
        totalOrders?: number;
        totalBox?: number;
        deliveredBox?: number;
        inProcessBox?: number;
        returnBox?: number;
        totalGrossRevenue?: number;
        totalCogs?: number;
        productMarginPercent?: number;
        totalGrossProfit: number;
        totalNetProfit: number;
        roas?: number;
        verifiedCount: number;
        totalDays: number;
        totalEntries?: number;
    };
    chartData?: {
        labels: string[];
        spend: number[];
        chats: number[];
        revenue?: number[];
        netProfit: number[];
    };
    teams: any[];
    platforms: any[];
    filters: {
        start_date: string;
        end_date: string;
        team_id: any;
        advertiser_id?: any;
    };
    permissions?: {
        can_manage_all_data?: boolean;
        can_input_ads?: boolean;
        can_edit_ads?: boolean;
        can_delete_ads?: boolean;
        can_verify_ads?: boolean;
        lock_advertiser_to_self?: boolean;
        role_summary?: string;
    };
    aiConfig?: {
        provider: string;
        default_model: string;
        has_api_key: boolean;
        curated_models: Array<{ id: string; label: string }>;
    };
}>();

const page = usePage();
const currentUserId = computed<number>(() => Number((page.props as any).auth?.user?.id || 0));
const effectivePermissions = computed(() => props.permissions || (page.props as any).auth?.permissions || {});
const canInputAds = computed(() => Boolean(effectivePermissions.value?.can_input_ads));
const canEditAds = computed(() => Boolean(effectivePermissions.value?.can_edit_ads));
const canDeleteAds = computed(() => Boolean(effectivePermissions.value?.can_delete_ads));
const canVerifyAds = computed(() => Boolean(effectivePermissions.value?.can_verify_ads));
const lockAdvToSelf = computed(() => Boolean(effectivePermissions.value?.lock_advertiser_to_self));
const showAdsChart = ref(false);
const showMobileFilters = ref(false);

const activeTeamLabel = computed(() => {
    const id = selectedTeamId.value;
    if (!id) return 'Semua Tim';
    const found = (props.teams || []).find((t: any) => String(t.id) === String(id));
    return found?.name || 'Tim Aktif';
});

const selectableAdvertisers = computed(() => {
    const list = props.advertisers || [];
    if (lockAdvToSelf.value) {
        const selfItem = list.filter((a: any) => Number(a.id) === currentUserId.value);
        if (selfItem.length > 0) return selfItem;
        const authUser = (page.props as any).auth?.user;
        return authUser ? [{ id: authUser.id, name: authUser.name }] : [];
    }
    return list;
});

const showModal = ref(false);
const editingMetricPayload = ref<{
    team_id: any;
    advertiser_user_id: any;
    metric_date: string;
    ad_platform_id: any;
    spend_before_tax: number;
    tax_percent: number;
    total_chats: number;
} | null>(null);
const showBatchModal = ref(false);
const showDetailModal = ref(false);
const detailPayload = ref<any>(null);
const showAiModal = ref(false);

function openAiModal() {
    if (!canInputAds.value) return;
    showAiModal.value = true;
}

// Expand More state for CS table (default tidak expand; saat dibuka tampil 2 CS dan Expand More muncul jika > 2 CS)
const expandedAdvIds = ref<Record<string, boolean>>({});
const expandedCsMoreIds = ref<Record<string, boolean>>({});

function toggleAdvExpand(advId: any) {
    const key = String(advId || 'none');
    expandedAdvIds.value[key] = !expandedAdvIds.value[key];
}

function isAdvSectionOpen(advId: any): boolean {
    const key = String(advId || 'none');
    return !!expandedAdvIds.value[key];
}

function toggleCsExpandMore(advId: any) {
    const key = String(advId || 'none');
    expandedCsMoreIds.value[key] = !expandedCsMoreIds.value[key];
}

function isCsExpandedMore(advId: any): boolean {
    const key = String(advId || 'none');
    return !!expandedCsMoreIds.value[key];
}

function getVisibleCsList(adv: any): any[] {
    const list = adv?.cs_breakdown || [];
    if (list.length <= 2 || isCsExpandedMore(adv?.advertiser_id)) {
        return list;
    }
    return list.slice(0, 2);
}

// Pagination (limit 20 data default, pilihan 20 / 50 / 100 untuk tabel Log Harian)
const {
    pageSize,
    currentPage,
    totalPages,
    paginatedItems: paginatedMetrics,
    from: paginatedStart,
    to: paginatedEnd,
} = useClientPagination(() => props.metrics || [], 20);

const startDate = ref(props.filters.start_date);
const endDate = ref(props.filters.end_date);
const selectedTeamId = ref(props.filters.team_id || (props.teams[0]?.id || ''));
const selectedAdvertiserId = ref(props.filters.advertiser_id || '');

function formatHandlingMode(mode?: string): string {
    if (mode === 'self_cs') return 'Adv + Balas Chat Sendiri';
    if (mode === 'dedicated_cs') return 'Pakai CS Sendiri';
    return 'Pakai CS Tim';
}

function resolveDefaultAdvertiserId(): any {
    if (lockAdvToSelf.value && currentUserId.value) {
        return currentUserId.value;
    }
    return selectedAdvertiserId.value || selectableAdvertisers.value[0]?.id || '';
}

function openBatchModal() {
    if (!canInputAds.value) return;
    showBatchModal.value = true;
}

function applyFilter() {
    router.get(route('ads.daily-analysis'), {
        team_id: selectedTeamId.value || undefined,
        advertiser_id: selectedAdvertiserId.value || undefined,
        start_date: startDate.value,
        end_date: endDate.value,
    }, {
        only: ['metrics', 'snapshots', 'advertisers', 'advertiserStats', 'stats', 'chartData', 'filters', 'permissions'],
        preserveState: true,
        preserveScroll: true,
    });
}

function openCreateModal(dateStr?: string, metric?: any) {
    if (metric) {
        if (!canEditAds.value) return;
        editingMetricPayload.value = {
            team_id: metric.team_id,
            advertiser_user_id: metric.advertiser_user_id || '',
            metric_date: typeof metric.metric_date === 'string' ? metric.metric_date.split('T')[0] : metric.metric_date,
            ad_platform_id: metric.ad_platform_id || props.platforms[0]?.id,
            spend_before_tax: metric.spend_before_tax,
            tax_percent: metric.tax_percent ?? 1,
            total_chats: metric.total_chats,
        };
    } else {
        if (!canInputAds.value) return;
        editingMetricPayload.value = {
            team_id: selectedTeamId.value || props.teams[0]?.id,
            advertiser_user_id: resolveDefaultAdvertiserId(),
            metric_date: dateStr || todayJakartaYmd(),
            ad_platform_id: props.platforms[0]?.id || '',
            spend_before_tax: 0,
            tax_percent: 1,
            total_chats: 0,
        };
    }
    showModal.value = true;
}

const showDeleteModal = ref(false);
const deletingMetric = ref<any>(null);
const deletingMetricBusy = ref(false);

function requestDeleteMetric(metric: any) {
    if (!canDeleteAds.value) return;
    deletingMetric.value = metric;
    showDeleteModal.value = true;
}

function confirmDeleteMetric() {
    if (!canDeleteAds.value || !deletingMetric.value || deletingMetricBusy.value) return;
    deletingMetricBusy.value = true;
    router.delete(route('ads.daily-analysis.destroy', deletingMetric.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            deletingMetric.value = null;
        },
        onFinish: () => {
            deletingMetricBusy.value = false;
        },
    });
}

function openDetailModal(item: any, mode: 'daily' | 'advertiser') {
    if (mode === 'daily') {
        detailPayload.value = {
            mode: 'daily',
            title: item.advertiser?.name || item.team?.name || activeTeamLabel.value,
            subtitle: `${formatDate(item.metric_date)} (${formatDayName(item.metric_date)})`,
            spend_before_tax: Number(item.spend_before_tax || 0),
            tax_amount: Number(item.tax_amount || 0),
            total_spend_with_tax: Number(item.total_spend_with_tax || 0),
            total_chats: Number(item.total_chats || 0),
            cpl: Number(item.cost_per_chat || 0),
            sales_detail: item.sales_detail || { summary: {}, product_breakdown: [], orders: [] },
        };
    } else {
        const tierText = item.cogs_tier === 'entry_dealer'
            ? 'Entry Dealer • Ketua Tim'
            : (item.is_junior_dealer ? 'Junior Dealer • Modal Sendiri' : 'Tagihan JD • Advertiser');
        detailPayload.value = {
            mode: 'advertiser',
            title: item.name,
            subtitle: `Rekap Periode: ${formatDate(startDate.value)} s/d ${formatDate(endDate.value)} • ${formatHandlingMode(item.handling_mode)} • Tarif ${tierText}`,
            spend_before_tax: Number(item.spend_before_tax || 0),
            tax_amount: Number(item.tax_amount || 0),
            total_spend_with_tax: Number(item.total_spend_with_tax || 0),
            total_chats: Number(item.total_chats || 0),
            cpl: Number(item.avg_cpl || 0),
            sales_detail: item.sales_detail || { summary: {}, product_breakdown: [], orders: [] },
        };
    }
    showDetailModal.value = true;
}

function toggleVerify(metricId: number) {
    if (!canVerifyAds.value) return;
    router.patch(route('ads.daily-analysis.verify', metricId), {}, {
        preserveScroll: true,
    });
}

const trendChartConfig = computed(() => {
    const cd = props.chartData;
    return {
        data: {
            labels: cd?.labels || [],
            datasets: [
                {
                    label: 'Spend Iklan + PPN',
                    data: cd?.spend || [],
                    backgroundColor: 'rgba(79, 70, 229, 0.72)',
                    borderColor: '#4338ca',
                    borderWidth: 1.5,
                    borderRadius: 6,
                    maxBarThickness: 30,
                    yAxisID: 'yCurrency',
                    order: 2,
                },
                {
                    label: 'Net Profit Finansial',
                    data: cd?.netProfit || [],
                    type: 'line' as const,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.14)',
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointHoverRadius: 7,
                    pointBackgroundColor: '#059669',
                    fill: true,
                    tension: 0.28,
                    yAxisID: 'yCurrency',
                    order: 1,
                },
                {
                    label: 'Leads Chat Masuk',
                    data: cd?.chats || [],
                    type: 'line' as const,
                    borderColor: '#0284c7',
                    backgroundColor: '#0284c7',
                    borderWidth: 2,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    yAxisID: 'yChats',
                    order: 0,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            layout: baseChartLayoutPadding(),
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: chartLegendOptions('top'),
                tooltip: chartTooltipOptions((ctx) => {
                    if (ctx.datasetIndex === 2) {
                        return ` ${ctx.dataset.label}: ${ctx.raw} chat`;
                    }
                    return ` ${ctx.dataset.label}: ${formatFullCurrency(Number(ctx.raw))}`;
                }),
            },
            scales: {
                yCurrency: currencyYAxisOptions('left'),
                yChats: countYAxisOptions('right', ' chat'),
                x: categoryXAxisOptions(),
            },
        },
    };
});
</script>

<template>
    <Head title="Spend Iklan Harian & Analisa Chat" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Input Spend Iklan Harian &amp; Analisa Chat
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Input spend iklan harian per advertiser dengan PPN default 1%, penjualan, untung &amp; margin produk
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto" v-if="canInputAds">
                    <ActionMenuDropdown label="Opsi Input">
                        <template #default="{ close }">
                            <button
                                type="button"
                                @click="close(); openAiModal()"
                                role="menuitem"
                                class="w-full min-h-[40px] flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-semibold text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 transition cursor-pointer"
                            >
                                <FileText class="w-3.5 h-3.5 text-indigo-600" aria-hidden="true" />
                                <span>Paste Chat / AI Iklan</span>
                            </button>
                            <button
                                type="button"
                                @click="close(); openBatchModal()"
                                role="menuitem"
                                class="w-full min-h-[40px] flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-semibold text-slate-700 hover:bg-emerald-50 hover:text-emerald-700 transition cursor-pointer"
                            >
                                <Layers class="w-3.5 h-3.5 text-emerald-600" aria-hidden="true" />
                                <span>Input Batch Iklan</span>
                            </button>
                        </template>
                    </ActionMenuDropdown>

                    <button
                        type="button"
                        @click="openCreateModal()"
                        class="min-h-[44px] sm:min-h-[38px] bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-4 py-2 rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>Catat Spend</span>
                    </button>
                </div>
                <div v-else class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 border border-slate-200 text-xs text-slate-600 font-semibold">
                    <Lock class="w-3.5 h-3.5 text-slate-500" />
                    <span>Mode Lihat • Khusus Advertiser / Finance / Ketua Tim</span>
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <!-- Filter Bar (Drawer di Mobile + 1 Baris di Desktop + Toggle Grafik) -->
            <div class="bg-white p-3.5 rounded-2xl border border-slate-200 shadow-2xs space-y-3">
                <div class="flex items-center justify-between gap-2 md:hidden">
                    <MetaDateRangePicker
                        v-model:start-date="startDate"
                        v-model:end-date="endDate"
                        align="left"
                        @apply="applyFilter"
                    />
                    <button
                        type="button"
                        @click="showMobileFilters = !showMobileFilters"
                        :aria-expanded="showMobileFilters"
                        class="min-h-[44px] inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 cursor-pointer shrink-0"
                    >
                        <SlidersHorizontal class="w-4 h-4 text-indigo-600" aria-hidden="true" />
                        <span>{{ showMobileFilters ? 'Tutup' : 'Filter' }}</span>
                    </button>
                </div>

                <div :class="showMobileFilters ? 'flex flex-wrap items-end justify-between gap-3' : 'hidden md:flex flex-wrap items-end justify-between gap-3'">
                    <div class="flex flex-wrap items-end gap-3 w-full md:w-auto">
                        <div class="flex-1 sm:flex-initial">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Tim</label>
                            <select v-model="selectedTeamId" @change="applyFilter" class="w-full min-h-[44px] md:min-h-0 text-xs rounded-xl border-slate-300 py-2 px-3">
                                <option value="">Semua Tim</option>
                                <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
                            </select>
                        </div>

                        <div class="flex-1 sm:flex-initial">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Advertiser</label>
                            <select v-model="selectedAdvertiserId" @change="applyFilter" class="w-full min-h-[44px] md:min-h-0 text-xs rounded-xl border-slate-300 py-2 px-3">
                                <option value="">Semua Advertiser ({{ advertisers?.length || 0 }})</option>
                                <option v-for="adv in (advertisers || [])" :key="adv.id" :value="adv.id">
                                    {{ adv.name }} ({{ adv.team_role === 'leader' ? 'Ketua Tim' : (adv.is_junior_dealer ? 'JD' : 'Adv') }})
                                </option>
                            </select>
                        </div>

                        <div class="hidden md:block">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Periode Tanggal</label>
                            <MetaDateRangePicker
                                v-model:start-date="startDate"
                                v-model:end-date="endDate"
                                align="left"
                                @apply="applyFilter"
                            />
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="showAdsChart = !showAdsChart"
                        :aria-expanded="showAdsChart"
                        class="min-h-[42px] md:min-h-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold border transition cursor-pointer"
                        :class="showAdsChart
                            ? 'bg-indigo-50 text-indigo-700 border-indigo-200 hover:bg-indigo-100'
                            : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                    >
                        <BarChart3 class="w-4 h-4 shrink-0" aria-hidden="true" />
                        <span>{{ showAdsChart ? 'Tutup Grafik' : 'Lihat Grafik Tren' }}</span>
                    </button>
                </div>
            </div>

            <!-- Summary KPI Metric Cards (4 Kartu Utama yang Lega) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Card 1: Total Spend Iklan (+PPN) -->
                <div class="om-kpi-card border-t-violet-500 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Total Spend Iklan</span>
                        <div class="p-2 bg-violet-50 text-violet-600 rounded-xl">
                            <Wallet class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-xl font-black text-violet-700 font-mono">
                            {{ formatCurrency(stats?.totalSpendWithTax || 0) }}
                        </div>
                        <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100">
                            Dasar {{ formatCurrency(stats?.totalSpendBeforeTax || 0) }} &bull; PPN {{ formatCurrency(stats?.totalTaxAmount || 0) }}
                        </div>
                        <div class="text-[11px] text-slate-500 mt-0.5">
                            {{ stats?.totalDays || 0 }} hari ({{ stats?.totalEntries || 0 }} entri)
                        </div>
                    </div>
                </div>

                <!-- Card 2: Omset Penjualan & Box -->
                <div class="om-kpi-card border-t-indigo-500 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Omset Penjualan</span>
                        <div class="p-2 bg-indigo-50 text-indigo-600 rounded-xl">
                            <ShoppingBag class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-xl font-black text-slate-900 font-mono">
                            {{ formatCurrency(stats?.totalGrossRevenue || 0) }}
                        </div>
                        <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100">
                            {{ stats?.totalOrders || 0 }} Order ({{ formatBox(stats?.totalBox) }} Box) &bull; <strong class="text-indigo-700">ROAS {{ stats?.roas || 0 }}x</strong>
                        </div>
                        <BoxStatusPills
                            :delivered="stats?.deliveredBox"
                            :in-process="stats?.inProcessBox"
                            :returned="stats?.returnBox"
                            compact
                            class="mt-1.5"
                        />
                    </div>
                </div>

                <!-- Card 3: Chat Leads & CPL -->
                <div class="om-kpi-card border-t-sky-500 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Chat Leads &amp; CPL</span>
                        <div class="p-2 bg-sky-50 text-sky-600 rounded-xl">
                            <MessageSquare class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-xl font-black text-sky-700 font-mono">
                            {{ (stats?.totalChats || 0).toLocaleString('id-ID') }} Chat
                        </div>
                        <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100">
                            Rata-rata <strong class="font-mono text-slate-800">{{ formatCurrency(stats?.avgCpl || 0) }}</strong> per chat
                        </div>
                    </div>
                </div>

                <!-- Card 4: Net Profit & Margin -->
                <div class="om-kpi-card flex flex-col justify-between" :class="(stats?.totalNetProfit || 0) >= 0 ? 'border-t-emerald-500' : 'border-t-rose-500'">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Net Profit Bersih</span>
                        <div class="p-2 rounded-xl" :class="(stats?.totalNetProfit || 0) >= 0 ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'">
                            <DollarSign class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-xl font-black font-mono" :class="(stats?.totalNetProfit || 0) >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                            {{ formatCurrency(stats?.totalNetProfit || 0) }}
                        </div>
                        <div class="text-xs text-slate-600 mt-1.5 pt-2 border-t border-slate-100">
                            Laba Kotor {{ formatCurrency(stats?.totalGrossProfit || 0) }} &bull; Margin <strong class="text-emerald-700">{{ stats?.productMarginPercent || 0 }}%</strong>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-0.5">
                            Terverifikasi {{ stats?.verifiedCount || 0 }} dari {{ stats?.totalEntries || 0 }} entri
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ringkasan Budget & Performa per Advertiser & CS -->
            <div v-if="advertiserStats && advertiserStats.length" class="om-panel">
                <div class="om-panel-header border-l-4 border-l-amber-500">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 bg-amber-100/80 text-amber-700 rounded-xl">
                            <Users class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">
                                Rekap Spend, Penjualan &amp; CS per Advertiser ({{ activeTeamLabel }})
                            </h3>
                            <p class="text-xs text-slate-600 mt-0.5">Ketuk panah di kiri nama untuk membuka rincian CS penangan.</p>
                        </div>
                    </div>
                </div>

                <!-- Kartu Mobile Rekap Advertiser -->
                <div class="md:hidden p-4 bg-slate-100/70 space-y-3">
                    <div
                        v-for="adv in advertiserStats"
                        :key="`m-adv-${adv.advertiser_id || 'none'}`"
                        class="bg-white rounded-xl border border-slate-200 p-3.5 space-y-3 shadow-2xs"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-extrabold text-sm text-slate-900 truncate">{{ adv.name }}</div>
                                <div class="mt-1 flex flex-wrap items-center gap-1">
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold"
                                        :class="adv.cogs_tier === 'entry_dealer' ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-800'"
                                    >
                                        {{ adv.cogs_tier === 'entry_dealer' ? 'Ketua Tim · Entry Dealer' : (adv.is_junior_dealer ? 'JD · Tagihan JD' : 'Adv · Tagihan JD') }}
                                    </span>
                                    <span class="text-[11px] text-slate-600">{{ formatHandlingMode(adv.handling_mode) }} ({{ adv.cs_breakdown?.length || 0 }} CS)</span>
                                </div>
                            </div>
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-extrabold ring-1 ring-inset shrink-0"
                                :class="(adv.sales_summary?.roas || 0) >= 2.5 ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : ((adv.sales_summary?.roas || 0) >= 1.5 ? 'bg-amber-50 text-amber-800 ring-amber-600/20' : 'bg-rose-50 text-rose-700 ring-rose-600/20')"
                            >
                                ROAS {{ adv.sales_summary?.roas || 0 }}x
                            </span>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div class="om-card-tile">
                                <div class="text-[11px] font-bold text-slate-600">Spend + PPN</div>
                                <div class="font-mono font-bold text-slate-900 mt-0.5">{{ formatCurrency(adv.total_spend_with_tax) }}</div>
                                <div class="text-[11px] text-sky-700 mt-0.5">{{ adv.total_chats }} Chat &middot; CPL {{ formatCurrency(adv.avg_cpl) }}</div>
                            </div>
                            <div class="om-card-tile">
                                <div class="text-[11px] font-bold text-slate-600">Omset &amp; Box</div>
                                <div class="font-mono font-bold text-slate-900 mt-0.5">{{ formatCurrency(adv.sales_summary?.gross_revenue || 0) }}</div>
                                <div class="text-[11px] text-indigo-700 font-semibold mt-0.5">{{ formatBox(adv.sales_summary?.total_box) }} Box ({{ adv.sales_summary?.total_orders || 0 }} ord)</div>
                            </div>
                        </div>

                        <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold font-mono" :class="(adv.sales_summary?.net_profit || 0) >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'">
                                Net {{ formatCurrency(adv.sales_summary?.net_profit || 0) }}
                            </span>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="toggleAdvExpand(adv.advertiser_id)"
                                    class="min-h-[40px] px-2.5 py-1 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-700 cursor-pointer"
                                >
                                    {{ isAdvSectionOpen(adv.advertiser_id) ? 'Tutup CS' : `CS (${adv.cs_breakdown?.length || 0})` }}
                                </button>
                                <button
                                    type="button"
                                    @click="openDetailModal(adv, 'advertiser')"
                                    class="min-h-[40px] inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-bold cursor-pointer"
                                >
                                    <Eye class="w-3.5 h-3.5" aria-hidden="true" />
                                    <span>Detail</span>
                                </button>
                            </div>
                        </div>

                        <div v-if="isAdvSectionOpen(adv.advertiser_id)" class="pt-2 border-t border-indigo-100 space-y-1.5">
                            <div
                                v-for="cs in (adv.cs_breakdown || [])"
                                :key="`m-cs-${cs.cs_user_id}`"
                                class="rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 flex items-center justify-between text-xs"
                            >
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900 truncate">{{ cs.name }}</div>
                                    <div class="text-[11px] text-indigo-700 font-semibold">{{ formatBox(cs.total_box) }} Box ({{ cs.total_orders }} ord)</div>
                                </div>
                                <div class="text-right font-mono shrink-0">
                                    <div class="font-bold text-slate-900">{{ formatCurrency(cs.gross_revenue) }}</div>
                                    <div class="text-[11px] text-emerald-700 font-bold">GP {{ formatCurrency(cs.gross_profit) }}</div>
                                </div>
                            </div>
                            <div v-if="!(adv.cs_breakdown?.length)" class="text-xs text-slate-600 text-center py-2">
                                Belum ada closing CS untuk advertiser ini.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="hidden md:block overflow-x-auto">
                    <table class="om-table text-xs">
                        <thead>
                            <tr>
                                <th class="px-3 py-3 w-10 text-center">CS</th>
                                <th class="px-3 py-3">Advertiser &amp; Pola CS</th>
                                <th class="px-3 py-3 text-right">Spend Harian</th>
                                <th class="px-3 py-3 text-right">Total Iklan + PPN</th>
                                <th class="px-3 py-3 text-center">Chat & CPL</th>
                                <th class="px-3 py-3 text-right">Penjualan • Omset</th>
                                <th class="px-3 py-3 text-right">Margin Produk</th>
                                <th class="px-3 py-3 text-right">Untung Bersih</th>
                                <th class="px-3 py-3 text-center">ROAS</th>
                                <th class="px-3 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="adv in advertiserStats" :key="adv.advertiser_id || 'none'">
                                <tr>
                                    <td class="px-3 py-2.5 text-center">
                                        <button
                                            @click="toggleAdvExpand(adv.advertiser_id)"
                                            type="button"
                                            :title="isAdvSectionOpen(adv.advertiser_id) ? 'Sembunyikan tabel CS' : 'Tampilkan tabel CS'"
                                            class="inline-flex items-center justify-center w-7 h-7 rounded-lg border transition cursor-pointer"
                                            :class="isAdvSectionOpen(adv.advertiser_id) ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-indigo-50 hover:text-indigo-700 hover:border-indigo-200'"
                                        >
                                            <ChevronDown v-if="isAdvSectionOpen(adv.advertiser_id)" class="w-4 h-4" />
                                            <ChevronRight v-else class="w-4 h-4" />
                                        </button>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <div class="font-bold text-slate-900">{{ adv.name }}</div>
                                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                            <span
                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold"
                                                :class="adv.cogs_tier === 'entry_dealer' ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-800'"
                                            >
                                                {{ adv.cogs_tier === 'entry_dealer' ? 'Ketua · Entry Dealer' : (adv.is_junior_dealer ? 'JD · Tagihan JD' : 'Adv · Tagihan JD') }}
                                            </span>
                                            <span class="text-[11px] text-slate-600">
                                                {{ formatHandlingMode(adv.handling_mode) }} ({{ adv.cs_breakdown?.length || 0 }} CS)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono text-slate-700">{{ formatCurrency(adv.spend_before_tax || 0) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">
                                        <div class="font-bold text-slate-900">{{ formatCurrency(adv.total_spend_with_tax) }}</div>
                                        <div class="text-[10px] text-slate-400">
                                            PPN: {{ formatCurrency(adv.tax_amount || 0) }}
                                        </div>
                                    </td>
                                    <td class="px-3 py-2.5 text-center">
                                        <div class="font-bold text-sky-700">{{ adv.total_chats }} Chat</div>
                                        <div class="text-[10px] font-mono text-slate-400">CPL: {{ formatCurrency(adv.avg_cpl) }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono">
                                        <div class="font-bold text-slate-900">{{ formatCurrency(adv.sales_summary?.gross_revenue || 0) }}</div>
                                        <div class="text-[10px] text-slate-500 font-sans">{{ adv.sales_summary?.total_orders || 0 }} Order ({{ formatBox(adv.sales_summary?.total_box) }} Box)</div>
                                        <BoxStatusPills
                                            :delivered="adv.sales_summary?.delivered_box"
                                            :in-process="adv.sales_summary?.in_process_box"
                                            :returned="adv.sales_summary?.return_box"
                                            compact
                                            align="right"
                                            class="mt-1 font-sans"
                                        />
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono">
                                        <div class="font-bold text-emerald-700">{{ adv.sales_summary?.product_margin_percent || 0 }}%</div>
                                        <div class="text-[10px] text-slate-400">{{ formatCurrency(adv.sales_summary?.product_margin_rp || 0) }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono">
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-extrabold" :class="(adv.sales_summary?.net_profit || 0) >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'">
                                            {{ formatCurrency(adv.sales_summary?.net_profit || 0) }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 text-center">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-extrabold ring-1 ring-inset"
                                            :class="(adv.sales_summary?.roas || 0) >= 2.5 ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : ((adv.sales_summary?.roas || 0) >= 1.5 ? 'bg-amber-50 text-amber-700 ring-amber-600/20' : 'bg-rose-50 text-rose-700 ring-rose-600/20')"
                                        >
                                            {{ adv.sales_summary?.roas || 0 }}x
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                        <button
                                            @click="openDetailModal(adv, 'advertiser')"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100 font-bold text-[11px] transition cursor-pointer"
                                        >
                                            <Eye class="w-3.5 h-3.5" />
                                            <span>Detail</span>
                                        </button>
                                    </td>
                                </tr>

                                <!-- CS Breakdown Sub-Row (Default shows 2 CS, Expand More appears if > 2 CS) -->
                                <tr v-if="isAdvSectionOpen(adv.advertiser_id)" class="bg-indigo-50/20">
                                    <td colspan="10" class="px-6 py-2.5 border-l-4 border-l-indigo-400">
                                        <div class="bg-white rounded-xl border border-indigo-100/80 shadow-2xs overflow-hidden">
                                            <div class="px-3.5 py-1.5 bg-slate-50/90 border-b border-slate-100 flex items-center justify-between">
                                                <span class="text-[11px] font-bold text-slate-700">
                                                    CS Penangan: {{ adv.name }}
                                                    <span class="text-slate-600 font-normal">
                                                        ({{ getVisibleCsList(adv).length }} dari {{ adv.cs_breakdown?.length || 0 }} CS)
                                                    </span>
                                                </span>
                                                <span class="text-[10px] text-indigo-600 font-semibold">
                                                    {{ formatHandlingMode(adv.handling_mode) }}
                                                </span>
                                            </div>
                                            <table class="w-full text-left text-[11px] text-slate-600">
                                                <thead class="bg-slate-50/60 text-[10px] font-bold uppercase text-slate-400 border-b border-slate-100">
                                                    <tr>
                                                        <th class="px-3 py-1.5">Nama CS</th>
                                                        <th class="px-3 py-1.5 text-center">Order Closing</th>
                                                        <th class="px-3 py-1.5 text-center">Retur</th>
                                                        <th class="px-3 py-1.5 text-center">Total Box</th>
                                                        <th class="px-3 py-1.5 text-right">Omset Penjualan</th>
                                                        <th class="px-3 py-1.5 text-right">Gross Profit</th>
                                                        <th class="px-3 py-1.5 text-center">Margin Produk</th>
                                                        <th class="px-3 py-1.5 text-center">Porsi Omset</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-100">
                                                    <tr v-for="cs in getVisibleCsList(adv)" :key="cs.cs_user_id" class="hover:bg-slate-50">
                                                        <td class="px-3 py-1.5">
                                                            <div class="flex items-center gap-1.5">
                                                                <span class="font-bold text-slate-900">{{ cs.name }}</span>
                                                                <span class="text-[10px] font-mono text-slate-400">({{ cs.cs_code }})</span>
                                                                <span v-if="cs.is_self_cs" class="px-1.5 py-0.5 rounded bg-purple-100 text-purple-800 text-[9px] font-bold">
                                                                    Adv + CS Mandiri
                                                                </span>
                                                            </div>
                                                        </td>
                                                        <td class="px-3 py-1.5 text-center font-bold text-slate-900">{{ cs.total_orders }} Order</td>
                                                        <td class="px-3 py-1.5 text-center" :class="cs.return_orders > 0 ? 'text-rose-600 font-bold' : 'text-slate-400'">
                                                            {{ cs.return_orders }}
                                                        </td>
                                                        <td class="px-3 py-1.5 text-center font-bold text-indigo-600">
                                                            <div>{{ formatBox(cs.total_box) }} Box</div>
                                                            <BoxStatusPills
                                                                :delivered="cs.delivered_box"
                                                                :in-process="cs.in_process_box"
                                                                :returned="cs.return_box"
                                                                compact
                                                                align="center"
                                                                class="mt-1"
                                                            />
                                                        </td>
                                                        <td class="px-3 py-1.5 text-right font-mono font-semibold text-slate-900">{{ formatCurrency(cs.gross_revenue) }}</td>
                                                        <td class="px-3 py-1.5 text-right font-mono font-bold text-emerald-600">{{ formatCurrency(cs.gross_profit) }}</td>
                                                        <td class="px-3 py-1.5 text-center font-mono font-bold text-emerald-700">{{ cs.product_margin_percent }}%</td>
                                                        <td class="px-3 py-1.5 text-center">
                                                            <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 font-bold text-[10px]">
                                                                {{ cs.share_percent }}%
                                                            </span>
                                                        </td>
                                                    </tr>
                                                    <tr v-if="!adv.cs_breakdown || adv.cs_breakdown.length === 0">
                                                        <td colspan="8" class="px-3 py-3 text-center text-slate-400">
                                                            Belum ada order closing CS untuk advertiser ini pada periode filter.
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>

                                            <!-- Expand More Footer (only appears when CS count > 2) -->
                                            <div v-if="(adv.cs_breakdown?.length || 0) > 2" class="px-3 py-1.5 bg-slate-50/80 border-t border-slate-100 flex justify-center">
                                                <button
                                                    @click="toggleCsExpandMore(adv.advertiser_id)"
                                                    type="button"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-[11px] font-bold text-indigo-700 hover:bg-indigo-100/70 transition cursor-pointer"
                                                >
                                                    <ChevronDown v-if="!isCsExpandedMore(adv.advertiser_id)" class="w-3.5 h-3.5" />
                                                    <ChevronRight v-else class="w-3.5 h-3.5 rotate-[-90deg]" />
                                                    <span>
                                                        {{ isCsExpandedMore(adv.advertiser_id)
                                                            ? 'Tutup (Tampilkan 2 CS)'
                                                            : `Expand More (+${adv.cs_breakdown.length - 2} CS lainnya)`
                                                        }}
                                                    </span>
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Interactive Chart Section (Collapsible) -->
            <div v-if="showAdsChart" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-2xs">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between pb-4 border-b border-slate-100 gap-2">
                    <div class="flex items-center gap-2">
                        <div class="p-2 bg-indigo-50 text-indigo-600 rounded-lg">
                            <BarChart3 class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-800">Tren Harian: Realisasi Iklan vs Leads Chat vs Net Profit</h3>
                            <p class="text-xs text-slate-400">Analisa korelasi antara biaya iklan (+PPN), volume leads chat masuk, dan laba bersih</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-medium text-slate-500 bg-slate-100 px-3 py-1 rounded-full w-fit">
                            Rentang: {{ formatDate(startDate) }} s/d {{ formatDate(endDate) }}
                        </span>
                        <ChartModeToggle />
                    </div>
                </div>
                <div class="mt-4 relative h-80">
                    <Deferred :data="['chartData', 'snapshots']">
                        <template #fallback>
                            <div class="h-full w-full rounded-xl bg-slate-100/80 animate-pulse flex flex-col items-center justify-center gap-2 text-xs text-slate-400">
                                <div class="w-8 h-8 rounded-full border-2 border-indigo-200 border-t-indigo-600 animate-spin" />
                                <span>Memuat grafik tren iklan &amp; profit...</span>
                            </div>
                        </template>
                        <AsyncInteractiveChart
                            v-if="chartData && chartData.labels && chartData.labels.length"
                            type="bar"
                            :data="trendChartConfig.data"
                            :options="trendChartConfig.options"
                        />
                        <div v-else class="flex flex-col items-center justify-center h-full text-slate-400 text-xs">
                            <BarChart3 class="w-10 h-10 stroke-[1.5] text-slate-300 mb-2" />
                            <span>Belum ada data grafik untuk ditampilkan pada filter ini.</span>
                        </div>
                    </Deferred>
                </div>
            </div>

            <!-- Daily Table Grid (8 spacious human-readable columns, limit 20/50/100) -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">
                            Log Harian Spend Iklan, Penjualan &amp; Margin Produk
                        </h3>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Tampil {{ pageSize }} data per halaman (opsi 20 / 50 / 100 di bagian bawah).
                        </p>
                    </div>
                </div>

                <!-- Kartu Mobile Log Harian Spend Iklan -->
                <div class="md:hidden p-4 bg-slate-100/70 space-y-3">
                    <div
                        v-for="m in paginatedMetrics"
                        :key="`m-log-${m.id}`"
                        class="bg-white rounded-xl border border-slate-200 p-3.5 space-y-2.5 shadow-2xs"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-bold text-sm text-slate-900 truncate">{{ m.advertiser?.name || m.team?.name }}</div>
                                <div class="text-xs text-slate-600 mt-0.5">
                                    {{ formatDate(m.metric_date) }} &middot; {{ adPlatformMeta(m.platform?.code || m.platform?.name).label }}
                                </div>
                            </div>
                            <button
                                v-if="canVerifyAds"
                                type="button"
                                @click="toggleVerify(m.id)"
                                class="min-h-[36px] inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold rounded-full ring-1 ring-inset cursor-pointer shrink-0"
                                :class="m.verified_by_accounting_at ? 'bg-emerald-50 text-emerald-800 ring-emerald-600/30' : 'bg-slate-100 text-slate-700 ring-slate-300'"
                            >
                                {{ m.verified_by_accounting_at ? 'Verified' : 'Unverified' }}
                            </button>
                            <span
                                v-else
                                class="inline-flex items-center px-2.5 py-1 text-[11px] font-bold rounded-full ring-1 ring-inset shrink-0"
                                :class="m.verified_by_accounting_at ? 'bg-emerald-50 text-emerald-800 ring-emerald-600/30' : 'bg-slate-100 text-slate-600 ring-slate-200'"
                            >
                                {{ m.verified_by_accounting_at ? 'Verified' : 'Unverified' }}
                            </span>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div class="om-card-tile">
                                <div class="text-[11px] font-bold text-slate-600">Spend + PPN</div>
                                <div class="font-mono font-bold text-slate-900 mt-0.5">{{ formatCurrency(m.total_spend_with_tax) }}</div>
                                <div class="text-[11px] text-indigo-700 mt-0.5">{{ m.total_chats }} Chat &middot; CPL {{ formatCurrency(m.cost_per_chat) }}</div>
                            </div>
                            <div class="om-card-tile">
                                <div class="text-[11px] font-bold text-slate-600">Omset &amp; Net</div>
                                <div class="font-mono font-bold text-slate-900 mt-0.5">{{ formatCurrency(m.sales_summary?.gross_revenue || 0) }}</div>
                                <div class="text-[11px] font-mono font-bold mt-0.5" :class="(m.sales_summary?.net_profit || 0) >= 0 ? 'text-emerald-700' : 'text-rose-700'">
                                    Net {{ formatCurrency(m.sales_summary?.net_profit || 0) }}
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                            <span class="text-xs text-slate-600">{{ formatBox(m.sales_summary?.total_box) }} Box &middot; ROAS <strong>{{ m.sales_summary?.roas || 0 }}x</strong></span>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="openDetailModal(m, 'daily')"
                                    class="min-h-[40px] inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-bold cursor-pointer"
                                >
                                    <Eye class="w-3.5 h-3.5" aria-hidden="true" />
                                    <span>Detail</span>
                                </button>
                                <button
                                    v-if="canEditAds"
                                    type="button"
                                    @click="openCreateModal(m.metric_date, m)"
                                    class="min-h-[40px] px-2.5 py-1 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 cursor-pointer"
                                >
                                    Edit
                                </button>
                                <button
                                    v-if="canDeleteAds"
                                    type="button"
                                    @click="requestDeleteMetric(m)"
                                    aria-label="Hapus spend iklan"
                                    class="min-h-[40px] min-w-[40px] inline-flex items-center justify-center rounded-lg text-rose-700 bg-rose-50 cursor-pointer"
                                >
                                    <Trash2 class="w-4 h-4" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-if="paginatedMetrics.length === 0" class="text-center py-10 text-xs text-slate-600 bg-white rounded-xl border border-slate-200">
                        Belum ada data input iklan harian pada rentang tanggal ini.
                    </div>
                </div>

                <div class="hidden md:block overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">Tanggal</th>
                                <th class="px-4 py-3.5">Advertiser</th>
                                <th class="px-4 py-3.5 text-right">Spend &amp; Total Iklan + PPN</th>
                                <th class="px-4 py-3.5 text-center">Chat &amp; CPL</th>
                                <th class="px-4 py-3.5 text-right">Omset &amp; Margin Produk</th>
                                <th class="px-4 py-3.5 text-right">Gross &amp; Net Profit</th>
                                <th class="px-4 py-3.5 text-center">Verifikasi</th>
                                <th class="px-4 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in paginatedMetrics" :key="m.id">
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatDate(m.metric_date) }}</div>
                                    <div class="text-xs text-slate-400 capitalize">{{ formatDayName(m.metric_date) }}</div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-slate-900">{{ m.advertiser?.name || m.team?.name }}</div>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        <span
                                            v-if="m.platform"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold ring-1 ring-inset"
                                            :class="adPlatformMeta(m.platform?.code || m.platform?.name).badgeClass"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full" :class="adPlatformMeta(m.platform?.code || m.platform?.name).dotClass"></span>
                                            <span>{{ adPlatformMeta(m.platform?.code || m.platform?.name).label }}</span>
                                        </span>
                                        <span class="text-xs text-slate-400">{{ m.team?.name }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatCurrency(m.total_spend_with_tax) }}</div>
                                    <div class="text-xs text-slate-500 font-sans mt-0.5">
                                        Spend: {{ formatCurrency(m.spend_before_tax) }} • +PPN {{ Number(m.tax_percent) }}%
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="font-bold text-indigo-600">{{ m.total_chats }} Chat</div>
                                    <div class="text-xs font-mono text-slate-500">CPL: {{ formatCurrency(m.cost_per_chat) }}</div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatCurrency(m.sales_summary?.gross_revenue || 0) }}</div>
                                    <div class="text-xs text-slate-500 font-sans mt-0.5">
                                        {{ m.sales_summary?.total_orders || 0 }} Order ({{ formatBox(m.sales_summary?.total_box) }} Box)
                                        • <span class="font-bold text-emerald-700">{{ m.sales_summary?.product_margin_percent || 0 }}%</span>
                                    </div>
                                    <BoxStatusPills
                                        :delivered="m.sales_summary?.delivered_box"
                                        :in-process="m.sales_summary?.in_process_box"
                                        :returned="m.sales_summary?.return_box"
                                        compact
                                        align="right"
                                        class="mt-1 font-sans"
                                    />
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-extrabold ring-1 ring-inset" :class="(m.sales_summary?.net_profit || 0) >= 0 ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-rose-50 text-rose-700 ring-rose-600/20'">
                                        Net: {{ formatCurrency(m.sales_summary?.net_profit || 0) }}
                                    </span>
                                    <div class="text-xs text-slate-500 font-sans mt-1">
                                        GP {{ formatCurrency(m.sales_summary?.gross_profit || 0) }} • ROAS <strong>{{ m.sales_summary?.roas || 0 }}x</strong>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <button
                                        v-if="canVerifyAds"
                                        @click="toggleVerify(m.id)"
                                        :title="m.verified_by_accounting_at ? 'Terverifikasi Akuntansi (Klik untuk batalkan)' : 'Belum Diverifikasi (Klik untuk verifikasi)'"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-bold rounded-full transition ring-1 ring-inset shadow-2xs cursor-pointer"
                                        :class="m.verified_by_accounting_at ? 'bg-emerald-50 text-emerald-800 ring-emerald-600/30 hover:bg-emerald-100' : 'bg-slate-100 text-slate-600 ring-slate-300 hover:bg-slate-200'"
                                    >
                                        <CheckCircle2 v-if="m.verified_by_accounting_at" class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                                        <Clock v-else class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                        <span>{{ m.verified_by_accounting_at ? 'Verified' : 'Unverified' }}</span>
                                    </button>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-bold rounded-full ring-1 ring-inset"
                                        :class="m.verified_by_accounting_at ? 'bg-emerald-50 text-emerald-800 ring-emerald-600/30' : 'bg-slate-100 text-slate-500 ring-slate-200'"
                                    >
                                        <CheckCircle2 v-if="m.verified_by_accounting_at" class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                                        <Clock v-else class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                        <span>{{ m.verified_by_accounting_at ? 'Verified' : 'Unverified' }}</span>
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            @click="openDetailModal(m, 'daily')"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 font-bold text-xs transition cursor-pointer"
                                        >
                                            <Eye class="w-3.5 h-3.5" />
                                            <span>Detail</span>
                                        </button>
                                        <button
                                            v-if="canEditAds"
                                            @click="openCreateModal(m.metric_date, m)"
                                            class="px-2.5 py-1.5 text-xs text-slate-600 hover:text-indigo-700 hover:bg-slate-100 rounded-xl font-semibold transition cursor-pointer"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            v-if="canDeleteAds"
                                            @click="requestDeleteMetric(m)"
                                            title="Hapus Spend Iklan"
                                            class="p-1.5 text-rose-600 hover:bg-rose-50 rounded-xl transition cursor-pointer"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="paginatedMetrics.length === 0">
                                <td colspan="8" class="text-center py-12 text-slate-400">
                                    Belum ada data input iklan harian pada rentang tanggal ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <TablePaginationBar
                    mode="client"
                    :from="paginatedStart"
                    :to="paginatedEnd"
                    :total="metrics.length"
                    :per-page="pageSize"
                    :current-page="currentPage"
                    :total-pages="totalPages"
                    item-label="entri harian"
                    @update:current-page="currentPage = $event"
                    @update:per-page="pageSize = $event"
                />
            </div>
        </div>

        <DailyAnalysisDetailModal
            :show="showDetailModal"
            :detail-payload="detailPayload"
            @close="showDetailModal = false"
        />

        <DailyAnalysisMetricModal
            :show="showModal"
            :teams="teams"
            :selectable-advertisers="selectableAdvertisers"
            :platforms="platforms"
            :lock-adv-to-self="lockAdvToSelf"
            :initial-payload="editingMetricPayload"
            @close="showModal = false"
        />

        <DailyAnalysisBatchModal
            :show="showBatchModal"
            :teams="teams"
            :selectable-advertisers="selectableAdvertisers"
            :platforms="platforms"
            :lock-adv-to-self="lockAdvToSelf"
            :default-team-id="selectedTeamId"
            :default-advertiser-id="resolveDefaultAdvertiserId()"
            @close="showBatchModal = false"
        />

        <DailyAnalysisAiModal
            :show="showAiModal"
            :teams="teams"
            :selectable-advertisers="selectableAdvertisers"
            :platforms="platforms"
            :lock-adv-to-self="lockAdvToSelf"
            :default-team-id="selectedTeamId"
            :default-advertiser-id="resolveDefaultAdvertiserId()"
            :ai-config="aiConfig"
            @close="showAiModal = false"
        />

        <ConfirmModal
            :show="showDeleteModal"
            title="Hapus Data Spend Iklan?"
            :message="deletingMetric ? `Yakin ingin menghapus data spend iklan tanggal ${formatDate(deletingMetric.metric_date)} (${deletingMetric.advertiser?.name || deletingMetric.team?.name || 'Umum Tim'})? Tindakan ini tidak dapat dibatalkan.` : ''"
            confirm-label="Ya, Hapus Data"
            tone="danger"
            :busy="deletingMetricBusy"
            @confirm="confirmDeleteMetric"
            @cancel="showDeleteModal = false"
        />
    </AuthenticatedLayout>
</template>

