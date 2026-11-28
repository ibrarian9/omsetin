<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { CheckCircle2, AlertTriangle, Clock, Wallet, PieChart, Truck } from 'lucide-vue-next';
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
    applyFilter();
}

function handlePerPageChange(nextPerPage: number) {
    perPage.value = nextPerPage;
    applyFilter();
}

function selectAll(e: Event) {
    const checked = (e.target as HTMLInputElement).checked;
    selectedOrderIds.value = checked ? props.orders.data.map((o: any) => o.id) : [];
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
                        Rekonsiliasi Pencairan Dana COD
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Pencocokan dana cair dari kurir vs ekspektasi sistem, piutang COD tertahan, dan penyesuaian selisih
                    </p>
                </div>

                <div class="bg-amber-50 border border-amber-200/90 px-4 py-2 rounded-2xl text-right shadow-2xs">
                    <div class="text-[10px] uppercase font-bold text-amber-700">Total Piutang COD Tertahan</div>
                    <div class="text-lg font-black text-amber-900 font-mono">{{ formatCurrency(totalPending) }}</div>
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <!-- 1. Summary Metric Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4" v-if="stats">
                <div class="bg-white p-4 rounded-2xl border border-slate-200/90 shadow-2xs hover:shadow-xs transition">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Ekspektasi Cair COD</span>
                        <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600">
                            <Wallet class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-xl font-black text-slate-900 font-mono">
                        {{ formatCurrency(stats.totalExpectedPayout) }}
                    </div>
                    <div class="text-[11px] text-slate-500 mt-1">
                        Dari total {{ stats.totalOrders }} transaksi COD aktif
                    </div>
                </div>

                <div class="bg-white p-4 rounded-2xl border border-slate-200/90 shadow-2xs hover:shadow-xs transition">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Sudah Cair (Matched)</span>
                        <div class="p-2 rounded-xl bg-emerald-50 text-emerald-600">
                            <CheckCircle2 class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-xl font-black text-emerald-600 font-mono">
                        {{ formatCurrency(stats.totalMatched) }}
                    </div>
                    <div class="text-[11px] text-emerald-700 font-semibold mt-1">
                        {{ stats.statusCounts.matched }} order telah dicocokkan
                    </div>
                </div>

                <div class="bg-white p-4 rounded-2xl border border-slate-200/90 shadow-2xs hover:shadow-xs transition">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Belum Cair • Tertahan</span>
                        <div class="p-2 rounded-xl bg-amber-50 text-amber-600">
                            <Clock class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-xl font-black text-amber-600 font-mono">
                        {{ formatCurrency(stats.totalUnreconciled) }}
                    </div>
                    <div class="text-[11px] text-amber-700 font-semibold mt-1">
                        {{ stats.statusCounts.unreconciled }} order menunggu transfer kurir
                    </div>
                </div>

                <div class="bg-white p-4 rounded-2xl border border-slate-200/90 shadow-2xs hover:shadow-xs transition">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Ada Selisih • Koreksi</span>
                        <div class="p-2 rounded-xl bg-rose-50 text-rose-600">
                            <AlertTriangle class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-xl font-black text-rose-600 font-mono">
                        {{ formatCurrency(stats.totalDiscrepancy) }}
                    </div>
                    <div class="text-[11px] text-rose-700 font-semibold mt-1">
                        {{ stats.statusCounts.discrepancy }} order perlu investigasi
                    </div>
                </div>
            </div>

            <!-- 2. Charts Section -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6" v-if="stats">
                <div class="om-panel p-6 space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-indigo-50 text-indigo-600">
                                <PieChart class="w-4 h-4" />
                            </div>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                Proporsi Status Pencairan Dana COD
                            </h3>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-[11px] text-slate-500 font-semibold bg-slate-100 px-2.5 py-0.5 rounded-full">Berdasarkan Nilai Nominal</span>
                            <ChartModeToggle />
                        </div>
                    </div>
                    <div class="h-72 w-full flex items-center justify-center">
                        <InteractiveChart
                            type="doughnut"
                            :data="statusChartConfig.data"
                            :options="statusChartConfig.options"
                        />
                    </div>
                </div>

                <div class="om-panel p-6 space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                        <div class="flex items-center gap-2">
                            <div class="p-1.5 rounded-lg bg-emerald-50 text-emerald-600">
                                <Truck class="w-4 h-4" />
                            </div>
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                Ekspektasi Pencairan per Kurir Ekspedisi
                            </h3>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-[11px] text-slate-500 font-semibold bg-slate-100 px-2.5 py-0.5 rounded-full">Total Nominal per Ekspedisi</span>
                            <ChartModeToggle />
                        </div>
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

            <!-- 3. Filter & Action Bar -->
            <div class="om-panel p-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-semibold text-slate-500">Filter:</span>
                    <select v-model="filterStatus" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-1.5 px-3 bg-white font-medium shadow-2xs">
                        <option value="unreconciled">Belum Rekonsiliasi • Unreconciled</option>
                        <option value="matched">Cocok • Matched</option>
                        <option value="discrepancy">Ada Selisih • Discrepancy</option>
                        <option value="all">Semua Status</option>
                    </select>
                    <select v-model="advertiserId" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-1.5 px-3 bg-white font-medium shadow-2xs">
                        <option value="all">Semua Pengiklan • Adv / JD / Dealer</option>
                        <option v-for="adv in (advertiserList || [])" :key="adv.id" :value="String(adv.id)">
                            {{ adv.name }}
                        </option>
                    </select>
                    <select v-model="csId" @change="applyFilter" class="text-xs rounded-xl border-slate-300 py-1.5 px-3 bg-white font-medium shadow-2xs">
                        <option value="">Semua CS</option>
                        <option v-for="cs in (csList || [])" :key="cs.id" :value="String(cs.id)">
                            CS: {{ cs.name }}
                        </option>
                    </select>
                    <MetaDateRangePicker
                        v-model:start-date="startDate"
                        v-model:end-date="endDate"
                        allow-clear
                        empty-label="Semua Tanggal"
                        align="left"
                        @apply="applyFilter"
                    />
                    <button
                        v-if="advertiserId !== 'all' || csId !== ''"
                        type="button"
                        @click="showAllOrders"
                        class="text-[11px] font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 px-2.5 py-1.5 rounded-xl transition cursor-pointer"
                    >
                        Tampilkan Semua
                    </button>
                </div>

                <div class="flex items-center gap-2" v-if="canReconcile && selectedOrderIds.length > 0">
                    <span class="text-xs text-slate-500 font-semibold">{{ selectedOrderIds.length }} order dipilih:</span>
                    <button
                        @click="batchReconcile('matched')"
                        class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-3 py-1.5 rounded-xl transition shadow-xs flex items-center gap-1.5 cursor-pointer"
                    >
                        <CheckCircle2 class="w-3.5 h-3.5" />
                        <span>Tandai Cair Cocok</span>
                    </button>
                    <button
                        @click="batchReconcile('discrepancy')"
                        class="bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold px-3 py-1.5 rounded-xl transition shadow-xs flex items-center gap-1.5 cursor-pointer"
                    >
                        <AlertTriangle class="w-3.5 h-3.5" />
                        <span>Tandai Selisih</span>
                    </button>
                </div>
            </div>

            <!-- Table (Clean 8 columns, comfortable human-readable spacing) -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                            Daftar Tagihan &amp; Rekonsiliasi Dana COD
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Centang order untuk menandai pencairan kurir sebagai Cocok atau Selisih
                        </p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th v-if="canReconcile" class="px-4 py-3.5 w-10 text-center">
                                    <input type="checkbox" @change="selectAll" aria-label="Pilih semua tagihan COD di halaman ini" class="rounded border-slate-300 text-indigo-600 cursor-pointer" />
                                </th>
                                <SortableTh label="Hari & Tanggal" column="order_date" :sort-by="sortBy" :sort-dir="sortDir" @sort="handleSort" />
                                <th class="px-4 py-3.5">Nomor Resi</th>
                                <th class="px-4 py-3.5">Pengiklan, CS &amp; Kurir</th>
                                <SortableTh label="Omset & Potongan" column="gross_revenue" :sort-by="sortBy" :sort-dir="sortDir" align="right" @sort="handleSort" />
                                <SortableTh label="Ekspektasi Cair" column="pending_payout_amount" :sort-by="sortBy" :sort-dir="sortDir" align="right" @sort="handleSort" />
                                <SortableTh label="Status Kirim" column="shipping_status" :sort-by="sortBy" :sort-dir="sortDir" align="center" @sort="handleSort" />
                                <SortableTh label="Status Rekon" column="reconciliation_status" :sort-by="sortBy" :sort-dir="sortDir" align="center" @sort="handleSort" />
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="order in orders.data"
                                :key="order.id"
                            >
                                <td v-if="canReconcile" class="px-4 py-3.5 text-center">
                                    <input type="checkbox" :value="order.id" v-model="selectedOrderIds" class="rounded border-slate-300 text-indigo-600" />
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
                                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                        <span class="uppercase text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                                            {{ order.courier?.code }}
                                        </span>
                                        <span v-if="order.cs?.name" class="text-[11px] text-slate-500">
                                            CS: {{ order.cs.name }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono whitespace-nowrap">
                                    <div class="font-semibold text-slate-900">{{ formatCurrency(order.gross_revenue) }}</div>
                                    <div class="text-[11px] text-slate-500 font-sans mt-0.5">
                                        Ongkir {{ formatCurrency(order.shipping_cost) }} • COD {{ formatCurrency(order.payment_fee_amount) }}
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-right font-extrabold text-indigo-600 font-mono whitespace-nowrap">
                                    {{ formatCurrency(order.pending_payout_amount) }}
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <span
                                        :class="{
                                            'bg-cyan-50 text-cyan-800 ring-cyan-600/30': order.shipping_status === 'terkirim',
                                            'bg-slate-100 text-slate-700 ring-slate-300': order.shipping_status === 'dalam_proses',
                                            'bg-purple-50 text-purple-800 ring-purple-600/30': order.shipping_status === 'proses_cair',
                                            'bg-rose-50 text-rose-800 ring-rose-600/30': order.shipping_status === 'return',
                                            'bg-amber-50 text-amber-800 ring-amber-600/30': order.shipping_status === 'bermasalah',
                                        }"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold ring-1 ring-inset capitalize"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full"
                                            :class="{
                                                'bg-cyan-500': order.shipping_status === 'terkirim',
                                                'bg-slate-400 animate-pulse': order.shipping_status === 'dalam_proses',
                                                'bg-purple-500': order.shipping_status === 'proses_cair',
                                                'bg-rose-500': order.shipping_status === 'return',
                                                'bg-amber-500': order.shipping_status === 'bermasalah',
                                            }"
                                        ></span>
                                        <span>{{ order.shipping_status.replace('_', ' ') }}</span>
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <span
                                        :class="{
                                            'bg-emerald-50 text-emerald-800 ring-emerald-600/30': order.reconciliation_status === 'matched',
                                            'bg-amber-50 text-amber-800 ring-amber-600/30': order.reconciliation_status === 'unreconciled',
                                            'bg-rose-50 text-rose-800 ring-rose-600/30': order.reconciliation_status === 'discrepancy',
                                        }"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-extrabold ring-1 ring-inset uppercase tracking-wide"
                                    >
                                        <CheckCircle2 v-if="order.reconciliation_status === 'matched'" class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                                        <Clock v-else-if="order.reconciliation_status === 'unreconciled'" class="w-3.5 h-3.5 text-amber-600 shrink-0" />
                                        <AlertTriangle v-else class="w-3.5 h-3.5 text-rose-600 shrink-0" />
                                        <span>{{ order.reconciliation_status }}</span>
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
            :title="pendingReconcileStatus === 'matched' ? `Tandai ${selectedOrderIds.length} Order COD Cocok?` : `Tandai ${selectedOrderIds.length} Order COD Selisih?`"
            :message="pendingReconcileStatus === 'matched'
                ? `Seluruh ${selectedOrderIds.length} order terpilih akan ditandai sebagai Matched (dana COD diterima sesuai ekspektasi cair).`
                : `Seluruh ${selectedOrderIds.length} order terpilih akan ditandai sebagai Discrepancy (selisih nominal) untuk tindak lanjut selisih kurir.`"
            :confirm-label="pendingReconcileStatus === 'matched' ? 'Ya, Tandai Cocok' : 'Ya, Tandai Selisih'"
            :busy="reconcileBusy"
            @confirm="confirmBatchReconcile"
            @cancel="showReconcileConfirm = false"
        />
    </AuthenticatedLayout>
</template>
