<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { CheckCircle2, AlertTriangle, Clock, Wallet, PieChart, Truck, BarChart3, RotateCcw } from 'lucide-vue-next';
import { formatDate, formatDayName } from '@/utils/date';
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
import ConfirmModal from '@/Components/ConfirmModal.vue';
import SortableTh from '@/Components/SortableTh.vue';
import ChartModeToggle from '@/Components/ChartModeToggle.vue';
import InteractiveChart from '@/Components/InteractiveChart.vue';
import PaymentMethodBadge from '@/Components/PaymentMethodBadge.vue';
import { shippingStatusMeta } from '@/utils/badges';

const props = defineProps<{
    orders: any;
    stats?: {
        totalExpectedPayout: number;
        totalUnreconciled: number;
        totalMatched: number;
        totalDiscrepancy: number;
        totalGrossRevenue: number;
        totalCodFee: number;
        totalShippingCost: number;
        totalOrders: number;
        statusCounts: {
            unreconciled: number;
            matched: number;
            discrepancy: number;
        };
        courierBreakdown: Array<{
            code: string;
            total_amount: number;
            count: number;
        }>;
    };
    totalPending: number;
    advertiserList?: Array<{ id: number; name: string; cs_code?: string }>;
    csList?: Array<{ id: number; name: string; cs_code?: string }>;
    filters: {
        status: string;
        advertiser_id?: string | number;
        cs_id?: string | number;
        defaulted_to_self?: boolean;
        start_date?: string;
        end_date?: string;
        per_page?: number;
        sort_by?: string;
        sort_dir?: 'asc' | 'desc';
    };
    permissions?: {
        can_reconcile_cod?: boolean;
    };
}>();

const page = usePage();
const canReconcile = computed(() =>
    Boolean(props.permissions?.can_reconcile_cod ?? (page.props as any).auth?.permissions?.can_reconcile_cod)
);

const selectedOrderIds = ref<number[]>([]);
const showCodCharts = ref(false);
const filterStatus = ref(props.filters.status || 'unreconciled');
const advertiserId = ref(String(props.filters.advertiser_id ?? 'all'));
const csId = ref(String(props.filters.cs_id ?? ''));
const startDate = ref(props.filters.start_date || '');
const endDate = ref(props.filters.end_date || '');
const perPage = ref<number>(Number(props.filters.per_page || 20));
const sortBy = ref<string>(props.filters.sort_by || 'order_date');
const sortDir = ref<'asc' | 'desc'>(props.filters.sort_dir === 'asc' ? 'asc' : 'desc');

watch(
    () => props.filters,
    (next) => {
        if (!next) return;
        filterStatus.value = next.status || 'unreconciled';
        advertiserId.value = String(next.advertiser_id ?? 'all');
        csId.value = String(next.cs_id ?? '');
        startDate.value = next.start_date || '';
        endDate.value = next.end_date || '';
        perPage.value = Number(next.per_page || 20);
        sortBy.value = next.sort_by || 'order_date';
        sortDir.value = next.sort_dir === 'asc' ? 'asc' : 'desc';
    },
    { deep: true }
);

function formatCurrency(val: number): string {
    return formatFullCurrency(val);
}

function handleSort(column: string) {
    if (sortBy.value === column) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortBy.value = column;
        sortDir.value = column === 'shipping_status' || column === 'reconciliation_status' ? 'asc' : 'desc';
    }
    applyFilter();
}

