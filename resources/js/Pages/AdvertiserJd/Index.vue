<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import {
    Wallet, ShoppingBag, PackageCheck, Clock, AlertTriangle,
    CheckCircle2, Banknote, Megaphone, ExternalLink, X,
    Filter, CheckSquare, BarChart3, PieChart
} from 'lucide-vue-next';
import { formatDate, formatDayName, formatDateTime } from '@/utils/date';
import { formatBox } from '@/utils/number';
import {
    formatFullCurrency,
    chartLegendOptions,
    chartTooltipOptions,
    currencyYAxisOptions,
    categoryXAxisOptions,
    baseChartLayoutPadding,
} from '@/utils/chart';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ChartModeToggle from '@/Components/ChartModeToggle.vue';
import InteractiveChart from '@/Components/InteractiveChart.vue';
import PaymentMethodBadge from '@/Components/PaymentMethodBadge.vue';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';
import { courierBadgeMeta, shippingStatusMeta } from '@/utils/badges';
import { useEscapeKey } from '@/composables/useEscapeKey';

const props = defineProps<{
    summary: {
        totalOrders: number;
        totalBox: number;
        deliveredCount: number;
        inProcessCount: number;
        returnCount: number;
        grossRevenue: number;
        adSpend: number;
        totalChats: number;
        avgCpl: number;
        roas: number;
        grossProfit: number;
        netProfit: number;
        deliveredProfit: number;
        siapCairCount: number;
        siapCairProfit: number;
        sudahTfCount: number;
        sudahTfProfit: number;
    };
    advertiserSummaries: any[];
    orders: any;
    payoutLogs: any[];
    teams: Array<{ id: number; code: string; name: string }>;
    advertisers: any[];
    filters: {
        start_date: string;
        end_date: string;
        team_id: number | null;
        advertiser_id: number | string;
        shipping_status: string;
        payout_status: string;
        per_page?: number;
    };
    permissions: {
        canManagePayouts: boolean;
        canManageOrders?: boolean;
        currentUserId: number;
    };
}>();

const startDate = ref(props.filters.start_date || '');
const endDate = ref(props.filters.end_date || '');
const selectedTeamId = ref<string | number>(props.filters.team_id || '');
const selectedAdvertiserId = ref<string | number>(props.filters.advertiser_id || '');
const shippingStatus = ref(props.filters.shipping_status || '');
const payoutStatus = ref(props.filters.payout_status || '');
const perPage = ref<number>(Number(props.filters.per_page || 20));

const selectedOrderIds = ref<number[]>([]);

// Modal Catat Pencairan / Tandai Sudah TF
const showTransferModal = ref(false);
const transferForm = useForm({
    order_ids: [] as number[],
    transfer_reference: '',
    notes: '',
});
const transferTargetLabel = ref('');
const transferTargetAmount = ref(0);

useEscapeKey(() => {
    if (showTransferModal.value && !transferForm.processing) {
        showTransferModal.value = false;
    }
});

const pageOrders = computed<any[]>(() => props.orders?.data || []);

const eligibleSelectableOrders = computed(() =>
    pageOrders.value.filter(o => o.advertiser_is_jd && o.shipping_status === 'terkirim' && o.jd_payout_status !== 'sudah_tf')
);

const selectedOrderObjects = computed(() =>
    pageOrders.value.filter(o => selectedOrderIds.value.includes(o.id))
);

const selectedProfitSum = computed(() =>
    selectedOrderObjects.value.reduce((acc, o) => acc + Number(o.gross_profit || 0), 0)
);

const selectedTransferableOrders = computed(() =>
    selectedOrderObjects.value.filter(o => o.advertiser_is_jd && o.shipping_status === 'terkirim' && o.jd_payout_status !== 'sudah_tf')
);

// Client pagination for Catatan Riwayat Pencairan (default 20, options 20/50/100)
const logsPerPage = ref<number>(20);
const logsPage = ref<number>(1);
const logsTotalPages = computed(() => Math.max(1, Math.ceil((props.payoutLogs?.length || 0) / logsPerPage.value)));
const paginatedLogs = computed(() => {
    const start = (logsPage.value - 1) * logsPerPage.value;
    return (props.payoutLogs || []).slice(start, start + logsPerPage.value);
});
const logsFrom = computed(() => (props.payoutLogs?.length ? (logsPage.value - 1) * logsPerPage.value + 1 : 0));
const logsTo = computed(() => Math.min(logsPage.value * logsPerPage.value, props.payoutLogs?.length || 0));

watch([() => props.payoutLogs, logsPerPage], () => {
    logsPage.value = 1;
});

function formatCurrency(val: number): string {
    return formatFullCurrency(val);
}

const hasFinancialChartActivity = computed(() =>
    (props.advertiserSummaries || []).some(
        (a: any) =>
            Number(a.gross_revenue || 0) !== 0 ||
            Number(a.ad_spend || 0) !== 0 ||
            Number(a.net_delivered_after_ads || 0) !== 0
    )
);

