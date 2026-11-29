<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Deferred, useForm, router, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import { 
    Plus, Layers, Calendar, CheckCircle2, Clock, Trash2, X, Loader2, 
    Wallet, DollarSign, TrendingUp, MessageSquare, AlertCircle, BarChart3, Users,
    Eye, Package, ShoppingBag, Percent, ChevronDown, ChevronRight, Lock,
    Sparkles, Zap, ClipboardPaste, AlertTriangle
} from 'lucide-vue-next';
import { formatDate, formatDayName } from '@/utils/date';
import { formatBox } from '@/utils/number';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import ChartModeToggle from '@/Components/ChartModeToggle.vue';
import AsyncInteractiveChart from '@/Components/AsyncInteractiveChart.vue';
import PaymentMethodBadge from '@/Components/PaymentMethodBadge.vue';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';
import { adPlatformMeta, courierBadgeMeta, shippingStatusMeta } from '@/utils/badges';
import { useEscapeKey } from '@/composables/useEscapeKey';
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
const showBatchModal = ref(false);
const batchSubmitting = ref(false);
const showDetailModal = ref(false);
const detailPayload = ref<any>(null);

// Bulk AI & Paste Chat Spend Modal state
const showAiModal = ref(false);
const aiRawText = ref('');
const aiParsing = ref(false);
const aiSaving = ref(false);
const aiTeamId = ref<any>(props.filters.team_id || (props.teams[0]?.id || ''));
const aiDefaultAdvId = ref<any>(lockAdvToSelf.value ? currentUserId.value : (props.filters.advertiser_id || ''));
const aiDefaultPlatformId = ref<any>(props.platforms[0]?.id || '');
const aiDefaultTaxPercent = ref<number>(1);
const aiSelectedModel = ref<string>(props.aiConfig?.default_model || 'ag/gemini-2.5-flash');
const aiEntries = ref<any[]>([]);
const aiParseStatus = ref<{
    ok: boolean;
    source: string;
    used_fallback: boolean;
    model_used: string;
    ai_error?: string | null;
} | null>(null);

const sampleSpendChat = `Report iklan dan chat Aziz 

Tanggal : 1November 2026
Total spend iklan  :  1.477.480
Total chat : 15

Tanggal : 2 November 2026
Total spend iklan  :  2.341.189
Total chat : 21`;

function openAiModal() {
    if (!canInputAds.value) return;
    aiTeamId.value = selectedTeamId.value || props.teams[0]?.id || '';
    aiDefaultAdvId.value = lockAdvToSelf.value ? currentUserId.value : (selectedAdvertiserId.value || '');
    aiDefaultPlatformId.value = props.platforms[0]?.id || '';
    aiParseStatus.value = null;
    showAiModal.value = true;
}

function loadSampleSpendChat() {
    aiRawText.value = sampleSpendChat;
}

async function runAiSpendParse(mode: 'local' | 'ai') {
    if (!aiRawText.value.trim() || aiParsing.value) return;
    aiParsing.value = true;
    aiParseStatus.value = null;
    try {
        const res = await axios.post(route('ads.daily-analysis.parse'), {
            raw_text: aiRawText.value,
            mode,
            model: aiSelectedModel.value,
            team_id: aiTeamId.value || undefined,
            default_advertiser_user_id: aiDefaultAdvId.value || undefined,
            default_ad_platform_id: aiDefaultPlatformId.value || undefined,
            default_tax_percent: aiDefaultTaxPercent.value,
        });
        aiEntries.value = res.data?.entries || [];
        aiParseStatus.value = {
            ok: Boolean(res.data?.ok),
            source: res.data?.source || mode,
            used_fallback: Boolean(res.data?.used_fallback),
            model_used: res.data?.model_used || aiSelectedModel.value,
            ai_error: res.data?.ai_error || null,
        };
    } catch (err: any) {
        aiParseStatus.value = {
            ok: false,
            source: 'error',
            used_fallback: false,
            model_used: aiSelectedModel.value,
            ai_error: err?.response?.data?.message || err?.message || 'Gagal membaca teks spend iklan.',
        };
    } finally {
        aiParsing.value = false;
    }
}

function removeAiEntry(idx: number) {
    aiEntries.value.splice(idx, 1);
}

const aiEntriesSummary = computed(() => {
    let totalBeforeTax = 0;
    let totalSpend = 0;
    let totalChats = 0;
    let conflictCount = 0;
    for (const r of aiEntries.value) {
        const before = Number(r.spend_before_tax || 0);
        const tax = before * (Number(r.tax_percent || 0) / 100);
        totalBeforeTax += before;
        totalSpend += before + tax;
        totalChats += Number(r.total_chats || 0);
        if (r.already_exists) conflictCount++;
    }
    return {
        totalBeforeTax: round(totalBeforeTax),
        totalSpend: round(totalSpend),
        totalChats,
        avgCpl: totalChats > 0 ? round(totalSpend / totalChats) : 0,
        conflictCount,
    };
});