function applyFilter() {
    selectedOrderIds.value = [];
    router.get(route('finance.cod-reconciliation'), {
        status: filterStatus.value,
        advertiser_id: advertiserId.value || 'all',
        cs_id: csId.value || undefined,
        start_date: startDate.value || undefined,
        end_date: endDate.value || undefined,
        per_page: perPage.value,
        sort_by: sortBy.value,
        sort_dir: sortDir.value,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function showAllOrders() {
    advertiserId.value = 'all';
    csId.value = '';
    startDate.value = '';
    endDate.value = '';
    applyFilter();
}

function setStatusFilter(nextStatus: string) {
    if (filterStatus.value === nextStatus) return;
    filterStatus.value = nextStatus;
    applyFilter();
}

const hasActiveFilters = computed(() =>
    advertiserId.value !== 'all'
    || csId.value !== ''
    || Boolean(startDate.value || endDate.value)
);

const isAllSelected = computed(() => {
    const rows = props.orders?.data || [];
    return rows.length > 0 && selectedOrderIds.value.length === rows.length;
});

const isPartiallySelected = computed(() => {
    const rows = props.orders?.data || [];
    return selectedOrderIds.value.length > 0 && selectedOrderIds.value.length < rows.length;
});

const selectedTotalPayout = computed(() => {
    const rows = props.orders?.data || [];
    const selectedSet = new Set(selectedOrderIds.value);
    return rows.reduce((sum: number, o: any) => (
        selectedSet.has(o.id) ? sum + Number(o.pending_payout_amount || 0) : sum
    ), 0);
});

function reconciliationStatusLabel(status: string): string {
    if (status === 'matched') return 'Sudah Cair';
    if (status === 'unreconciled') return 'Belum Cair';
    if (status === 'discrepancy') return 'Ada Selisih';
    return status;
}

function handlePerPageChange(nextPerPage: number) {
    perPage.value = nextPerPage;
    applyFilter();
}

function selectAll(e: Event) {
    const checked = (e.target as HTMLInputElement).checked;
    selectedOrderIds.value = checked ? (props.orders?.data || []).map((o: any) => o.id) : [];
}

const showReconcileConfirm = ref(false);
const pendingReconcileStatus = ref<'matched' | 'discrepancy'>('matched');
const reconcileBusy = ref(false);

function batchReconcile(status: 'matched' | 'discrepancy') {
    if (selectedOrderIds.value.length === 0) return;
    pendingReconcileStatus.value = status;
    showReconcileConfirm.value = true;
}

function confirmBatchReconcile() {
    if (selectedOrderIds.value.length === 0 || reconcileBusy.value) return;
    reconcileBusy.value = true;
    router.post(route('finance.cod-reconciliation.batch'), {
        order_ids: selectedOrderIds.value,
        status: pendingReconcileStatus.value,
    }, {
        onSuccess: () => {
            showReconcileConfirm.value = false;
            selectedOrderIds.value = [];
        },
        onFinish: () => {
            reconcileBusy.value = false;
        },
    });
}

const statusChartConfig = computed(() => {
    const st = props.stats;
    const donutTotal = Number(st?.totalMatched || 0)
        + Number(st?.totalUnreconciled || 0)
        + Number(st?.totalDiscrepancy || 0);

    return {
        data: {
            labels: ['Sudah Cair', 'Belum Cair', 'Ada Selisih'],
            datasets: [
                {
                    data: [
                        st?.totalMatched || 0,
                        st?.totalUnreconciled || 0,
                        st?.totalDiscrepancy || 0,
                    ],
                    backgroundColor: ['#10b981', '#f59e0b', '#f43f5e'],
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
                    const pct = donutTotal > 0 ? ((val / donutTotal) * 100).toFixed(1) : '0.0';
                    return ` ${ctx.label}: ${formatCurrency(val)} (${pct}%)`;
                }),
            },
        },
    };
});

const courierChartConfig = computed(() => {
    const list = props.stats?.courierBreakdown || [];
    return {
        data: {
            labels: list.map(c => c.code),
            datasets: [
                {
                    label: 'Ekspektasi Cair Rp',
                    data: list.map(c => c.total_amount),
                    backgroundColor: 'rgba(79, 70, 229, 0.82)',
                    borderColor: '#4f46e5',
                    borderWidth: 1.5,
                    borderRadius: 8,
                    maxBarThickness: 48,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            layout: baseChartLayoutPadding(),
            plugins: {
                legend: { display: false },
                tooltip: chartTooltipOptions((ctx) => {
                    const item = props.stats?.courierBreakdown?.[ctx.dataIndex];
                    const countText = item ? ` (${item.count} transaksi)` : '';
                    return ` Ekspektasi Cair: ${formatCurrency(Number(ctx.raw))}${countText}`;
                }),
            },
            scales: {
                y: currencyYAxisOptions('left'),
                x: categoryXAxisOptions(),
            },
        },
    };
});
</script>

<template>
    <Head title="Rekonsiliasi Dana COD" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Rekonsiliasi Dana COD
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Cocokkan pencairan dana dari kurir dengan ekspektasi sistem, lalu tandai order yang sudah cair atau berselisih.
                    </p>
                </div>

                <div class="flex items-center gap-2.5">
                    <button
                        v-if="stats"
                        type="button"
                        @click="showCodCharts = !showCodCharts"
                        class="inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-bold transition cursor-pointer"
                        :class="showCodCharts
                            ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                            : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                    >
                        <BarChart3 class="w-4 h-4" />
                        <span>{{ showCodCharts ? 'Tutup Grafik' : 'Lihat Grafik' }}</span>
                    </button>
                </div>
            </div>
        </template>

        <div class="space-y-5">
            <!-- 1. Summary Metric Cards (clickable quick filter) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4" v-if="stats">
                <button
                    type="button"
                    @click="setStatusFilter('all')"
                    class="om-kpi-card text-left transition cursor-pointer"
                    :class="filterStatus === 'all' ? 'ring-2 ring-indigo-500/70 border-indigo-300' : 'hover:border-slate-300'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Ekspektasi Cair</span>
                        <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600">
                            <Wallet class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-xl font-black text-slate-900 font-mono tabular-nums">
                        {{ formatCurrency(stats.totalExpectedPayout) }}
                    </div>
                    <div class="text-xs text-slate-500 mt-1">
                        Total {{ stats.totalOrders }} transaksi COD aktif
                    </div>
                </button>

                <button
                    type="button"
                    @click="setStatusFilter('matched')"
                    class="om-kpi-card text-left transition cursor-pointer"
                    :class="filterStatus === 'matched' ? 'ring-2 ring-emerald-500/70 border-emerald-300' : 'hover:border-slate-300'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Sudah Cair</span>
                        <div class="p-2 rounded-xl bg-emerald-50 text-emerald-600">
                            <CheckCircle2 class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-xl font-black text-emerald-600 font-mono tabular-nums">
                        {{ formatCurrency(stats.totalMatched) }}
                    </div>
                    <div class="text-xs text-emerald-700 font-semibold mt-1">
                        {{ stats.statusCounts.matched }} order sudah dicocokkan
                    </div>
                </button>

                <button
                    type="button"
                    @click="setStatusFilter('unreconciled')"
                    class="om-kpi-card text-left transition cursor-pointer"
                    :class="filterStatus === 'unreconciled' ? 'ring-2 ring-amber-500/70 border-amber-300' : 'hover:border-slate-300'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Belum Cair</span>
                        <div class="p-2 rounded-xl bg-amber-50 text-amber-600">
                            <Clock class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-xl font-black text-amber-600 font-mono tabular-nums">
                        {{ formatCurrency(stats.totalUnreconciled) }}
                    </div>
                    <div class="text-xs text-amber-700 font-semibold mt-1">
                        {{ stats.statusCounts.unreconciled }} order menunggu kurir
                    </div>
                </button>

                <button
                    type="button"
                    @click="setStatusFilter('discrepancy')"
                    class="om-kpi-card text-left transition cursor-pointer"
                    :class="filterStatus === 'discrepancy' ? 'ring-2 ring-rose-500/70 border-rose-300' : 'hover:border-slate-300'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Ada Selisih</span>
                        <div class="p-2 rounded-xl bg-rose-50 text-rose-600">
                            <AlertTriangle class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-xl font-black text-rose-600 font-mono tabular-nums">
                        {{ formatCurrency(stats.totalDiscrepancy) }}
                    </div>
                    <div class="text-xs text-rose-700 font-semibold mt-1">
                        {{ stats.statusCounts.discrepancy }} order perlu pengecekan
                    </div>
                </button>
            </div>

            <!-- 2. Collapsible Charts Section -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6" v-if="stats && showCodCharts">
                <div class="om-panel p-5 space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-indigo-50 text-indigo-600">
                                <PieChart class="w-4 h-4" />
                            </div>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                Proporsi Status Pencairan COD
                            </h3>
                        </div>
                        <ChartModeToggle />
                    </div>
                    <div class="h-72 w-full flex items-center justify-center">
                        <InteractiveChart
                            type="doughnut"
                            :data="statusChartConfig.data"
                            :options="statusChartConfig.options"
                        />
                    </div>
                </div>

                <div class="om-panel p-5 space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-emerald-50 text-emerald-600">
                                <Truck class="w-4 h-4" />
                            </div>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                Ekspektasi Pencairan per Ekspedisi
                            </h3>
                        </div>
                        <ChartModeToggle />
                    </div>
                    <div class="h-72 w-full">
                        <InteractiveChart
                            v-if="stats.courierBreakdown.length"
                            type="bar"
                            :data="courierChartConfig.data"
                            :options="courierChartConfig.options"
                        />
                        <div v-else class="flex items-center justify-center h-full text-slate-400 text-xs">
                            Belum ada data kurir COD pada filter ini.
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Filter & Quick Status Pills -->
            <div class="om-panel p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            @click="setStatusFilter('unreconciled')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer border"
                            :class="filterStatus === 'unreconciled'
                                ? 'bg-amber-600 text-white border-amber-600 shadow-2xs'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        >
                            <span>Belum Cair</span>
                            <span
                                v-if="stats"
                                class="px-1.5 py-0.2 rounded-full text-[11px] font-mono tabular-nums"
                                :class="filterStatus === 'unreconciled' ? 'bg-white/20 text-white' : 'bg-amber-50 text-amber-700'"
                            >{{ stats.statusCounts.unreconciled }}</span>
                        </button>
                        <button
                            type="button"
                            @click="setStatusFilter('matched')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer border"
                            :class="filterStatus === 'matched'
                                ? 'bg-emerald-600 text-white border-emerald-600 shadow-2xs'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        >
                            <span>Sudah Cair</span>
                            <span
                                v-if="stats"
                                class="px-1.5 py-0.2 rounded-full text-[11px] font-mono tabular-nums"
                                :class="filterStatus === 'matched' ? 'bg-white/20 text-white' : 'bg-emerald-50 text-emerald-700'"
                            >{{ stats.statusCounts.matched }}</span>
                        </button>
                        <button
                            type="button"
                            @click="setStatusFilter('discrepancy')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer border"
                            :class="filterStatus === 'discrepancy'
                                ? 'bg-rose-600 text-white border-rose-600 shadow-2xs'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        >
                            <span>Ada Selisih</span>
                            <span
                                v-if="stats"
                                class="px-1.5 py-0.2 rounded-full text-[11px] font-mono tabular-nums"
                                :class="filterStatus === 'discrepancy' ? 'bg-white/20 text-white' : 'bg-rose-50 text-rose-700'"
                            >{{ stats.statusCounts.discrepancy }}</span>
                        </button>
                        <button
                            type="button"
                            @click="setStatusFilter('all')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer border"
                            :class="filterStatus === 'all'
                                ? 'bg-slate-900 text-white border-slate-900 shadow-2xs'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        >
                            <span>Semua</span>
                            <span
                                v-if="stats"
                                class="px-1.5 py-0.2 rounded-full text-[11px] font-mono tabular-nums"
                                :class="filterStatus === 'all' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600'"
                            >{{ stats.totalOrders }}</span>
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <select v-model="advertiserId" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-1.5 px-3 bg-white font-medium shadow-2xs">
                            <option value="all">Semua Pengiklan</option>
                            <option v-for="adv in (advertiserList || [])" :key="adv.id" :value="String(adv.id)">
                                {{ adv.name }}
                            </option>
                        </select>
                        <select v-model="csId" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-1.5 px-3 bg-white font-medium shadow-2xs">
                            <option value="">Semua CS</option>
                            <option v-for="cs in (csList || [])" :key="cs.id" :value="String(cs.id)">
                                {{ cs.name }}
                            </option>
                        </select>
                        <MetaDateRangePicker
                            v-model:start-date="startDate"
                            v-model:end-date="endDate"
                            allow-clear
                            empty-label="Semua Tanggal"
                            align="right"
                            @apply="applyFilter"
                        />
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            @click="showAllOrders"
                            class="inline-flex items-center gap-1 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 px-2.5 py-1.5 rounded-xl transition cursor-pointer"
                        >
                            <RotateCcw class="w-3.5 h-3.5" />
                            <span>Reset</span>
                        </button>
                    </div>
                </div>

                <!-- Bulk Action Bar (visible when orders are checked) -->
                <div
                    v-if="canReconcile && selectedOrderIds.length > 0"
                    class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-200/80"
                >
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2.5 py-1 rounded-lg">
                            {{ selectedOrderIds.length }} order dipilih
                        </span>
                        <span class="text-slate-600 font-medium">
                            Total ekspektasi cair:
                            <strong class="font-mono text-slate-900">{{ formatCurrency(selectedTotalPayout) }}</strong>
                        </span>
                        <button
                            type="button"
                            @click="selectedOrderIds = []"
                            class="text-xs font-semibold text-slate-500 hover:text-slate-800 underline underline-offset-2 cursor-pointer"
                        >
                            Batal pilih
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            @click="batchReconcile('matched')"
                            class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-3.5 py-2 rounded-xl transition shadow-xs flex items-center gap-1.5 cursor-pointer"
                        >
                            <CheckCircle2 class="w-4 h-4" />
                            <span>Tandai Sudah Cair</span>
                        </button>
                        <button
                            type="button"
                            @click="batchReconcile('discrepancy')"
                            class="bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold px-3.5 py-2 rounded-xl transition shadow-xs flex items-center gap-1.5 cursor-pointer"
                        >
                            <AlertTriangle class="w-4 h-4" />
                            <span>Tandai Ada Selisih</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Table (Clean 8 columns, comfortable human-readable spacing) -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">
                            Daftar Tagihan COD
                        </h3>
                        <p v-if="canReconcile" class="text-xs text-slate-500 mt-0.5">
                            Centang order yang sudah ditransfer kurir untuk menandai Sudah Cair atau Ada Selisih sekaligus.
                        </p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th v-if="canReconcile" class="px-4 py-3.5 w-10 text-center">
                                    <input
                                        type="checkbox"
                                        :checked="isAllSelected"
                                        :indeterminate.prop="isPartiallySelected"
                                        @change="selectAll"
                                        aria-label="Pilih semua tagihan COD di halaman ini"
                                        class="rounded border-slate-300 text-indigo-600 cursor-pointer"
                                    />
                                </th>
                                <SortableTh label="Hari & Tanggal" column="order_date" :sort-by="sortBy" :sort-dir="sortDir" @sort="handleSort" />
                                <th class="px-4 py-3.5">Nomor Resi</th>
                                <th class="px-4 py-3.5">Pengiklan, CS &amp; Kurir</th>
                                <SortableTh label="Omset & Potongan" column="gross_revenue" :sort-by="sortBy" :sort-dir="sortDir" align="right" @sort="handleSort" />
                                <SortableTh label="Ekspektasi Cair" column="pending_payout_amount" :sort-by="sortBy" :sort-dir="sortDir" align="right" @sort="handleSort" />
                                <SortableTh label="Status Kirim" column="shipping_status" :sort-by="sortBy" :sort-dir="sortDir" align="center" @sort="handleSort" />
                                <SortableTh label="Status Cair" column="reconciliation_status" :sort-by="sortBy" :sort-dir="sortDir" align="center" @sort="handleSort" />
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="order in orders.data"
                                :key="order.id"
                                :class="selectedOrderIds.includes(order.id) ? 'bg-indigo-50/40' : ''"
                            >
                                <td v-if="canReconcile" class="px-4 py-3.5 text-center">
                                    <input type="checkbox" :value="order.id" v-model="selectedOrderIds" class="rounded border-slate-300 text-indigo-600 cursor-pointer" />
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-bold text-slate-900 capitalize">{{ formatDayName(order.order_date) }}</div>
                                    <div class="text-xs text-slate-500">{{ formatDate(order.order_date) }}</div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="text-xs text-slate-700 font-mono font-medium">{{ order.tracking_number || '-' }}</div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-medium text-slate-900">{{ order.advertiser?.name || order.team?.name }}</div>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center justify-center min-w-[44px] uppercase text-[11px] font-bold px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200/90">
                                            {{ order.courier?.code || '-' }}
                                        </span>
                                        <PaymentMethodBadge
                                            :code="order.payment_method?.code || 'COD'"
                                            :name="order.payment_method?.name"
                                            size="xs"
                                        />
                                        <span v-if="order.cs?.name" class="text-[11px] text-slate-500">
                                            CS: {{ order.cs.name }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-semibold text-slate-900">{{ formatCurrency(order.gross_revenue) }}</div>
                                    <div class="text-[11px] text-slate-500 font-sans mt-0.5">
                                        Ongkir {{ formatCurrency(order.shipping_cost) }} • <span class="text-amber-800 font-semibold">COD {{ formatCurrency(order.payment_fee_amount) }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-extrabold text-indigo-600 font-mono whitespace-nowrap">
                                    {{ formatCurrency(order.pending_payout_amount) }}
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <span
                                        :class="shippingStatusMeta(order.shipping_status).badgeClass"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold ring-1 ring-inset"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full" :class="shippingStatusMeta(order.shipping_status).dotClass"></span>
                                        <span>{{ shippingStatusMeta(order.shipping_status).label }}</span>
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <span
                                        :class="{
                                            'bg-emerald-50 text-emerald-800 ring-emerald-600/30': order.reconciliation_status === 'matched',
                                            'bg-amber-50 text-amber-800 ring-amber-600/30': order.reconciliation_status === 'unreconciled',
                                            'bg-rose-50 text-rose-800 ring-rose-600/30': order.reconciliation_status === 'discrepancy',
                                        }"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold ring-1 ring-inset"
                                    >
                                        <CheckCircle2 v-if="order.reconciliation_status === 'matched'" class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                                        <Clock v-else-if="order.reconciliation_status === 'unreconciled'" class="w-3.5 h-3.5 text-amber-600 shrink-0" />
                                        <AlertTriangle v-else class="w-3.5 h-3.5 text-rose-600 shrink-0" />
                                        <span>{{ reconciliationStatusLabel(order.reconciliation_status) }}</span>
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="!orders.data || orders.data.length === 0">
                                <td :colspan="canReconcile ? 8 : 7" class="text-center py-12 text-slate-400">
                                    Tidak ada tagihan COD untuk filter ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="server"
                    :from="orders.from"
                    :to="orders.to"
                    :total="orders.total || 0"
                    :per-page="perPage"
                    :links="orders.links || []"
                    item-label="transaksi COD"
                    @update:per-page="handlePerPageChange"
                />
            </div>
        </div>

        <ConfirmModal
            :show="showReconcileConfirm"
            :tone="pendingReconcileStatus === 'matched' ? 'primary' : 'warning'"
            :title="pendingReconcileStatus === 'matched' ? `Tandai ${selectedOrderIds.length} Order Sudah Cair?` : `Tandai ${selectedOrderIds.length} Order Ada Selisih?`"
            :message="pendingReconcileStatus === 'matched'
                ? `Seluruh ${selectedOrderIds.length} order terpilih (${formatCurrency(selectedTotalPayout)}) akan ditandai Sudah Cair karena dana COD diterima sesuai ekspektasi.`
                : `Seluruh ${selectedOrderIds.length} order terpilih akan ditandai Ada Selisih untuk pengecekan lanjutan bersama kurir.`"
            :confirm-label="pendingReconcileStatus === 'matched' ? 'Ya, Tandai Sudah Cair' : 'Ya, Tandai Ada Selisih'"
            :busy="reconcileBusy"
            @confirm="confirmBatchReconcile"
            @cancel="showReconcileConfirm = false"
        />
    </AuthenticatedLayout>
</template>