const hasPayoutChartActivity = computed(() => {
    const siapCair = Math.max(0, Number(props.summary?.siapCairProfit || 0));
    const sudahTf = Math.max(0, Number(props.summary?.sudahTfProfit || 0));
    const gross = Math.max(0, Number(props.summary?.grossProfit || 0));
    return siapCair > 0 || sudahTf > 0 || gross > 0;
});

const advFinancialChartConfig = computed(() => {
    const list = (props.advertiserSummaries || []).slice(0, 12);
    return {
        data: {
            labels: list.map((a: any) => a.cs_code || a.name),
            datasets: [
                {
                    label: 'Omset • Rp',
                    data: list.map((a: any) => Number(a.gross_revenue || 0)),
                    backgroundColor: 'rgba(99, 102, 241, 0.8)',
                    borderColor: '#4f46e5',
                    borderWidth: 1.5,
                    borderRadius: 6,
                    maxBarThickness: 28,
                },
                {
                    label: 'Spend Iklan + PPN • Rp',
                    data: list.map((a: any) => Number(a.ad_spend || 0)),
                    backgroundColor: 'rgba(244, 63, 94, 0.82)',
                    borderColor: '#e11d48',
                    borderWidth: 1.5,
                    borderRadius: 6,
                    maxBarThickness: 28,
                },
                {
                    label: 'Net Profit Sampai • Rp',
                    data: list.map((a: any) => Number(a.net_delivered_after_ads || 0)),
                    backgroundColor: 'rgba(16, 185, 129, 0.84)',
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

const jdPayoutChartConfig = computed(() => {
    const siapCair = Math.max(0, Number(props.summary?.siapCairProfit || 0));
    const sudahTf = Math.max(0, Number(props.summary?.sudahTfProfit || 0));
    const lainnya = Math.max(0, Number(props.summary?.grossProfit || 0) - siapCair - sudahTf);
    const total = siapCair + sudahTf + lainnya;

    return {
        data: {
            labels: ['Siap Cair (JD)', 'Sudah Dicairkan (JD)', 'Proses / Non-JD'],
            datasets: [
                {
                    data: [siapCair, sudahTf, lainnya],
                    backgroundColor: ['#0d9488', '#10b981', '#94a3b8'],
                    borderColor: '#ffffff',
                    borderWidth: 3,
                    hoverOffset: 6,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            layout: baseChartLayoutPadding(),
            cutout: '64%',
            plugins: {
                legend: chartLegendOptions('bottom'),
                tooltip: chartTooltipOptions((ctx) => {
                    const val = Number(ctx.raw || 0);
                    const pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0.0';
                    return ` ${ctx.label}: ${formatCurrency(val)} (${pct}%)`;
                }),
            },
        },
    };
});

function applyFilter() {
    selectedOrderIds.value = [];
    router.get(route('advertiser-jd.index'), {
        start_date: startDate.value || undefined,
        end_date: endDate.value || undefined,
        team_id: selectedTeamId.value || undefined,
        advertiser_id: selectedAdvertiserId.value || undefined,
        shipping_status: shippingStatus.value || undefined,
        payout_status: payoutStatus.value || undefined,
        per_page: perPage.value,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function handlePerPageChange(nextPerPage: number) {
    perPage.value = nextPerPage;
    applyFilter();
}

function focusAdvertiser(advId: number | string) {
    selectedAdvertiserId.value = selectedAdvertiserId.value === advId ? '' : advId;
    applyFilter();
}

function toggleSelectAllEligible(e: Event) {
    const checked = (e.target as HTMLInputElement).checked;
    selectedOrderIds.value = checked ? eligibleSelectableOrders.value.map(o => o.id) : [];
}

function updateOrderShippingStatus(orderId: number, e: Event) {
    const target = e.target as HTMLSelectElement;
    router.patch(route('orders.update-status', orderId), {
        shipping_status: target.value,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function openTransferModalForOrders(ordersList: any[]) {
    const transferable = ordersList.filter(o => o.advertiser_is_jd && o.shipping_status === 'terkirim' && o.jd_payout_status !== 'sudah_tf');
    if (!transferable.length) return;
    transferForm.clearErrors();
    transferForm.order_ids = transferable.map(o => o.id);
    transferForm.transfer_reference = '';
    transferForm.notes = '';
    transferTargetLabel.value = transferable.length === 1
        ? `Order ${transferable[0].customer?.name || transferable[0].advertiser?.name || 'JD'} (${formatDate(transferable[0].order_date)})`
        : `${transferable.length} Order Terpilih`;
    transferTargetAmount.value = transferable.reduce((s, o) => s + Number(o.gross_profit || 0), 0);
    showTransferModal.value = true;
}

function openTransferModalForAdvertiserSummary(advSummary: any) {
    if (!advSummary.is_junior_dealer) return;
    const readyIds: number[] = advSummary.siap_cair_order_ids || [];
    if (!readyIds.length) return;
    transferForm.clearErrors();
    transferForm.order_ids = readyIds;
    transferForm.transfer_reference = '';
    transferForm.notes = '';
    transferTargetLabel.value = `${advSummary.name} (${readyIds.length} Paket Terkirim Siap Cair)`;
    transferTargetAmount.value = Number(advSummary.siap_cair_profit || 0);
    showTransferModal.value = true;
}

function submitMarkTransferred() {
    transferForm.post(route('advertiser-jd.mark-transferred'), {
        preserveScroll: true,
        onSuccess: () => {
            showTransferModal.value = false;
            selectedOrderIds.value = [];
        },
    });
}

function payoutBadgeInfo(order: any) {
    if (!order.advertiser_is_jd) {
        return { label: 'Advertiser • Tdk Cair', cls: 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-200' };
    }
    if (order.jd_payout_status === 'sudah_tf') {
        return { label: 'Sudah Dicairkan', cls: 'bg-emerald-600 text-white shadow-2xs' };
    }
    if (order.shipping_status === 'return') {
        return { label: 'Return • Tidak Cair', cls: 'bg-rose-100 text-rose-800 ring-1 ring-inset ring-rose-500/30' };
    }
    if (order.shipping_status !== 'terkirim') {
        return { label: 'Belum Sampai', cls: 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-300' };
    }
    return { label: 'Bisa Dicairkan', cls: 'bg-teal-100 text-teal-800 ring-1 ring-inset ring-teal-500/30' };
}
</script>

<template>
    <Head title="Portal JD &amp; Monitoring Advertiser" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 ring-1 ring-inset ring-emerald-600/20 uppercase tracking-wide">
                            <Wallet class="w-3.5 h-3.5 text-emerald-700" />
                            <span>Pencairan Khusus JD • Modal Sendiri</span>
                        </span>
                        <h2 class="text-xl font-bold leading-tight text-slate-900">
                            Portal Monitoring Advertiser &amp; Pencairan Dana JD
                        </h2>
                    </div>
                    <p class="text-xs text-slate-500 mt-1">
                        Monitoring penjualan, order, &amp; biaya iklan untuk Advertiser dan Junior Dealer. Fitur <strong>Tandai Cair</strong> hanya aktif untuk anggota JD modal sendiri.
                    </p>
                </div>

                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <Link
                        :href="route('ads.daily-analysis')"
                        class="px-3 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-xl transition flex items-center gap-1.5 shadow-2xs"
                    >
                        <Megaphone class="w-3.5 h-3.5 text-indigo-600" />
                        <span>Input Iklan Harian</span>
                    </Link>
                    <button
                        v-if="permissions.canManagePayouts && selectedTransferableOrders.length > 0"
                        @click="openTransferModalForOrders(selectedTransferableOrders)"
                        type="button"
                        class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <Banknote class="w-3.5 h-3.5" />
                        <span>Tandai Cair &bull; {{ selectedTransferableOrders.length }}</span>
                    </button>
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <!-- Flash / Validation Errors -->
            <div
                v-if="$page.props.errors && Object.keys($page.props.errors).length > 0"
                class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700 font-medium flex items-center gap-2"
            >
                <AlertTriangle class="w-4 h-4 shrink-0 text-rose-600" />
                <span>{{ Object.values($page.props.errors).join(' | ') }}</span>
            </div>

            <!-- 1. Unified Filter Bar -->
            <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm flex flex-wrap items-center gap-3">
                <div>
                    <label class="block text-[10px] uppercase font-bold text-slate-400 mb-0.5">Periode</label>
                    <MetaDateRangePicker
                        v-model:start-date="startDate"
                        v-model:end-date="endDate"
                        allow-clear
                        empty-label="Semua Tanggal"
                        align="left"
                        @apply="applyFilter"
                    />
                </div>

                <div>
                    <label class="block text-[10px] uppercase font-bold text-slate-400 mb-0.5">Tim</label>
                    <select v-model="selectedTeamId" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-medium">
                        <option value="">Semua Tim</option>
                        <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[10px] uppercase font-bold text-slate-400 mb-0.5">JD / Advertiser</label>
                    <select v-model="selectedAdvertiserId" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-semibold text-indigo-900">
                        <option value="">Semua JD &amp; Advertiser ({{ advertiserSummaries.length }})</option>
                        <option v-for="adv in advertisers" :key="adv.id" :value="adv.id">
                            {{ adv.name }} ({{ adv.is_junior_dealer ? 'JD' : 'Adv' }} • {{ adv.cs_code }})
                        </option>
                    </select>
                </div>

                <div>
                    <label class="block text-[10px] uppercase font-bold text-slate-400 mb-0.5">Status Paket</label>
                    <select v-model="shippingStatus" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-1.5 px-3">
                        <option value="">Semua Status Kirim</option>
                        <option value="terkirim">Terkirim • Sudah Sampai</option>
                        <option value="dalam_proses">Dalam Proses</option>
                        <option value="proses_cair">Proses Cair</option>
                        <option value="bermasalah">Bermasalah</option>
                        <option value="return">Return</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[10px] uppercase font-bold text-slate-400 mb-0.5">Status Pencairan JD</label>
                    <select v-model="payoutStatus" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-1.5 px-3">
                        <option value="">Semua Status Dana</option>
                        <option value="siap_cair">Bisa Dicairkan • Khusus JD</option>
                        <option value="sudah_tf">Sudah Dicairkan • JD</option>
                        <option value="belum_sampai">Belum Sampai • JD</option>
                        <option value="non_jd">Advertiser Biasa • Tdk Cair</option>
                    </select>
                </div>
            </div>

            <!-- 2. 5 Consolidated KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div class="om-kpi-card border-t-violet-500 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Penjualan &amp; Paket</span>
                        <div class="p-2 rounded-xl bg-violet-50 text-violet-600">
                            <ShoppingBag class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2">
                        <div class="text-lg font-black text-slate-900 font-mono">{{ formatCurrency(summary.grossRevenue) }}</div>
                        <div class="text-[11px] text-slate-500 mt-1 pt-2 border-t border-slate-100">
                            <strong class="text-emerald-700">{{ summary.deliveredCount }} Sampai</strong> &bull; {{ summary.inProcessCount }} Proses &bull; {{ summary.returnCount }} Retur
                        </div>
                    </div>
                </div>

                <div class="om-kpi-card border-t-rose-500 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Biaya Iklan + PPN 1%</span>
                        <div class="p-2 rounded-xl bg-rose-50 text-rose-600">
                            <Megaphone class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2">
                        <div class="text-lg font-black text-rose-600 font-mono">{{ formatCurrency(summary.adSpend) }}</div>
                        <div class="text-[11px] text-slate-500 mt-1 pt-2 border-t border-slate-100">
                            {{ summary.totalChats }} Chat &bull; ROAS <strong class="text-slate-800">{{ summary.roas }}x</strong>
                        </div>
                    </div>
                </div>

                <div class="om-kpi-card border-t-emerald-500 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Profit Paket Sampai</span>
                        <div class="p-2 rounded-xl bg-emerald-50 text-emerald-600">
                            <PackageCheck class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2">
                        <div class="text-lg font-black text-emerald-600 font-mono">{{ formatCurrency(summary.deliveredProfit) }}</div>
                        <div class="text-[11px] text-slate-500 mt-1 pt-2 border-t border-slate-100">
                            Net stlh iklan: <strong :class="summary.netProfit >= 0 ? 'text-emerald-700' : 'text-rose-600'">{{ formatCurrency(summary.netProfit) }}</strong>
                        </div>
                    </div>
                </div>

                <div class="om-kpi-card border-t-teal-500 bg-teal-50/30 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-teal-700 uppercase tracking-wider">Bisa Dicairkan • JD</span>
                        <div class="p-2 rounded-xl bg-teal-100 text-teal-700">
                            <Clock class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2">
                        <div class="text-lg font-black text-teal-700 font-mono">{{ formatCurrency(summary.siapCairProfit) }}</div>
                        <div class="text-[11px] text-slate-600 mt-1 pt-2 border-t border-teal-200/70">
                            <strong>{{ summary.siapCairCount }} paket JD</strong> siap ditandai cair
                        </div>
                    </div>
                </div>

                <div class="bg-gradient-to-br from-emerald-600 to-teal-700 text-white p-4 rounded-2xl shadow-md border border-emerald-700 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-wider opacity-90">Sudah Dicairkan • JD</span>
                        <div class="p-2 rounded-xl bg-white/20">
                            <Banknote class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2">
                        <div class="text-lg font-black font-mono">{{ formatCurrency(summary.sudahTfProfit) }}</div>
                        <div class="text-[11px] opacity-90 mt-1 pt-2 border-t border-white/20">
                            {{ summary.sudahTfCount }} order JD tercatat sudah dicairkan
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2.5 Visual Charts: Perbandingan Performa Advertiser/JD & Status Pencairan -->
            <div v-if="advertiserSummaries.length > 0" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 om-panel p-5 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-indigo-50 text-indigo-600">
                                <BarChart3 class="w-4 h-4" />
                            </div>
                            <div>
                                <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                    Omset, Spend Iklan &amp; Net Profit per JD / Advertiser
                                </h3>
                                <p class="text-[11px] text-slate-500">Perbandingan efisiensi iklan terhadap profit terkirim masing-masing pengiklan</p>
                            </div>
                        </div>
                        <ChartModeToggle />
                    </div>
                    <div class="h-80 w-full">
                        <InteractiveChart
                            v-if="hasFinancialChartActivity"
                            type="bar"
                            :data="advFinancialChartConfig.data"
                            :options="advFinancialChartConfig.options"
                        />
                        <div v-else class="h-full flex flex-col items-center justify-center text-center text-slate-400 text-xs px-4 rounded-xl border border-dashed border-slate-200 bg-slate-50/40">
                            <BarChart3 class="w-8 h-8 text-slate-300 mb-1.5" />
                            <span>Belum ada penjualan atau spend iklan JD &amp; Advertiser pada periode ini.</span>
                        </div>
                    </div>
                </div>

                <div class="om-panel p-5 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-teal-50 text-teal-600">
                                <PieChart class="w-4 h-4" />
                            </div>
                            <div>
                                <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                    Komposisi Dana Pencairan JD
                                </h3>
                                <p class="text-[11px] text-slate-500">Siap cair vs sudah TF vs non-cair</p>
                            </div>
                        </div>
                        <ChartModeToggle />
                    </div>
                    <div class="h-80 w-full">
                        <InteractiveChart
                            v-if="hasPayoutChartActivity"
                            type="doughnut"
                            :data="jdPayoutChartConfig.data"
                            :options="jdPayoutChartConfig.options"
                        />
                        <div v-else class="h-full flex flex-col items-center justify-center text-center text-slate-400 text-xs px-4 rounded-xl border border-dashed border-slate-200 bg-slate-50/40">
                            <PieChart class="w-8 h-8 text-slate-300 mb-1.5" />
                            <span>Belum ada akumulasi profit atau pencairan JD pada periode ini.</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Rekap Per-JD & Advertiser (Readable spacious table) -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-teal-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                            Rekap Per Junior Dealer (JD) &amp; Advertiser
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Anggota bertipe <strong>JD (Modal Sendiri)</strong> dapat mencairkan profit, sedangkan <strong>Advertiser (Modal Tim)</strong> hanya untuk monitoring performa
                        </p>
                    </div>
                    <span v-if="selectedAdvertiserId" class="text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-3 py-1 rounded-full">
                        Filter Aktif — Klik lagi baris anggota untuk melihat semua
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">Anggota (JD / Advertiser)</th>
                                <th class="px-4 py-3.5 text-center">Status Paket Sampai</th>
                                <th class="px-4 py-3.5 text-right">Omset &amp; Order</th>
                                <th class="px-4 py-3.5 text-right">Biaya Iklan</th>
                                <th class="px-4 py-3.5 text-right">Profit Sampai &amp; Net</th>
                                <th class="px-4 py-3.5 text-right">Bisa Dicairkan (JD)</th>
                                <th class="px-4 py-3.5 text-right">Sudah Dicairkan (JD)</th>
                                <th class="px-4 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="adv in advertiserSummaries"
                                :key="adv.advertiser_id"
                                :class="{ '!bg-indigo-50/80': Number(selectedAdvertiserId) === adv.advertiser_id }"
                            >
                                <td class="px-4 py-3.5">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-bold text-slate-900">{{ adv.name }}</span>
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-extrabold"
                                            :class="adv.is_junior_dealer ? 'bg-emerald-100 text-emerald-800 ring-1 ring-inset ring-emerald-500/30' : 'bg-slate-200/80 text-slate-700 ring-1 ring-inset ring-slate-300'"
                                        >
                                            {{ adv.is_junior_dealer ? 'JD (Modal Sendiri)' : 'Advertiser (Modal Tim)' }}
                                        </span>
                                    </div>
                                    <div class="text-xs text-slate-400 font-mono mt-0.5">Kode: {{ adv.cs_code }}</div>
                                </td>

                                <td class="px-4 py-3.5 text-center">
                                    <div class="inline-flex items-center gap-1 text-[11px] font-bold">
                                        <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700">{{ adv.delivered_orders }} Sampai</span>
                                        <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-700">{{ adv.in_process_orders }} Proses</span>
                                        <span v-if="adv.return_orders > 0" class="px-2 py-0.5 rounded bg-rose-50 text-rose-700">{{ adv.return_orders }} Retur</span>
                                    </div>
                                    <div class="w-28 mx-auto h-1.5 bg-slate-200 rounded-full overflow-hidden mt-1.5">
                                        <div class="h-full bg-emerald-500 rounded-full" :style="{ width: adv.delivered_rate + '%' }"></div>
                                    </div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">{{ adv.delivered_rate }}% terkirim</div>
                                </td>

                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatCurrency(adv.gross_revenue) }}</div>
                                    <div class="text-xs text-slate-500 font-sans">{{ adv.total_orders }} Order ({{ formatBox(adv.total_box) }} Box)</div>
                                </td>

                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-bold text-rose-600">{{ formatCurrency(adv.ad_spend) }}</div>
                                    <div class="text-xs text-slate-500 font-sans">{{ adv.total_chats }} Chat &bull; ROAS {{ adv.roas }}x</div>
                                </td>

                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-bold text-emerald-700">{{ formatCurrency(adv.delivered_profit) }}</div>
                                    <div class="text-xs font-sans" :class="adv.net_delivered_after_ads >= 0 ? 'text-indigo-600 font-semibold' : 'text-rose-500'">
                                        Net - Iklan: <span class="font-mono">{{ formatCurrency(adv.net_delivered_after_ads) }}</span>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <template v-if="adv.is_junior_dealer">
                                        <div class="font-bold text-teal-700">{{ formatCurrency(adv.siap_cair_profit) }}</div>
                                        <div class="text-xs text-slate-500 font-sans">{{ adv.siap_cair_count }} paket</div>
                                    </template>
                                    <span v-else class="text-xs font-sans text-slate-400">Tidak Cair (Non-JD)</span>
                                </td>

                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <template v-if="adv.is_junior_dealer">
                                        <div class="font-bold text-emerald-600">{{ formatCurrency(adv.sudah_tf_profit) }}</div>
                                        <div class="text-xs text-slate-500 font-sans">{{ adv.sudah_tf_count }} paket</div>
                                    </template>
                                    <span v-else class="text-xs font-sans text-slate-400">-</span>
                                </td>

                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="focusAdvertiser(adv.advertiser_id)"
                                            class="px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer"
                                            :class="Number(selectedAdvertiserId) === adv.advertiser_id
                                                ? 'bg-indigo-600 text-white border-indigo-600'
                                                : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                                        >
                                            <Filter class="w-3 h-3 inline mr-1" />
                                            <span>{{ Number(selectedAdvertiserId) === adv.advertiser_id ? 'Semua' : 'Filter' }}</span>
                                        </button>
                                        <button
                                            v-if="permissions.canManagePayouts && adv.is_junior_dealer && adv.siap_cair_count > 0"
                                            type="button"
                                            @click="openTransferModalForAdvertiserSummary(adv)"
                                            class="px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-700 transition cursor-pointer shadow-2xs"
                                        >
                                            Tandai Cair ({{ adv.siap_cair_count }})
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="advertiserSummaries.length === 0">
                                <td colspan="8" class="text-center py-10 text-slate-400">Belum ada data Advertiser / Junior Dealer pada periode ini.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 4. Tabel Monitoring Status Paket & Penanda Pencairan Per-Order (Clean 7 columns, 20/50/100 limit) -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <CheckSquare class="w-4 h-4 text-indigo-600" />
                            <span>Daftar Paket Order &amp; Penanda Pencairan (Khusus JD)</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Hanya order milik <strong>JD</strong> yang berstatus <strong>Terkirim</strong> dapat ditandai cair (<strong>Tandai Cair</strong>).
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <span v-if="selectedOrderIds.length > 0" class="text-xs font-bold text-slate-700 bg-white border border-slate-200 px-3 py-1.5 rounded-xl">
                            {{ selectedOrderIds.length }} dipilih ({{ formatCurrency(selectedProfitSum) }})
                        </span>

                        <button
                            v-if="permissions.canManagePayouts && selectedTransferableOrders.length > 0"
                            type="button"
                            @click="openTransferModalForOrders(selectedTransferableOrders)"
                            class="px-3.5 py-1.5 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow-xs transition cursor-pointer flex items-center gap-1.5"
                        >
                            <Banknote class="w-3.5 h-3.5" />
                            <span>Tandai Cair / Sudah TF ({{ selectedTransferableOrders.length }})</span>
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5 w-10 text-center">
                                    <input
                                        type="checkbox"
                                        @change="toggleSelectAllEligible"
                                        :checked="eligibleSelectableOrders.length > 0 && selectedOrderIds.length === eligibleSelectableOrders.length"
                                        title="Pilih semua paket JD yang sudah Terkirim & belum dicatat cair"
                                        class="rounded border-slate-300 text-indigo-600"
                                    />
                                </th>
                                <th class="px-4 py-3.5">Hari, Tgl &amp; Pengiklan</th>
                                <th class="px-4 py-3.5">Pelanggan &amp; Paket</th>
                                <th class="px-4 py-3.5 text-right">Omset &amp; Tagihan</th>
                                <th class="px-4 py-3.5 text-right">Gross Profit</th>
                                <th class="px-4 py-3.5">Status Paket</th>
                                <th class="px-4 py-3.5">Status &amp; Tanda Cair</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="order in pageOrders"
                                :key="order.id"
                                :class="{ '!bg-emerald-50/70': order.advertiser_is_jd && order.jd_payout_status === 'sudah_tf' }"
                            >
                                <td class="px-4 py-3.5 text-center align-top">
                                    <input
                                        type="checkbox"
                                        :value="order.id"
                                        v-model="selectedOrderIds"
                                        :disabled="!order.advertiser_is_jd || order.shipping_status !== 'terkirim' || order.jd_payout_status === 'sudah_tf'"
                                        :title="!order.advertiser_is_jd ? 'Order Advertiser (bukan JD)' : (order.shipping_status !== 'terkirim' ? 'Paket belum Terkirim / Sampai' : (order.jd_payout_status === 'sudah_tf' ? 'Sudah Dicairkan' : 'Pilih order untuk ditandai cair'))"
                                        class="rounded border-slate-300 text-indigo-600 disabled:opacity-40 cursor-pointer mt-1"
                                    />
                                </td>

                                <td class="px-4 py-3.5 align-top whitespace-nowrap">
                                    <div class="font-bold text-slate-900">
                                        <span class="capitalize">{{ formatDayName(order.order_date) }}</span>, {{ formatDate(order.order_date) }}
                                    </div>
                                    <div class="mt-1 flex items-center gap-1.5 text-xs">
                                        <span class="font-semibold text-slate-800">{{ order.advertiser?.name || 'Umum' }}</span>
                                        <span
                                            class="px-1.5 py-0 rounded text-[10px] font-bold"
                                            :class="order.advertiser_is_jd ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'"
                                        >
                                            {{ order.advertiser_is_jd ? 'JD' : 'Adv' }}
                                        </span>
                                        <span class="text-slate-400">• CS {{ order.cs?.name || '-' }}</span>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 align-top">
                                    <div class="font-semibold text-slate-900">{{ order.customer?.name }}</div>
                                    <div class="mt-1 flex items-center gap-1.5 max-w-[240px]">
                                        <ProductBrandBadges :label="order.item_label" size="xs" />
                                        <span class="text-xs text-slate-600 truncate" :title="order.item_label">
                                            {{ order.item_label }} ({{ formatBox(order.total_box) }} Box)
                                        </span>
                                    </div>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs">
                                        <PaymentMethodBadge
                                            :code="order.payment_method?.code"
                                            :name="order.payment_method?.name"
                                            size="xs"
                                        />
                                        <span
                                            class="inline-flex items-center gap-1 uppercase text-[10px] font-bold px-2 py-0.5 rounded-full ring-1 ring-inset"
                                            :class="courierBadgeMeta(order.courier?.code).badgeClass"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full" :class="courierBadgeMeta(order.courier?.code).dotClass"></span>
                                            <span>{{ order.courier?.code?.toUpperCase() }}</span>
                                        </span>
                                        <a
                                            v-if="order.tracking_number"
                                            :href="order.tracking_url"
                                            target="_blank"
                                            class="font-mono text-indigo-600 hover:underline inline-flex items-center gap-0.5"
                                        >
                                            <span>{{ order.tracking_number }}</span>
                                            <ExternalLink class="w-3 h-3" />
                                        </a>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap align-top">
                                    <div class="font-semibold text-slate-900">{{ formatCurrency(order.gross_revenue) }}</div>
                                    <div class="text-xs text-slate-400 font-sans mt-0.5">
                                        Tagihan: <span class="font-mono">{{ formatCurrency(order.cogs_total) }}</span>
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 text-right font-mono font-extrabold whitespace-nowrap align-top text-sm" :class="Number(order.gross_profit) >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                    {{ formatCurrency(order.gross_profit) }}
                                </td>

                                <td class="px-4 py-3.5 align-top whitespace-nowrap">
                                    <select
                                        v-if="permissions.canManageOrders"
                                        :value="order.shipping_status"
                                        @change="updateOrderShippingStatus(order.id, $event)"
                                        class="text-xs rounded-xl py-1.5 pl-2.5 pr-7 font-bold border-0 ring-1 ring-inset cursor-pointer"
                                        :class="shippingStatusMeta(order.shipping_status).selectClass"
                                    >
                                        <option value="dalam_proses">Dalam Proses</option>
                                        <option value="terkirim">Terkirim (Sampai)</option>
                                        <option value="proses_cair">Proses Cair</option>
                                        <option value="return">Return</option>
                                        <option value="bermasalah">Bermasalah</option>
                                    </select>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-xs font-bold ring-1 ring-inset"
                                        :class="shippingStatusMeta(order.shipping_status).badgeClass"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full" :class="shippingStatusMeta(order.shipping_status).dotClass"></span>
                                        <span>{{ shippingStatusMeta(order.shipping_status).label }}</span>
                                    </span>
                                </td>

                                <td class="px-4 py-3.5 align-top whitespace-nowrap">
                                    <div class="flex flex-col items-start gap-1.5">
                                        <span
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                            :class="payoutBadgeInfo(order).cls"
                                        >
                                            <CheckCircle2 v-if="order.advertiser_is_jd && order.jd_payout_status === 'sudah_tf'" class="w-3 h-3" />
                                            <span>{{ payoutBadgeInfo(order).label }}</span>
                                        </span>

                                        <button
                                            v-if="order.advertiser_is_jd && permissions.canManagePayouts && order.shipping_status === 'terkirim' && order.jd_payout_status !== 'sudah_tf'"
                                            type="button"
                                            @click="openTransferModalForOrders([order])"
                                            class="px-3 py-1 rounded-xl text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-700 transition cursor-pointer shadow-2xs"
                                        >
                                            Tandai Cair
                                        </button>

                                        <div v-if="order.advertiser_is_jd && order.jd_transferred_at" class="text-[11px] text-emerald-700 font-medium">
                                            {{ formatDate(order.jd_transferred_at) }}
                                            <span v-if="order.jd_transfer_reference" class="font-mono">• {{ order.jd_transfer_reference }}</span>
                                            <span v-if="order.jd_transferred_by?.name" class="text-slate-400"> ({{ order.jd_transferred_by.name }})</span>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="pageOrders.length === 0">
                                <td colspan="7" class="text-center py-12 text-slate-400">
                                    Tidak ada data order untuk filter ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="server"
                    :from="orders?.from"
                    :to="orders?.to"
                    :total="orders?.total || 0"
                    :per-page="perPage"
                    :links="orders?.links || []"
                    item-label="order"
                    @update:per-page="handlePerPageChange"
                />
            </div>

            <!-- 5. Catatan Riwayat Pencairan Dana Junior Dealer (JD) -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-emerald-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <Banknote class="w-4 h-4 text-emerald-600" />
                            <span>Catatan Riwayat Pencairan Dana JD (Sudah Dicairkan / TF)</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Log pencatatan transfer pencairan khusus Junior Dealer (JD) lengkap dengan order terkait dan nominal profit
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">Kode Catatan &amp; Tgl Cair</th>
                                <th class="px-4 py-3.5">Junior Dealer (JD)</th>
                                <th class="px-4 py-3.5 text-center">Order Dicairkan</th>
                                <th class="px-4 py-3.5 text-right">Ref. Modal Iklan</th>
                                <th class="px-4 py-3.5 text-right">Nominal Dicairkan</th>
                                <th class="px-4 py-3.5">Bukti / Catatan TF</th>
                                <th class="px-4 py-3.5 text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="log in paginatedLogs" :key="log.id">
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-bold font-mono text-slate-900">{{ log.request_code }}</div>
                                    <div class="text-xs text-slate-400">{{ formatDateTime(log.transferred_at || log.created_at) }}</div>
                                </td>

                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-slate-900">{{ log.advertiser?.name || '-' }}</div>
                                    <div class="text-xs text-slate-400">Dicatat: {{ log.transferred_by?.name || '-' }}</div>
                                </td>

                                <td class="px-4 py-3.5 text-center">
                                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold text-xs">
                                        {{ log.orders_count }} Paket
                                    </span>
                                    <div v-if="log.orders?.length" class="text-[11px] text-slate-500 mt-1 max-w-[220px] truncate mx-auto">
                                        {{ Array.from(new Set(log.orders.map((o: any) => formatDate(o.order_date)))).join(', ') }}
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 text-right font-mono text-rose-600 whitespace-nowrap">
                                    {{ formatCurrency(log.ad_spend_reference) }}
                                </td>

                                <td class="px-4 py-3.5 text-right font-mono font-extrabold text-emerald-700 whitespace-nowrap">
                                    {{ formatCurrency(log.requested_amount || log.gross_profit_amount) }}
                                </td>

                                <td class="px-4 py-3.5">
                                    <div v-if="log.transfer_reference" class="text-xs font-mono text-emerald-700 font-bold">
                                        Ref: {{ log.transfer_reference }}
                                    </div>
                                    <div class="text-xs text-slate-500">{{ log.notes || 'Dicatat cair via WhatsApp' }}</div>
                                </td>

                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-600 text-white">
                                        <CheckCircle2 class="w-3 h-3" />
                                        <span>Sudah Dicairkan</span>
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="paginatedLogs.length === 0">
                                <td colspan="7" class="text-center py-10 text-slate-400">
                                    Belum ada catatan pencairan dana JD pada periode ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="client"
                    :from="logsFrom"
                    :to="logsTo"
                    :total="payoutLogs?.length || 0"
                    :per-page="logsPerPage"
                    :current-page="logsPage"
                    :total-pages="logsTotalPages"
                    item-label="catatan cair"
                    @update:current-page="logsPage = $event"
                    @update:per-page="logsPerPage = $event"
                />
            </div>
        </div>

        <!-- Modal: Catat Pencairan / Tandai Sudah Cair (TF) -->
        <div
            v-if="showTransferModal"
            @click.self="!transferForm.processing && (showTransferModal = false)"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
        >
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-emerald-50">
                    <h3 class="text-sm font-bold text-emerald-900">Catat Pencairan Dana JD (Tandai Cair)</h3>
                    <button @click="showTransferModal = false" class="p-1 text-slate-400 hover:text-slate-700 rounded-lg">
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <form @submit.prevent="submitMarkTransferred" class="p-5 space-y-4 text-xs">
                    <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 text-emerald-900 space-y-1">
                        <div>Target: <strong>{{ transferTargetLabel }}</strong></div>
                        <div>Nominal Profit: <strong class="font-mono text-sm">{{ formatCurrency(transferTargetAmount) }}</strong></div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nomor Referensi / Bukti Transfer (Opsional)</label>
                        <input
                            type="text"
                            v-model="transferForm.transfer_reference"
                            placeholder="cth: TRF-BCA-2611-001"
                            class="w-full text-xs rounded-xl border-slate-300 py-2 px-3 font-mono"
                        />
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Catatan (Opsional)</label>
                        <input
                            type="text"
                            v-model="transferForm.notes"
                            placeholder="cth: Konfirmasi pencairan via WhatsApp"
                            class="w-full text-xs rounded-xl border-slate-300 py-2 px-3"
                        />
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showTransferModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold">
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="transferForm.processing"
                            class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-xs cursor-pointer disabled:opacity-50"
                        >
                            {{ transferForm.processing ? 'Menyimpan...' : 'Simpan Tandai Cair' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