function saveAiEntriesBatch() {
    if (aiEntries.value.length === 0 || aiSaving.value) return;
    aiSaving.value = true;
    router.post(
        route('ads.daily-analysis.batch-store'),
        { entries: aiEntries.value },
        {
            onSuccess: () => {
                showAiModal.value = false;
                aiEntries.value = [];
                aiRawText.value = '';
                aiParseStatus.value = null;
            },
            onFinish: () => {
                aiSaving.value = false;
            },
        }
    );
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

// Pagination for Detail Modal orders table (limit 20 / 50 / 100)
const modalOrdersList = computed<any[]>(() => detailPayload.value?.sales_detail?.orders || []);
const {
    pageSize: modalOrdersPerPage,
    currentPage: modalOrdersPage,
    totalPages: modalOrdersTotalPages,
    paginatedItems: paginatedModalOrders,
    from: modalOrdersStart,
    to: modalOrdersEnd,
} = useClientPagination(() => modalOrdersList.value, 20);

interface BatchRow {
    team_id: number;
    advertiser_user_id: any;
    metric_date: string;
    ad_platform_id: any;
    spend_before_tax: number;
    tax_percent: number;
    total_chats: number;
}

const batchRows = ref<BatchRow[]>([]);
const startDate = ref(props.filters.start_date);
const endDate = ref(props.filters.end_date);
const selectedTeamId = ref(props.filters.team_id || (props.teams[0]?.id || ''));
const selectedAdvertiserId = ref(props.filters.advertiser_id || '');

const form = useForm({
    team_id: props.filters.team_id || (props.teams[0]?.id || ''),
    advertiser_user_id: (props.advertisers?.[0]?.id || '') as any,
    metric_date: new Date().toISOString().split('T')[0],
    ad_platform_id: props.platforms[0]?.id || '',
    spend_before_tax: 0,
    tax_percent: 1,
    total_chats: 0,
});

function formatHandlingMode(mode?: string): string {
    if (mode === 'self_cs') return 'Adv + Balas Chat Sendiri';
    if (mode === 'dedicated_cs') return 'Pakai CS Sendiri';
    return 'Pakai CS Tim';
}

const previewTax = computed(() => round(Number(form.spend_before_tax) * (Number(form.tax_percent) / 100)));
const previewTotalSpend = computed(() => round(Number(form.spend_before_tax) + previewTax.value));
const previewCpl = computed(() => Number(form.total_chats) > 0 ? round(previewTotalSpend.value / Number(form.total_chats)) : 0);

function round(val: number): number {
    return Math.round(val * 100) / 100;
}

function formatCurrency(val: number): string {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(val);
}

function getSnapshot(date: any) {
    if (!date || !props.snapshots) return null;
    const dateStr = typeof date === 'string' ? date.split('T')[0] : '';
    return props.snapshots[dateStr] || props.snapshots[date] || null;
}

function resolveDefaultAdvertiserId(): any {
    if (lockAdvToSelf.value && currentUserId.value) {
        return currentUserId.value;
    }
    return selectedAdvertiserId.value || selectableAdvertisers.value[0]?.id || '';
}

function openBatchModal() {
    if (!canInputAds.value) return;
    const defaultTeam = selectedTeamId.value || props.teams[0]?.id;
    const defaultAdv = resolveDefaultAdvertiserId() || null;
    const defaultPlatform = props.platforms[0]?.id || null;
    const today = new Date();

    if (batchRows.value.length === 0 || lockAdvToSelf.value) {
        batchRows.value = [];
        for (let i = 0; i < 3; i++) {
            const d = new Date(today);
            d.setDate(d.getDate() - i);
            batchRows.value.push({
                team_id: defaultTeam,
                advertiser_user_id: defaultAdv,
                metric_date: d.toISOString().split('T')[0],
                ad_platform_id: defaultPlatform,
                spend_before_tax: 0,
                tax_percent: 1,
                total_chats: 0,
            });
        }
    }
    showBatchModal.value = true;
}

function addBatchRow() {
    const defaultTeam = selectedTeamId.value || props.teams[0]?.id;
    const defaultAdv = resolveDefaultAdvertiserId() || null;
    const defaultPlatform = props.platforms[0]?.id || null;
    const lastDate = batchRows.value.length > 0 
        ? new Date(batchRows.value[batchRows.value.length - 1].metric_date)
        : new Date();
    lastDate.setDate(lastDate.getDate() - 1);

    batchRows.value.push({
        team_id: defaultTeam,
        advertiser_user_id: defaultAdv,
        metric_date: lastDate.toISOString().split('T')[0],
        ad_platform_id: defaultPlatform,
        spend_before_tax: 0,
        tax_percent: 1,
        total_chats: 0,
    });
}

function removeBatchRow(index: number) {
    batchRows.value.splice(index, 1);
}

function generateLastDays(days: number) {
    const defaultTeam = selectedTeamId.value || props.teams[0]?.id;
    const defaultAdv = resolveDefaultAdvertiserId() || null;
    const defaultPlatform = props.platforms[0]?.id || null;
    batchRows.value = [];
    const today = new Date();
    for (let i = 0; i < days; i++) {
        const d = new Date(today);
        d.setDate(d.getDate() - i);
        batchRows.value.push({
            team_id: defaultTeam,
            advertiser_user_id: defaultAdv,
            metric_date: d.toISOString().split('T')[0],
            ad_platform_id: defaultPlatform,
            spend_before_tax: 0,
            tax_percent: 1,
            total_chats: 0,
        });
    }
}

function setAllRowTeam(teamId: number) {
    for (const r of batchRows.value) {
        r.team_id = teamId;
    }
}

function calcRowTax(row: BatchRow) {
    return round(Number(row.spend_before_tax || 0) * (Number(row.tax_percent || 0) / 100));
}

function calcRowTotal(row: BatchRow) {
    return round(Number(row.spend_before_tax || 0) + calcRowTax(row));
}

function calcRowCpl(row: BatchRow) {
    const total = calcRowTotal(row);
    const chats = Number(row.total_chats || 0);
    return chats > 0 ? round(total / chats) : 0;
}

const batchSummary = computed(() => {
    let totalBeforeTax = 0;
    let totalSpend = 0;
    let totalChats = 0;
    for (const r of batchRows.value) {
        totalBeforeTax += Number(r.spend_before_tax || 0);
        totalSpend += calcRowTotal(r);
        totalChats += Number(r.total_chats || 0);
    }
    return {
        totalBeforeTax,
        totalSpend,
        totalChats,
        avgCpl: totalChats > 0 ? round(totalSpend / totalChats) : 0,
    };
});

function submitBatch() {
    if (batchRows.value.length === 0) return;
    batchSubmitting.value = true;
    router.post(route('ads.daily-analysis.batch-store'), {
        entries: batchRows.value,
    }, {
        onSuccess: () => {
            showBatchModal.value = false;
        },
        onFinish: () => {
            batchSubmitting.value = false;
        },
    });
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
        form.team_id = metric.team_id;
        form.advertiser_user_id = metric.advertiser_user_id || '';
        form.metric_date = typeof metric.metric_date === 'string' ? metric.metric_date.split('T')[0] : metric.metric_date;
        form.ad_platform_id = metric.ad_platform_id || props.platforms[0]?.id;
        form.spend_before_tax = metric.spend_before_tax;
        form.tax_percent = metric.tax_percent ?? 1;
        form.total_chats = metric.total_chats;
    } else {
        if (!canInputAds.value) return;
        form.reset();
        form.team_id = selectedTeamId.value || props.teams[0]?.id;
        form.advertiser_user_id = resolveDefaultAdvertiserId();
        form.tax_percent = 1;
        form.metric_date = dateStr || new Date().toISOString().split('T')[0];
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

useEscapeKey(() => {
    if (showDetailModal.value) {
        showDetailModal.value = false;
    } else if (showAiModal.value && !aiParsing.value && !aiSaving.value) {
        showAiModal.value = false;
    } else if (showBatchModal.value && !batchSubmitting.value) {
        showBatchModal.value = false;
    } else if (showModal.value && !form.processing) {
        showModal.value = false;
    }
});

function submitMetric() {
    form.post(route('ads.daily-analysis.store'), {
        onSuccess: () => {
            showModal.value = false;
        },
    });
}

function openDetailModal(item: any, mode: 'daily' | 'advertiser') {
    if (mode === 'daily') {
        detailPayload.value = {
            mode: 'daily',
            title: item.advertiser?.name || item.team?.name || 'Tim Aziz',
            subtitle: `${formatDate(item.metric_date)} (${formatDayName(item.metric_date)})`,
            spend_before_tax: Number(item.spend_before_tax || 0),
            tax_amount: Number(item.tax_amount || 0),
            total_spend_with_tax: Number(item.total_spend_with_tax || 0),
            total_chats: Number(item.total_chats || 0),
            cpl: Number(item.cost_per_chat || 0),
            sales_detail: item.sales_detail || { summary: {}, product_breakdown: [], orders: [] },
        };
    } else {
        const tierText = item.cogs_tier === 'junior_dealer'
            ? 'Junior Dealer • Modal Sendiri'
            : (item.team_role === 'leader' ? 'Entry Dealer • Dealer' : 'Entry Dealer • Adv Modal Tim');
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
    modalOrdersPage.value = 1;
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

                <div class="flex flex-wrap items-center gap-2" v-if="canInputAds">
                    <button
                        @click="openAiModal()"
                        class="bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 text-white text-xs font-bold px-4 py-2 rounded-xl shadow transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <Sparkles class="w-4 h-4 shrink-0" />
                        <span>Paste Chat / AI Iklan</span>
                    </button>
                    <button
                        @click="openBatchModal()"
                        class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-4 py-2 rounded-xl shadow transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <Layers class="w-4 h-4 shrink-0" />
                        <span>Input Batch Iklan</span>
                    </button>
                    <button
                        @click="openCreateModal()"
                        class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold px-4 py-2 rounded-xl shadow transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <Plus class="w-4 h-4 shrink-0" />
                        <span>Input Metrik Iklan</span>
                    </button>
                </div>
                <div v-else class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 border border-slate-200 text-xs text-slate-600 font-semibold">
                    <Lock class="w-3.5 h-3.5 text-slate-500" />
                    <span>Mode Lihat • Khusus Advertiser / Finance / Ketua Tim</span>
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <!-- Filter Bar -->
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-wrap items-center gap-3">
                <div>
                    <label class="block text-[10px] uppercase font-bold text-slate-400 mb-0.5">Pilih Tim</label>
                    <select v-model="selectedTeamId" class="text-xs rounded-lg border-slate-300 py-1.5 px-3">
                        <option value="">Semua Tim</option>
                        <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[10px] uppercase font-bold text-slate-400 mb-0.5">Advertiser</label>
                    <select v-model="selectedAdvertiserId" @change="applyFilter" class="text-xs rounded-lg border-slate-300 py-1.5 px-3">
                        <option value="">Semua Advertiser &bull; {{ advertisers?.length || 0 }}</option>
                        <option v-for="adv in (advertisers || [])" :key="adv.id" :value="adv.id">
                            {{ adv.name }} — {{ adv.team_role === 'leader' ? 'Dealer • Entry Dealer' : (adv.is_junior_dealer ? 'JD Modal Sendiri • Junior Dealer' : 'Adv Modal Tim • Entry Dealer') }}
                        </option>
                    </select>
                </div>

                <div>
                    <label class="block text-[10px] uppercase font-bold text-slate-400 mb-0.5">Periode Tanggal (Meta Style)</label>
                    <MetaDateRangePicker
                        v-model:start-date="startDate"
                        v-model:end-date="endDate"
                        align="left"
                        @apply="applyFilter"
                    />
                </div>

                <div class="self-end">
                    <button
                        @click="applyFilter"
                        class="bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold px-4 py-2 rounded-lg transition"
                    >
                        Tampilkan
                    </button>
                </div>
            </div>

            <!-- Summary KPI Metric Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3.5">
                <!-- Card 1: Total Budget Harian (Sebelum PPN) -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Spend Harian</span>
                        <div class="p-1.5 bg-indigo-50 text-indigo-600 rounded-lg">
                            <Wallet class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-base font-bold text-slate-900 font-mono">
                            {{ formatCurrency(stats?.totalSpendBeforeTax || 0) }}
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            {{ stats?.totalDays || 0 }} hari ({{ stats?.totalEntries || 0 }} entri) • Sebelum PPN
                        </div>
                    </div>
                </div>

                <!-- Card 2: Total Iklan (+PPN) -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Iklan + PPN</span>
                        <div class="p-1.5 bg-violet-50 text-violet-600 rounded-lg">
                            <TrendingUp class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-base font-bold text-violet-700 font-mono">
                            {{ formatCurrency(stats?.totalSpendWithTax || 0) }}
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            Total PPN: <span class="font-semibold text-slate-600">{{ formatCurrency(stats?.totalTaxAmount || 0) }}</span>
                        </div>
                    </div>
                </div>

                <!-- Card 3: Total Chat Leads & CPL -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Chat Leads & CPL</span>
                        <div class="p-1.5 bg-sky-50 text-sky-600 rounded-lg">
                            <MessageSquare class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-base font-bold text-sky-700 font-mono">
                            {{ (stats?.totalChats || 0).toLocaleString('id-ID') }} Chat
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            Avg CPL: {{ formatCurrency(stats?.avgCpl || 0) }}/chat
                        </div>
                    </div>
                </div>

                <!-- Card 4: Total Penjualan -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Omset Penjualan</span>
                        <div class="p-1.5 bg-cyan-50 text-cyan-600 rounded-lg">
                            <ShoppingBag class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-base font-bold text-slate-900 font-mono">
                            {{ formatCurrency(stats?.totalGrossRevenue || 0) }}
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            {{ stats?.totalOrders || 0 }} Order ({{ formatBox(stats?.totalBox) }} Box) • ROAS {{ stats?.roas || 0 }}x
                        </div>
                    </div>
                </div>

                <!-- Card 5: Margin Produk & Gross Profit -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Margin & Laba Kotor</span>
                        <div class="p-1.5 bg-amber-50 text-amber-600 rounded-lg">
                            <Percent class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-base font-bold text-slate-900 font-mono">
                            {{ formatCurrency(stats?.totalGrossProfit || 0) }}
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            Margin Produk: <span class="font-bold text-emerald-600">{{ stats?.productMarginPercent || 0 }}%</span> (HPP: {{ formatCurrency(stats?.totalCogs || 0) }})
                        </div>
                    </div>
                </div>

                <!-- Card 6: Net Profit Finansial -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Net Untung Bersih</span>
                        <div class="p-1.5 rounded-lg" :class="(stats?.totalNetProfit || 0) >= 0 ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'">
                            <DollarSign class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-base font-bold font-mono" :class="(stats?.totalNetProfit || 0) >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                            {{ formatCurrency(stats?.totalNetProfit || 0) }}
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            {{ stats?.verifiedCount || 0 }}/{{ stats?.totalEntries || 0 }} Terverifikasi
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
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Rekap Spend Harian, Penjualan &amp; Rincian CS per Advertiser • Tim Aziz
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">Klik tombol panah di kolom CS untuk membuka rincian CS penangan</p>
                        </div>
                    </div>
                </div>
                <div class="overflow-x-auto">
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
                                        <div class="mt-0.5 flex flex-wrap items-center gap-1">
                                            <span
                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-bold ring-1 ring-inset"
                                                :class="{
                                                    'bg-purple-50 text-purple-700 ring-purple-600/20': adv.handling_mode === 'self_cs',
                                                    'bg-cyan-50 text-cyan-700 ring-cyan-600/20': adv.handling_mode === 'dedicated_cs',
                                                    'bg-indigo-50 text-indigo-700 ring-indigo-600/20': adv.handling_mode === 'shared_cs',
                                                }"
                                            >
                                                {{ formatHandlingMode(adv.handling_mode) }}
                                            </span>
                                            <span
                                                v-if="adv.team_role !== 'leader'"
                                                class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold"
                                                :class="adv.is_junior_dealer ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200/80 text-slate-700'"
                                            >
                                                {{ adv.is_junior_dealer ? 'JD (Modal Sendiri)' : 'Adv (Modal Tim)' }}
                                            </span>
                                            <span
                                                class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold"
                                                :class="adv.cogs_tier === 'entry_dealer' ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-800'"
                                            >
                                                {{ adv.cogs_tier === 'entry_dealer' ? 'Entry Dealer' : 'Junior Dealer (JD)' }}
                                            </span>
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[9px] font-bold">
                                                {{ adv.cs_breakdown?.length || 0 }} CS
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
                                                    Table CS Penangan — {{ adv.name }}
                                                    <span class="text-slate-400 font-normal">
                                                        (Menampilkan {{ getVisibleCsList(adv).length }} dari {{ adv.cs_breakdown?.length || 0 }} CS)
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
                                                        <td class="px-3 py-1.5 text-center font-bold text-indigo-600">{{ formatBox(cs.total_box) }} Box</td>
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

            <!-- Interactive Chart Section -->
            <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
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
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                            Log Harian Spend Iklan, Penjualan &amp; Margin Produk
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Tampil {{ pageSize }} data per halaman (opsi 20 / 50 / 100 tersedia di bagian bawah tabel)
                        </p>
                    </div>
                </div>
                <div class="overflow-x-auto">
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

        <!-- Detail Penjualan, Untung & Margin Produk Modal -->
        <div
            v-if="showDetailModal && detailPayload"
            @click.self="showDetailModal = false"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4"
        >
            <div class="bg-white w-full max-w-5xl max-h-[92vh] flex flex-col rounded-2xl shadow-2xl overflow-hidden animate-fadeIn">
                <!-- Header -->
                <div class="p-5 border-b border-slate-100 flex items-start justify-between gap-4 bg-slate-50/80">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800 uppercase tracking-wide">
                                <Package class="w-3 h-3" />
                                <span>Detail Penjualan & Margin Produk</span>
                            </span>
                            <span class="text-xs font-bold text-slate-500">ROAS {{ detailPayload.sales_detail?.summary?.roas || 0 }}x</span>
                        </div>
                        <h3 class="text-lg font-extrabold text-slate-900 mt-1">{{ detailPayload.title }}</h3>
                        <p class="text-xs text-slate-500">{{ detailPayload.subtitle }}</p>
                    </div>
                    <button @click="showDetailModal = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-200/70 transition cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <!-- Scrollable Body -->
                <div class="flex-1 overflow-auto p-5 space-y-6">
                    <!-- 6 Financial Breakdown Cards -->
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                        <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                            <div class="text-[10px] font-bold text-slate-400 uppercase">Omset Penjualan</div>
                            <div class="text-sm font-extrabold text-slate-900 font-mono mt-1">
                                {{ formatCurrency(detailPayload.sales_detail?.summary?.gross_revenue || 0) }}
                            </div>
                            <div class="text-[10px] text-slate-500 mt-0.5">
                                {{ detailPayload.sales_detail?.summary?.total_orders || 0 }} Order ({{ formatBox(detailPayload.sales_detail?.summary?.total_box) }} Box)
                            </div>
                        </div>

                        <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                            <div class="text-[10px] font-bold text-slate-400 uppercase">HPP Produk</div>
                            <div class="text-sm font-extrabold text-slate-700 font-mono mt-1">
                                {{ formatCurrency(detailPayload.sales_detail?.summary?.cogs_total || 0) }}
                            </div>
                            <div class="text-[10px] text-slate-400 mt-0.5">Modal barang terjual</div>
                        </div>

                        <div class="bg-emerald-50/70 p-3 rounded-xl border border-emerald-200">
                            <div class="text-[10px] font-bold text-emerald-700 uppercase">Margin Produk</div>
                            <div class="text-sm font-extrabold text-emerald-700 font-mono mt-1">
                                {{ detailPayload.sales_detail?.summary?.product_margin_percent || 0 }}%
                            </div>
                            <div class="text-[10px] text-emerald-600 font-mono mt-0.5">
                                {{ formatCurrency(detailPayload.sales_detail?.summary?.product_margin_rp || 0) }}
                            </div>
                        </div>

                        <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                            <div class="text-[10px] font-bold text-slate-400 uppercase">Ongkir & COD/Promo</div>
                            <div class="text-sm font-extrabold text-amber-700 font-mono mt-1">
                                {{ formatCurrency(detailPayload.sales_detail?.summary?.other_costs_total || 0) }}
                            </div>
                            <div class="text-[10px] text-slate-400 mt-0.5">
                                Retur: {{ detailPayload.sales_detail?.summary?.return_orders || 0 }} paket
                            </div>
                        </div>

                        <div class="bg-violet-50/70 p-3 rounded-xl border border-violet-200">
                            <div class="text-[10px] font-bold text-violet-700 uppercase">Total Iklan (+PPN)</div>
                            <div class="text-sm font-extrabold text-violet-800 font-mono mt-1">
                                {{ formatCurrency(detailPayload.total_spend_with_tax) }}
                            </div>
                            <div class="text-[10px] text-violet-600 mt-0.5">
                                Spend: {{ formatCurrency(detailPayload.spend_before_tax) }} • PPN: {{ formatCurrency(detailPayload.tax_amount) }}
                            </div>
                            <div class="text-[10px] text-violet-600">
                                {{ detailPayload.total_chats }} Chat • CPL {{ formatCurrency(detailPayload.cpl) }}
                            </div>
                        </div>

                        <div class="p-3 rounded-xl border" :class="(detailPayload.sales_detail?.summary?.net_profit || 0) >= 0 ? 'bg-emerald-50 border-emerald-300' : 'bg-rose-50 border-rose-300'">
                            <div class="text-[10px] font-bold uppercase" :class="(detailPayload.sales_detail?.summary?.net_profit || 0) >= 0 ? 'text-emerald-700' : 'text-rose-700'">Net Untung Bersih</div>
                            <div class="text-sm font-black font-mono mt-1" :class="(detailPayload.sales_detail?.summary?.net_profit || 0) >= 0 ? 'text-emerald-700' : 'text-rose-700'">
                                {{ formatCurrency(detailPayload.sales_detail?.summary?.net_profit || 0) }}
                            </div>
                            <div class="text-[10px] font-semibold mt-0.5" :class="(detailPayload.sales_detail?.summary?.net_profit || 0) >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                Net Margin: {{ detailPayload.sales_detail?.summary?.net_margin_percent || 0 }}%
                            </div>
                        </div>
                    </div>

                    <!-- Product / Bundle Breakdown Table -->
                    <div class="rounded-xl border border-slate-200 overflow-hidden">
                        <div class="bg-slate-50 px-4 py-2.5 border-b border-slate-200 flex items-center justify-between">
                            <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wide">
                                Rincian Penjualan & Margin per Produk / Paket
                            </h4>
                            <span class="text-[11px] text-slate-400">Berdasarkan paket terjual (di luar retur)</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs text-slate-600">
                                <thead class="bg-slate-50/60 text-[10px] font-bold uppercase text-slate-500 border-b border-slate-100">
                                    <tr>
                                        <th class="px-4 py-2.5">Nama Paket / Produk</th>
                                        <th class="px-4 py-2.5 text-center">Terjual</th>
                                        <th class="px-4 py-2.5 text-center">Total Box</th>
                                        <th class="px-4 py-2.5 text-right">Omset Penjualan</th>
                                        <th class="px-4 py-2.5 text-right">Total HPP</th>
                                        <th class="px-4 py-2.5 text-right">Untung Produk (Rp)</th>
                                        <th class="px-4 py-2.5 text-center">Margin Produk (%)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="prod in (detailPayload.sales_detail?.product_breakdown || [])" :key="prod.label" class="hover:bg-slate-50">
                                        <td class="px-4 py-2.5 font-bold text-slate-900">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <ProductBrandBadges :label="prod.label" size="xs" />
                                                <span>{{ prod.label }}</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-2.5 text-center font-semibold">{{ prod.orders_count }} Order</td>
                                        <td class="px-4 py-2.5 text-center font-bold text-indigo-600">{{ formatBox(prod.box_qty) }} Box</td>
                                        <td class="px-4 py-2.5 text-right font-mono font-semibold text-slate-900">{{ formatCurrency(prod.revenue) }}</td>
                                        <td class="px-4 py-2.5 text-right font-mono text-slate-500">{{ formatCurrency(prod.cogs) }}</td>
                                        <td class="px-4 py-2.5 text-right font-mono font-bold text-emerald-700">{{ formatCurrency(prod.margin_rp) }}</td>
                                        <td class="px-4 py-2.5 text-center">
                                            <span
                                                class="px-2 py-0.5 rounded-full text-[11px] font-extrabold ring-1 ring-inset"
                                                :class="prod.margin_percent >= 40 ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : (prod.margin_percent >= 25 ? 'bg-sky-50 text-sky-700 ring-sky-600/20' : 'bg-amber-50 text-amber-700 ring-amber-600/20')"
                                            >
                                                {{ prod.margin_percent }}%
                                            </span>
                                        </td>
                                    </tr>
                                    <tr v-if="!detailPayload.sales_detail?.product_breakdown?.length">
                                        <td colspan="7" class="px-4 py-6 text-center text-slate-400">
                                            Belum ada penjualan produk tercatat untuk filter/entri ini.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Related Orders List -->
                    <div class="rounded-xl border border-slate-200 overflow-hidden bg-white">
                        <div class="bg-slate-50 px-5 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                            <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wide">
                                Daftar Transaksi Orderan ({{ modalOrdersList.length }} Order)
                            </h4>
                            <span class="text-xs text-slate-500">Menampilkan CS penangan &amp; profit bersih per order</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-[13px] text-slate-700">
                                <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200">
                                    <tr>
                                        <th class="px-4 py-3">Hari &amp; Tanggal</th>
                                        <th class="px-4 py-3">Customer &amp; CS</th>
                                        <th class="px-4 py-3">Paket Produk</th>
                                        <th class="px-4 py-3 text-right">Omset &amp; Margin</th>
                                        <th class="px-4 py-3 text-right">HPP &amp; Ongkir/COD</th>
                                        <th class="px-4 py-3 text-right">Profit Order</th>
                                        <th class="px-4 py-3 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr
                                        v-for="ord in paginatedModalOrders"
                                        :key="ord.id"
                                        class="odd:bg-white even:bg-slate-50/40 hover:bg-indigo-50/30 transition-colors"
                                    >
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <div class="font-bold text-slate-900 capitalize">{{ formatDayName(ord.order_date) }}</div>
                                            <div class="text-[11px] text-slate-500">{{ formatDate(ord.order_date) }}</div>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="font-semibold text-slate-800">{{ ord.customer_name }}</div>
                                            <div class="text-[11px] text-indigo-600 font-semibold">CS: {{ ord.cs_name }}</div>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <ProductBrandBadges :label="ord.item_label" size="xs" />
                                                <span class="font-medium text-slate-800">{{ ord.item_label }}</span>
                                            </div>
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500">
                                                <span>{{ formatBox(ord.total_box) }} Box</span>
                                                <span
                                                    class="inline-flex items-center gap-1 uppercase text-[10px] font-bold px-1.5 py-0.5 rounded-full ring-1 ring-inset"
                                                    :class="courierBadgeMeta(ord.courier_code).badgeClass"
                                                >
                                                    <span class="w-1.5 h-1.5 rounded-full" :class="courierBadgeMeta(ord.courier_code).dotClass"></span>
                                                    <span>{{ ord.courier_code }}</span>
                                                </span>
                                                <PaymentMethodBadge :code="ord.payment_code" size="xs" />
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            <div class="font-mono text-slate-900 font-semibold">{{ formatCurrency(ord.gross_revenue) }}</div>
                                            <div class="text-[11px] font-mono font-semibold text-slate-500">Margin {{ ord.order_margin_percent }}%</div>
                                        </td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            <div class="font-mono text-slate-700">{{ formatCurrency(ord.cogs_total) }}</div>
                                            <div v-if="ord.cogs_tier" class="text-[10px] font-bold" :class="ord.cogs_tier === 'entry_dealer' ? 'text-amber-700' : 'text-indigo-600'">
                                                {{ ord.cogs_tier === 'entry_dealer' ? 'Entry Dealer' : 'Junior Dealer (JD)' }}
                                            </div>
                                            <div class="text-[11px] font-mono text-slate-500">Biaya: {{ formatCurrency(ord.other_costs) }}</div>
                                        </td>
                                        <td class="px-4 py-3 text-right font-mono font-bold whitespace-nowrap" :class="ord.gross_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                            {{ formatCurrency(ord.gross_profit) }}
                                        </td>
                                        <td class="px-4 py-3 text-center whitespace-nowrap">
                                            <span
                                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold ring-1 ring-inset"
                                                :class="shippingStatusMeta(ord.shipping_status).badgeClass"
                                            >
                                                <span class="w-1.5 h-1.5 rounded-full" :class="shippingStatusMeta(ord.shipping_status).dotClass"></span>
                                                <span>{{ shippingStatusMeta(ord.shipping_status).label }}</span>
                                            </span>
                                        </td>
                                    </tr>
                                    <tr v-if="!modalOrdersList.length">
                                        <td colspan="7" class="px-4 py-8 text-center text-slate-400">
                                            Belum ada transaksi order dari iklan ini.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <TablePaginationBar
                            v-if="modalOrdersList.length > 0"
                            mode="client"
                            :from="modalOrdersStart"
                            :to="modalOrdersEnd"
                            :total="modalOrdersList.length"
                            :per-page="modalOrdersPerPage"
                            :current-page="modalOrdersPage"
                            :total-pages="modalOrdersTotalPages"
                            item-label="order"
                            @update:current-page="modalOrdersPage = $event"
                            @update:per-page="modalOrdersPerPage = $event; modalOrdersPage = 1"
                        />
                    </div>
                </div>

                <!-- Footer -->
                <div class="p-4 border-t border-slate-200 bg-slate-50 flex justify-end">
                    <button @click="showDetailModal = false" class="px-5 py-2 text-xs font-bold text-white bg-slate-800 hover:bg-slate-900 rounded-xl transition cursor-pointer">
                        Tutup Detail
                    </button>
                </div>
            </div>
        </div>

        <!-- Input/Edit Modal -->
        <div
            v-if="showModal"
            @click.self="!form.processing && (showModal = false)"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
            <div class="bg-white w-full max-w-lg rounded-2xl p-6 shadow-2xl space-y-4">
                <div class="flex justify-between items-center border-b pb-3">
                    <h3 class="text-base font-bold text-slate-900">Input / Edit Iklan & Chat Harian</h3>
                    <button @click="showModal = false" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="submitMetric" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Tim *</label>
                            <select v-model="form.team_id" class="w-full text-xs rounded-lg border-slate-300 py-2">
                                <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Advertiser *
                                <span v-if="lockAdvToSelf" class="text-[10px] text-indigo-600 font-bold ml-1">(Akun Anda)</span>
                            </label>
                            <select
                                v-model="form.advertiser_user_id"
                                :disabled="lockAdvToSelf"
                                class="w-full text-xs rounded-lg border-slate-300 py-2 disabled:bg-slate-100 disabled:text-slate-700"
                            >
                                <option v-if="!lockAdvToSelf" value="">Umum / Tim</option>
                                <option v-for="adv in selectableAdvertisers" :key="adv.id" :value="adv.id">{{ adv.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal *</label>
                            <input type="date" v-model="form.metric_date" class="w-full text-xs rounded-lg border-slate-300 py-2" required />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Spend Harian • Rp *</label>
                            <input type="number" v-model="form.spend_before_tax" min="0" class="w-full text-xs rounded-lg border-slate-300 py-2 font-mono" required />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">PPN Iklan • % *</label>
                            <input type="number" step="0.01" min="0" v-model="form.tax_percent" class="w-full text-xs rounded-lg border-slate-300 py-2 font-mono" required />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Total Chat Leads Masuk *</label>
                            <input type="number" min="0" v-model="form.total_chats" class="w-full text-xs rounded-lg border-slate-300 py-2 font-mono" required />
                        </div>
                    </div>

                    <!-- Live Calculation Preview -->
                    <div class="bg-slate-50 p-3 rounded-xl border border-slate-200 text-xs space-y-1">
                        <div class="flex justify-between text-slate-600">
                            <span>PPN Iklan • {{ form.tax_percent }}%:</span>
                            <span class="font-semibold">{{ formatCurrency(previewTax) }}</span>
                        </div>
                        <div class="flex justify-between text-slate-900 font-bold">
                            <span>Total Spend Iklan + PPN:</span>
                            <span>{{ formatCurrency(previewTotalSpend) }}</span>
                        </div>
                        <div class="flex justify-between text-slate-600">
                            <span>Biaya per Chat (CPL):</span>
                            <span class="font-semibold">{{ formatCurrency(previewCpl) }}</span>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showModal = false" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-lg">
                            Batal
                        </button>
                        <button type="submit" :disabled="form.processing" class="px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg shadow">
                            Simpan Data
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Batch Input Modal -->
        <div
            v-if="showBatchModal"
            @click.self="!batchSubmitting && (showBatchModal = false)"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4"
        >
            <div class="bg-white w-full max-w-6xl max-h-[90vh] flex flex-col rounded-2xl shadow-2xl overflow-hidden animate-fadeIn">
                <!-- Header -->
                <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-slate-50/70">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 ring-1 ring-inset ring-emerald-600/20 uppercase tracking-wide">
                                <Layers class="w-3 h-3 text-emerald-600" />
                                <span>Batch Mode</span>
                            </span>
                            <h3 class="text-base font-bold text-slate-900">Input Batch Spend Iklan & Metrik Chat</h3>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Input cepat banyak tanggal sekaligus untuk analisa performa harian & sinkronisasi snapshot finansial
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            @click="generateLastDays(7)"
                            type="button"
                            class="px-2.5 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg shadow-xs transition flex items-center gap-1.5"
                        >
                            <Calendar class="w-3.5 h-3.5 text-slate-500" />
                            <span>7 Hari Terakhir</span>
                        </button>
                        <button
                            @click="generateLastDays(14)"
                            type="button"
                            class="px-2.5 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg shadow-xs transition flex items-center gap-1.5"
                        >
                            <Calendar class="w-3.5 h-3.5 text-slate-500" />
                            <span>14 Hari Terakhir</span>
                        </button>
                        <button
                            @click="addBatchRow"
                            type="button"
                            class="px-3 py-1.5 text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 rounded-lg transition flex items-center gap-1.5"
                        >
                            <Plus class="w-3.5 h-3.5 text-indigo-600" />
                            <span>Tambah Baris</span>
                        </button>
                        <button @click="showBatchModal = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition ml-2">
                            <X class="w-5 h-5" />
                        </button>
                    </div>
                </div>

                <!-- Table Content -->
                <div class="flex-1 overflow-auto p-4">
                    <table class="w-full text-left text-xs text-slate-600 border-collapse">
                        <thead class="bg-slate-100 text-[11px] font-semibold uppercase text-slate-600 sticky top-0 z-10 shadow-sm">
                            <tr>
                                <th class="p-2 text-center w-10">#</th>
                                <th class="p-2 min-w-[140px]">Advertiser</th>
                                <th class="p-2 min-w-[130px]">Tanggal</th>
                                <th class="p-2 min-w-[120px]">Platform</th>
                                <th class="p-2 min-w-[150px] text-right">Spend Harian • Rp</th>
                                <th class="p-2 w-24 text-center">PPN (%)</th>
                                <th class="p-2 min-w-[130px] text-right">Total (+PPN)</th>
                                <th class="p-2 w-24 text-center">Chat Leads</th>
                                <th class="p-2 min-w-[100px] text-right">Biaya/Chat</th>
                                <th class="p-2 text-center w-12">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="(row, idx) in batchRows" :key="idx" class="hover:bg-slate-50 transition">
                                <td class="p-2 text-center text-slate-400 font-mono">{{ idx + 1 }}</td>
                                <td class="p-2">
                                    <select
                                        v-model="row.advertiser_user_id"
                                        :disabled="lockAdvToSelf"
                                        class="w-full text-xs rounded-lg border-slate-300 py-1 px-2 disabled:bg-slate-100 disabled:text-slate-700"
                                    >
                                        <option v-if="!lockAdvToSelf" :value="null">Umum / Tim</option>
                                        <option v-for="adv in selectableAdvertisers" :key="adv.id" :value="adv.id">{{ adv.name }}</option>
                                    </select>
                                </td>
                                <td class="p-2">
                                    <input type="date" v-model="row.metric_date" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2" required />
                                </td>
                                <td class="p-2">
                                    <select v-model="row.ad_platform_id" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2">
                                        <option :value="null">Default / Meta</option>
                                        <option v-for="p in platforms" :key="p.id" :value="p.id">{{ p.name }}</option>
                                    </select>
                                </td>
                                <td class="p-2">
                                    <input type="number" v-model.number="row.spend_before_tax" step="1000" min="0" class="w-full text-xs text-right rounded-lg border-slate-300 py-1 px-2 font-mono" />
                                </td>
                                <td class="p-2">
                                    <input type="number" v-model.number="row.tax_percent" step="0.1" min="0" class="w-full text-xs text-center rounded-lg border-slate-300 py-1 px-1 font-mono" />
                                </td>
                                <td class="p-2 text-right font-bold text-slate-900 font-mono">
                                    {{ formatCurrency(calcRowTotal(row)) }}
                                </td>
                                <td class="p-2">
                                    <input type="number" v-model.number="row.total_chats" min="0" class="w-full text-xs text-center rounded-lg border-slate-300 py-1 px-1 font-mono font-bold text-indigo-600" />
                                </td>
                                <td class="p-2 text-right font-semibold text-slate-700 font-mono">
                                    {{ formatCurrency(calcRowCpl(row)) }}
                                </td>
                                <td class="p-2 text-center">
                                    <button
                                        @click="removeBatchRow(idx)"
                                        type="button"
                                        title="Hapus baris"
                                        class="p-1 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition inline-flex items-center justify-center"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="batchRows.length === 0">
                                <td colspan="10" class="text-center py-8 text-slate-400">
                                    Tidak ada baris. Klik tombol Tambah Baris atau 7 Hari Terakhir di atas.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Footer Summary & Actions -->
                <div class="p-4 border-t border-slate-200 bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex flex-wrap items-center gap-4 text-xs">
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                            <span class="text-slate-400 mr-1.5">Total Baris:</span>
                            <span class="font-bold text-slate-800">{{ batchRows.length }} Hari</span>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                            <span class="text-slate-400 mr-1.5">Total Spend Harian:</span>
                            <span class="font-bold text-slate-800 font-mono">{{ formatCurrency(batchSummary.totalBeforeTax) }}</span>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                            <span class="text-slate-400 mr-1.5">Total (+PPN):</span>
                            <span class="font-bold text-emerald-700 font-mono">{{ formatCurrency(batchSummary.totalSpend) }}</span>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                            <span class="text-slate-400 mr-1.5">Total Leads Chat:</span>
                            <span class="font-bold text-indigo-700 font-mono">{{ batchSummary.totalChats }}</span>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                            <span class="text-slate-400 mr-1.5">Rata-rata CPL:</span>
                            <span class="font-bold text-slate-800 font-mono">{{ formatCurrency(batchSummary.avgCpl) }}</span>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 self-end sm:self-auto">
                        <button
                            type="button"
                            @click="showBatchModal = false"
                            class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-200 rounded-xl transition"
                        >
                            Tutup
                        </button>
                        <button
                            type="button"
                            @click="submitBatch"
                            :disabled="batchSubmitting || batchRows.length === 0"
                            class="px-5 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-xl shadow transition flex items-center gap-2"
                        >
                            <Loader2 v-if="batchSubmitting" class="w-4 h-4 animate-spin" />
                            <span>Simpan Semua ({{ batchRows.length }} Data)</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bulk Paste Chat WA & AI Spend Iklan Modal -->
        <div
            v-if="showAiModal"
            @click.self="!aiParsing && !aiSaving && (showAiModal = false)"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/65 backdrop-blur-sm p-4"
        >
            <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-6xl max-h-[92vh] flex flex-col overflow-hidden">
                <!-- Header -->
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-50 gap-3">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                            <Sparkles class="w-4 h-4 text-indigo-600" />
                            <span>Input Spend Iklan Massal (Paste Chat WA &amp; AI)</span>
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Tempel laporan chat WA multi-hari sekaligus (contoh: Report iklan dan chat Aziz), klik Ekstrak Otomatis atau Analisa AI, lalu simpan batch.
                        </p>
                    </div>
                    <button @click="showAiModal = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <!-- Scrollable Content -->
                <div class="flex-1 overflow-auto p-5 space-y-5">
                    <!-- Controls + Textarea -->
                    <div class="bg-slate-50/70 border border-slate-200 rounded-2xl p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <select v-if="teams.length > 1" v-model="aiTeamId" class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold">
                                    <option v-for="t in teams" :key="t.id" :value="t.id">Tim: {{ t.name }}</option>
                                </select>

                                <select
                                    v-model="aiDefaultAdvId"
                                    :disabled="lockAdvToSelf"
                                    class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold disabled:bg-slate-100 disabled:text-slate-700"
                                >
                                    <option v-if="!lockAdvToSelf" value="">Adv Default: Deteksi Otomatis</option>
                                    <option v-for="adv in selectableAdvertisers" :key="adv.id" :value="adv.id">
                                        Adv: {{ adv.name }}
                                    </option>
                                </select>

                                <select v-model="aiDefaultPlatformId" class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold">
                                    <option v-for="p in platforms" :key="p.id" :value="p.id">Platform: {{ p.name }}</option>
                                </select>

                                <div class="inline-flex items-center gap-1 bg-white border border-slate-300 rounded-xl px-2.5 py-1">
                                    <span class="text-[11px] text-slate-500 font-semibold">PPN Default:</span>
                                    <input type="number" step="0.1" min="0" max="100" v-model.number="aiDefaultTaxPercent" class="w-12 text-xs text-center font-mono font-bold border-0 p-0 focus:ring-0" />
                                    <span class="text-[11px] font-bold text-slate-600">%</span>
                                </div>

                                <select v-model="aiSelectedModel" class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold max-w-[230px]">
                                    <option v-for="m in (aiConfig?.curated_models || [])" :key="m.id" :value="m.id">
                                        AI: {{ m.id }}
                                    </option>
                                </select>
                            </div>

                            <button
                                type="button"
                                @click="loadSampleSpendChat"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-xs font-semibold text-slate-700 cursor-pointer"
                            >
                                <ClipboardPaste class="w-3.5 h-3.5 text-indigo-600" />
                                <span>Isi Contoh Chat</span>
                            </button>
                        </div>

                        <textarea
                            v-model="aiRawText"
                            rows="6"
                            placeholder="Tempel laporan spend iklan &amp; chat WA di sini (bisa banyak tanggal dan beberapa advertiser sekaligus)..."
                            class="w-full text-xs font-mono rounded-xl border-slate-300 bg-white focus:border-indigo-500 focus:ring-indigo-500 p-3 leading-relaxed"
                        ></textarea>

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[11px] text-slate-500">
                                <strong>Tips:</strong> Format rapi seperti <em>Report iklan dan chat Aziz</em> cukup pakai <strong>Ekstrak Otomatis</strong> (instan &amp; gratis). Format bebas/acak pakai <strong>Analisa dengan AI</strong>.
                            </span>

                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="runAiSpendParse('local')"
                                    :disabled="aiParsing || !aiRawText.trim()"
                                    class="px-4 py-2 text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                                >
                                    <Zap class="w-3.5 h-3.5" />
                                    <span>Ekstrak Otomatis</span>
                                </button>
                                <button
                                    type="button"
                                    @click="runAiSpendParse('ai')"
                                    :disabled="aiParsing || !aiRawText.trim()"
                                    class="px-4 py-2 text-xs font-bold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 rounded-xl shadow transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                                >
                                    <Loader2 v-if="aiParsing" class="w-4 h-4 animate-spin" />
                                    <Sparkles v-else class="w-4 h-4" />
                                    <span>{{ aiParsing ? 'Membaca Laporan...' : 'Analisa dengan AI' }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Parse Feedback Banner -->
                    <div
                        v-if="aiParseStatus"
                        class="p-3 rounded-xl border text-xs font-medium flex items-center gap-2"
                        :class="aiParseStatus.used_fallback || !aiParseStatus.ok
                            ? 'bg-amber-50 border-amber-200 text-amber-800'
                            : 'bg-emerald-50 border-emerald-200 text-emerald-800'"
                    >
                        <AlertTriangle v-if="aiParseStatus.used_fallback || !aiParseStatus.ok" class="w-4 h-4 text-amber-600 shrink-0" />
                        <CheckCircle2 v-else class="w-4 h-4 text-emerald-600 shrink-0" />
                        <div>
                            <span v-if="aiParseStatus.used_fallback">
                                Mode AI fallback ke Parser Lokal ({{ aiParseStatus.ai_error }}). Berhasil mengekstrak <strong>{{ aiEntries.length }}</strong> entri tanggal.
                            </span>
                            <span v-else-if="aiParseStatus.ok">
                                Berhasil mengekstrak <strong>{{ aiEntries.length }}</strong> entri spend iklan menggunakan <strong>{{ aiParseStatus.model_used }}</strong>. Periksa &amp; edit jika perlu sebelum disimpan.
                            </span>
                            <span v-else>
                                {{ aiParseStatus.ai_error }}
                            </span>
                        </div>
                    </div>

                    <!-- Editable Parsed Entries Preview Table -->
                    <div v-if="aiEntries.length > 0" class="border border-slate-200 rounded-2xl overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs text-slate-600 border-collapse">
                                <thead class="bg-slate-100 text-[11px] font-semibold uppercase text-slate-600">
                                    <tr>
                                        <th class="p-2.5 text-center w-10">#</th>
                                        <th class="p-2.5 min-w-[150px]">Advertiser</th>
                                        <th class="p-2.5 min-w-[135px]">Tanggal</th>
                                        <th class="p-2.5 min-w-[130px]">Platform</th>
                                        <th class="p-2.5 min-w-[140px] text-right">Spend (Sblm PPN)</th>
                                        <th class="p-2.5 w-20 text-center">PPN %</th>
                                        <th class="p-2.5 min-w-[130px] text-right">Total (+PPN)</th>
                                        <th class="p-2.5 w-24 text-center">Total Chat</th>
                                        <th class="p-2.5 min-w-[100px] text-right">CPL</th>
                                        <th class="p-2.5 text-center w-12">Hapus</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    <tr v-for="(row, idx) in aiEntries" :key="idx" class="hover:bg-slate-50">
                                        <td class="p-2 text-center font-mono text-slate-400">{{ idx + 1 }}</td>
                                        <td class="p-2">
                                            <select
                                                v-model="row.advertiser_user_id"
                                                :disabled="lockAdvToSelf"
                                                class="w-full text-xs rounded-lg border-slate-300 py-1 px-2 disabled:bg-slate-100"
                                            >
                                                <option v-if="!lockAdvToSelf" :value="null">Umum / Tim</option>
                                                <option v-for="adv in selectableAdvertisers" :key="adv.id" :value="adv.id">{{ adv.name }}</option>
                                            </select>
                                            <div v-if="row.already_exists" class="text-[10px] font-bold text-amber-700 mt-0.5">
                                                {{ lockAdvToSelf ? 'Tanggal sudah ada (terkunci Adv)' : 'Sudah ada -> akan update' }}
                                            </div>
                                        </td>
                                        <td class="p-2">
                                            <input type="date" v-model="row.metric_date" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2" />
                                        </td>
                                        <td class="p-2">
                                            <select v-model="row.ad_platform_id" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2">
                                                <option v-for="p in platforms" :key="p.id" :value="p.id">{{ p.name }}</option>
                                            </select>
                                        </td>
                                        <td class="p-2">
                                            <input type="number" min="0" step="1000" v-model.number="row.spend_before_tax" class="w-full text-xs text-right rounded-lg border-slate-300 py-1 px-2 font-mono font-bold" />
                                        </td>
                                        <td class="p-2">
                                            <input type="number" min="0" step="0.1" v-model.number="row.tax_percent" class="w-full text-xs text-center rounded-lg border-slate-300 py-1 px-1 font-mono" />
                                        </td>
                                        <td class="p-2 text-right font-mono font-bold text-emerald-700">
                                            {{ formatCurrency(calcRowTotal(row)) }}
                                        </td>
                                        <td class="p-2">
                                            <input type="number" min="0" v-model.number="row.total_chats" class="w-full text-xs text-center rounded-lg border-slate-300 py-1 px-1 font-mono font-bold text-indigo-700" />
                                        </td>
                                        <td class="p-2 text-right font-mono font-semibold text-slate-700">
                                            {{ formatCurrency(calcRowCpl(row)) }}
                                        </td>
                                        <td class="p-2 text-center">
                                            <button type="button" @click="removeAiEntry(idx)" class="p-1 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer">
                                                <Trash2 class="w-3.5 h-3.5" />
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="p-4 border-t border-slate-200 bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-3 text-xs">
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200">
                            <span class="text-slate-400 mr-1">Total Baris:</span>
                            <strong class="text-slate-800">{{ aiEntries.length }} Hari</strong>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200">
                            <span class="text-slate-400 mr-1">Spend (+PPN):</span>
                            <strong class="font-mono text-emerald-700">{{ formatCurrency(aiEntriesSummary.totalSpend) }}</strong>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200">
                            <span class="text-slate-400 mr-1">Total Chat:</span>
                            <strong class="font-mono text-indigo-700">{{ aiEntriesSummary.totalChats }}</strong>
                        </div>
                        <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200">
                            <span class="text-slate-400 mr-1">Rata-rata CPL:</span>
                            <strong class="font-mono text-slate-800">{{ formatCurrency(aiEntriesSummary.avgCpl) }}</strong>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 self-end sm:self-auto">
                        <button type="button" @click="showAiModal = false" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-200 rounded-xl transition cursor-pointer">
                            Tutup
                        </button>
                        <button
                            type="button"
                            @click="saveAiEntriesBatch"
                            :disabled="aiSaving || aiEntries.length === 0"
                            class="px-5 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-xl shadow transition flex items-center gap-2 cursor-pointer"
                        >
                            <Loader2 v-if="aiSaving" class="w-4 h-4 animate-spin" />
                            <span>Simpan Semua ke Spend Iklan ({{ aiEntries.length }} Data)</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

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

