<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed, onMounted, watch } from 'vue';
import Chart from 'chart.js/auto';
import {
    Plus, ShoppingBag, TrendingUp, DollarSign,
    Truck, Wallet, BarChart3, PieChart, ChevronDown, ChevronRight, Calendar,
    CheckCircle2, List, X, Lock, AlertTriangle
} from 'lucide-vue-next';
import { formatDate, formatDayName } from '@/utils/date';
import { formatBox } from '@/utils/number';
import {
    formatFullCurrency,
    chartLegendOptions,
    chartTooltipOptions,
    currencyYAxisOptions,
    countYAxisOptions,
    categoryXAxisOptions,
    baseChartLayoutPadding,
} from '@/utils/chart';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import OrdersDataTable from '@/Components/OrdersDataTable.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';

const props = defineProps<{
    orders: any;
    dailyGroups?: any[];
    daysPagination?: {
        links: any[];
        from: number | null;
        to: number | null;
        total: number;
        per_page?: number;
        total_orders_count: number;
    };
    activeTab?: 'daily' | 'all';
    stats?: {
        totalOrders: number;
        totalBox: number;
        totalRevenue: number;
        totalGrossProfit: number;
        avgOrderValue: number;
        avgBoxPerOrder: number;
        profitMargin: number;
        statusCounts: Record<string, number>;
        deliveredCount: number;
        inProcessCount: number;
        returnCount: number;
        deliverySuccessRate: number;
        returnRate: number;
        codCount: number;
        transferCount: number;
        codPercent: number;
        jdDisbursedCount?: number;
        jdDisbursedProfit?: number;
        jdReadyCount?: number;
    };
    chartData?: {
        dates: string[];
        dailyRevenue: number[];
        dailyOrdersCount: number[];
        dailyProfit: number[];
        statusBreakdown: {
            labels: string[];
            data: number[];
        };
        courierBreakdown: {
            labels: string[];
            data: number[];
        };
    };
    filters: any;
    csList: any[];
    advertiserList?: any[];
    couriers: any[];
    paymentMethods: any[];
    bundles?: any[];
    permissions?: {
        can_manage_all_data?: boolean;
        can_edit_orders?: boolean;
        can_delete_orders?: boolean;
        can_input_order?: boolean;
        role_summary?: string;
    };
}>();

const page = usePage();
const effectivePermissions = computed(() => props.permissions || (page.props as any).auth?.permissions || {});
const canManageOrders = computed(() => Boolean(effectivePermissions.value?.can_manage_all_data));
const canInputOrder = computed(() => effectivePermissions.value?.can_input_order !== false);

// Edit & Delete Order modals (Finance Tim, Ketua Tim, Akuntansi, Owner)
const showEditModal = ref(false);
const editingOrder = ref<any>(null);
const editForm = useForm({
    order_date: '',
    customer_name: '',
    customer_phone: '',
    customer_address: '',
    cs_user_id: '' as string | number,
    advertiser_user_id: '' as string | number,
    closing_type: 'O',
    lead_source_code: '',
    product_bundle_id: '' as string | number,
    courier_id: '' as string | number,
    tracking_number: '',
    payment_method_id: '' as string | number,
    shipping_cost: 0,
    promo_other_cost: 0,
    shipping_status: 'dalam_proses',
    shipping_notes: '',
});

const showDeleteModal = ref(false);
const deletingOrder = ref<any>(null);
const deletingBusy = ref(false);

function openEditModal(order: any) {
    if (!canManageOrders.value) return;
    editingOrder.value = order;
    editForm.clearErrors();
    editForm.order_date = typeof order.order_date === 'string' ? order.order_date.split('T')[0] : '';
    editForm.customer_name = order.customer?.name || '';
    editForm.customer_phone = order.customer?.phone_normalized || '';
    editForm.customer_address = order.customer?.address_detail || '';
    editForm.cs_user_id = order.cs_user_id || '';
    editForm.advertiser_user_id = order.advertiser_user_id || '';
    editForm.closing_type = order.closing_type || 'O';
    editForm.lead_source_code = order.lead_source_code || '';
    editForm.product_bundle_id = order.product_bundle_id || order.items?.[0]?.product_bundle_id || props.bundles?.[0]?.id || '';
    editForm.courier_id = order.courier_id || props.couriers?.[0]?.id || '';
    editForm.tracking_number = order.tracking_number || '';
    editForm.payment_method_id = order.payment_method_id || props.paymentMethods?.[0]?.id || '';
    editForm.shipping_cost = Number(order.shipping_cost || 0);
    editForm.promo_other_cost = Number(order.promo_other_cost || 0);
    editForm.shipping_status = order.shipping_status || 'dalam_proses';
    editForm.shipping_notes = order.shipping_notes || '';
    showEditModal.value = true;
}

function submitEditOrder() {
    if (!editingOrder.value) return;
    editForm.patch(route('orders.update', editingOrder.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showEditModal.value = false;
            editingOrder.value = null;
        },
    });
}

function openDeleteModal(order: any) {
    if (!canManageOrders.value) return;
    deletingOrder.value = order;
    showDeleteModal.value = true;
}

function confirmDeleteOrder() {
    if (!deletingOrder.value || deletingBusy.value) return;
    deletingBusy.value = true;
    router.delete(route('orders.destroy', deletingOrder.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            deletingOrder.value = null;
        },
        onFinish: () => {
            deletingBusy.value = false;
        },
    });
}

const currentTab = ref<'daily' | 'all'>(props.activeTab === 'daily' ? 'daily' : 'all');
const search = ref(props.filters.search || '');
const status = ref(props.filters.status || '');
const payoutStatus = ref(props.filters.payout_status || '');
const csId = ref(props.filters.cs_id || '');
const advertiserId = ref(props.filters.advertiser_id || '');
const startDate = ref(props.filters.start_date || '');
const endDate = ref(props.filters.end_date || '');
const perPage = ref<number>(Number(props.filters.per_page || props.daysPagination?.per_page || 20));

watch(() => props.activeTab, (val) => {
    if (val === 'daily' || val === 'all') {
        currentTab.value = val;
    }
});

// Expand More state per hari (default tidak expand; auto-open bila pencarian aktif)
const expandedDates = ref<Record<string, boolean>>({});

const allDaysExpanded = computed(() => {
    const list = props.dailyGroups || [];
    return list.length > 0 && list.every((g: any) => !!expandedDates.value[g.date]);
});

function toggleDayExpand(dateStr: string) {
    expandedDates.value[dateStr] = !expandedDates.value[dateStr];
}

function isDayExpanded(dateStr: string): boolean {
    if (props.filters?.search) {
        return true;
    }
    return !!expandedDates.value[dateStr];
}

function toggleAllDays() {
    const list = props.dailyGroups || [];
    const target = !allDaysExpanded.value;
    const next: Record<string, boolean> = {};
    for (const g of list) {
        next[g.date] = target;
    }
    expandedDates.value = next;
}

const trendChartCanvas = ref<HTMLCanvasElement | null>(null);
const statusChartCanvas = ref<HTMLCanvasElement | null>(null);
let trendChart: Chart | null = null;
let statusChart: Chart | null = null;

function formatCurrency(val: number): string {
    return formatFullCurrency(val);
}

function initCharts() {
    if (!props.chartData) return;

    if (trendChart) trendChart.destroy();
    if (statusChart) statusChart.destroy();

    if (trendChartCanvas.value && props.chartData.dates?.length) {
        trendChart = new Chart(trendChartCanvas.value, {
            type: 'bar',
            data: {
                labels: props.chartData.dates,
                datasets: [
                    {
                        label: 'Omset Closing • Rp',
                        data: props.chartData.dailyRevenue,
                        backgroundColor: 'rgba(99, 102, 241, 0.72)',
                        borderColor: '#4f46e5',
                        borderWidth: 1.5,
                        borderRadius: 6,
                        maxBarThickness: 32,
                        yAxisID: 'yRevenue',
                        order: 2,
                    },
                    {
                        label: 'Gross Profit • Rp',
                        data: props.chartData.dailyProfit,
                        type: 'line',
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.14)',
                        borderWidth: 2.5,
                        pointRadius: 3.5,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#059669',
                        fill: true,
                        tension: 0.28,
                        yAxisID: 'yRevenue',
                        order: 1,
                    },
                    {
                        label: 'Jumlah Paket',
                        data: props.chartData.dailyOrdersCount,
                        type: 'line',
                        borderColor: '#0284c7',
                        backgroundColor: '#0284c7',
                        borderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        yAxisID: 'yOrders',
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
                        if (ctx.datasetIndex === 2) {
                            return ` ${ctx.dataset.label}: ${ctx.raw} paket`;
                        }
                        return ` ${ctx.dataset.label}: ${formatCurrency(Number(ctx.raw))}`;
                    }),
                },
                scales: {
                    yRevenue: currencyYAxisOptions('left'),
                    yOrders: countYAxisOptions('right', ' pkt'),
                    x: categoryXAxisOptions(),
                },
            },
        });
    }

    if (statusChartCanvas.value && props.chartData.statusBreakdown?.data?.length) {
        const statusTotal = (props.chartData.statusBreakdown.data || []).reduce((acc, n) => acc + Number(n || 0), 0);

        statusChart = new Chart(statusChartCanvas.value, {
            type: 'doughnut',
            data: {
                labels: props.chartData.statusBreakdown.labels,
                datasets: [
                    {
                        data: props.chartData.statusBreakdown.data,
                        backgroundColor: ['#10b981', '#f59e0b', '#0ea5e9', '#f43f5e', '#f97316'],
                        borderWidth: 3,
                        borderColor: '#ffffff',
                        hoverOffset: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '64%',
                plugins: {
                    legend: chartLegendOptions('bottom'),
                    tooltip: chartTooltipOptions((ctx) => {
                        const val = Number(ctx.raw || 0);
                        const pct = statusTotal > 0 ? ((val / statusTotal) * 100).toFixed(1) : '0.0';
                        return ` ${ctx.label}: ${val} paket (${pct}%)`;
                    }),
                },
            },
        });
    }
}

onMounted(() => {
    initCharts();
});

watch(() => props.chartData, () => {
    initCharts();
}, { deep: true });

function applyFilter() {
    router.get(route('orders.index'), {
        tab: currentTab.value,
        per_page: perPage.value,
        search: search.value || undefined,
        status: status.value || undefined,
        payout_status: payoutStatus.value || undefined,
        cs_id: csId.value || undefined,
        advertiser_id: advertiserId.value || undefined,
        start_date: startDate.value || undefined,
        end_date: endDate.value || undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function handlePerPageChange(nextPerPage: number) {
    perPage.value = nextPerPage;
    applyFilter();
}
</script>

<template>
    <Head title="Pencatatan Paket & Orderan" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Pencatatan Paket &amp; Orderan
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Pilih tab <strong>Semua Daftar Order</strong> atau <strong>Rekap Harian</strong> per tanggal, lengkap dengan status cair JD, biaya COD 3,33%, dan checklist CRM
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                    <Link
                        v-if="canInputOrder"
                        :href="route('orders.ai-import')"
                        class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold px-4 py-2 rounded-xl shadow transition flex items-center gap-1.5"
                    >
                        <Plus class="w-4 h-4 shrink-0" />
                        <span>Input Order</span>
                    </Link>
                </div>
            </div>
        </template>

        <div class="space-y-5">
            <!-- Role Boundary Notice -->
            <div
                v-if="!canManageOrders"
                class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-xs text-slate-600 flex items-center gap-2"
            >
                <Lock class="w-3.5 h-3.5 text-slate-500 shrink-0" />
                <span>
                    Peran aktif: <strong class="text-slate-800">{{ effectivePermissions?.role_summary || 'Anggota Tim' }}</strong>.
                    Anda dapat menginput order sesuai porsi akun Anda. Pengubahan dan penghapusan data order hanya dapat dilakukan oleh <strong>Finance Tim</strong> atau <strong>Ketua Tim / Dealer</strong>.
                </span>
            </div>

            <!-- Filter Bar -->
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-wrap items-center gap-3">
                <div class="flex-1 min-w-[200px]">
                    <input
                        type="text"
                        v-model="search"
                        placeholder="Cari No Order, Resi, Nama, No HP..."
                        @keyup.enter="applyFilter"
                        class="w-full text-xs rounded-lg border-slate-300 py-2 px-3"
                    />
                </div>

                <div>
                    <select v-model="status" @change="applyFilter" class="text-xs rounded-lg border-slate-300 py-2 px-3">
                        <option value="">Semua Status</option>
                        <option value="dalam_proses">Dalam Proses</option>
                        <option value="terkirim">Terkirim</option>
                        <option value="return">Return</option>
                        <option value="bermasalah">Bermasalah</option>
                        <option value="proses_cair">Proses Cair</option>
                    </select>
                </div>

                <div>
                    <select v-model="payoutStatus" @change="applyFilter" class="text-xs rounded-lg border-slate-300 py-2 px-3">
                        <option value="">Semua Pencairan</option>
                        <option value="sudah_tf">Sudah Dicairkan • JD</option>
                        <option value="siap_cair">Siap Cair / Terkirim • JD</option>
                        <option value="belum_sampai">Belum Sampai • JD</option>
                        <option value="non_jd">Advertiser / Tim • Non-JD</option>
                        <option value="cod_matched">COD Sudah Cair Kurir</option>
                    </select>
                </div>

                <div>
                    <select v-model="advertiserId" @change="applyFilter" class="text-xs rounded-lg border-slate-300 py-2 px-3">
                        <option value="">Semua Pengiklan</option>
                        <option v-for="adv in (advertiserList || [])" :key="adv.id" :value="adv.id">
                            {{ adv.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <select v-model="csId" @change="applyFilter" class="text-xs rounded-lg border-slate-300 py-2 px-3">
                        <option value="">Semua CS</option>
                        <option v-for="cs in csList" :key="cs.id" :value="cs.id">
                            CS: {{ cs.name }} • {{ cs.cs_code }}
                        </option>
                    </select>
                </div>

                <MetaDateRangePicker
                    v-model:start-date="startDate"
                    v-model:end-date="endDate"
                    allow-clear
                    empty-label="Semua Tanggal"
                    align="right"
                    @apply="applyFilter"
                />

                <button
                    @click="applyFilter"
                    class="bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold px-4 py-2 rounded-lg transition cursor-pointer"
                >
                    Filter
                </button>
            </div>

            <!-- 1. KPI Summary Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4" v-if="stats">
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between hover:shadow-md transition">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Order Closing</span>
                        <div class="p-2 bg-indigo-50 text-indigo-600 rounded-lg">
                            <ShoppingBag class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xl font-bold text-slate-900 font-mono">
                            {{ stats.totalOrders.toLocaleString('id-ID') }} <span class="text-xs font-semibold text-slate-500 font-sans">Paket</span>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            Total: {{ formatBox(stats.totalBox) }} Box &bull; Rata-rata {{ formatBox(stats.avgBoxPerOrder) }} box
                        </div>
                    </div>
                </div>

                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between hover:shadow-md transition">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Omset Closing</span>
                        <div class="p-2 bg-violet-50 text-violet-600 rounded-lg">
                            <TrendingUp class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xl font-bold text-violet-700 font-mono">
                            {{ formatCurrency(stats.totalRevenue) }}
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            AOV: {{ formatCurrency(stats.avgOrderValue) }}/order
                        </div>
                    </div>
                </div>

                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between hover:shadow-md transition">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Gross Profit CS</span>
                        <div class="p-2 bg-emerald-50 text-emerald-600 rounded-lg">
                            <DollarSign class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xl font-bold text-emerald-600 font-mono">
                            {{ formatCurrency(stats.totalGrossProfit) }}
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            Margin: {{ stats.profitMargin }}%
                            <span v-if="(stats.jdDisbursedCount || 0) > 0" class="text-emerald-700 font-semibold">
                                • {{ stats.jdDisbursedCount }} JD Cair
                            </span>
                        </div>
                    </div>
                </div>

                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between hover:shadow-md transition">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Pengiriman Sukses</span>
                        <div class="p-2 bg-teal-50 text-teal-600 rounded-lg">
                            <Truck class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xl font-bold text-teal-700 font-mono">
                            {{ stats.deliverySuccessRate }}%
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            {{ stats.deliveredCount }} Terkirim | {{ stats.returnCount }} Return ({{ stats.returnRate }}%)
                        </div>
                    </div>
                </div>

                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between hover:shadow-md transition">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Porsi COD</span>
                        <div class="p-2 bg-sky-50 text-sky-600 rounded-lg">
                            <Wallet class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="text-xl font-bold text-sky-700 font-mono">
                            {{ stats.codCount }} <span class="text-xs font-semibold text-slate-500 font-sans">({{ stats.codPercent }}%)</span>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            Transfer: {{ stats.transferCount }} order
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Interactive Charts Section (Larger height, compact IDR ticks, readable tooltips) -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4" v-if="chartData">
                <div class="lg:col-span-2 bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between pb-3 border-b border-slate-100 gap-2">
                        <div class="flex items-center gap-2">
                            <div class="p-2 bg-indigo-50 text-indigo-600 rounded-lg">
                                <BarChart3 class="w-4 h-4" />
                            </div>
                            <div>
                                <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                    Tren Closing Harian: Omset vs Profit vs Paket
                                </h3>
                                <p class="text-[11px] text-slate-400">Ringkasan perolehan omset, laba kotor, dan jumlah paket per hari</p>
                            </div>
                        </div>
                    </div>
                    <div class="h-80 relative">
                        <canvas ref="trendChartCanvas" v-show="chartData.dates && chartData.dates.length"></canvas>
                        <div v-if="!chartData.dates || !chartData.dates.length" class="flex flex-col items-center justify-center h-full text-slate-400 text-xs">
                            <BarChart3 class="w-8 h-8 text-slate-300 mb-1" />
                            <span>Belum ada data grafik untuk filter ini.</span>
                        </div>
                    </div>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2">
                            <div class="p-2 bg-emerald-50 text-emerald-600 rounded-lg">
                                <PieChart class="w-4 h-4" />
                            </div>
                            <div>
                                <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                    Proporsi Status Kirim
                                </h3>
                                <p class="text-[11px] text-slate-400">Persentase paket berdasarkan status</p>
                            </div>
                        </div>
                    </div>
                    <div class="h-80 flex items-center justify-center relative">
                        <canvas ref="statusChartCanvas" v-show="chartData.statusBreakdown?.data?.length"></canvas>
                        <div v-if="!chartData.statusBreakdown?.data?.length" class="flex flex-col items-center justify-center h-full text-slate-400 text-xs">
                            <PieChart class="w-8 h-8 text-slate-300 mb-1" />
                            <span>Tidak ada data status.</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2-Tab Navigation Bar -->
            <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-2 rounded-2xl border border-slate-200 shadow-2xs">
                <div class="inline-flex items-center gap-1.5 bg-slate-100 p-1 rounded-xl">
                    <button
                        type="button"
                        @click="currentTab = 'all'"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="currentTab === 'all'
                            ? 'bg-white text-indigo-700 shadow-xs ring-1 ring-slate-200/80'
                            : 'text-slate-600 hover:text-slate-900'"
                    >
                        <List class="w-4 h-4 shrink-0" />
                        <span>Semua Daftar Order</span>
                        <span
                            class="px-2 py-0.5 rounded-full text-[10px] font-extrabold"
                            :class="currentTab === 'all' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-200 text-slate-700'"
                        >
                            {{ orders?.total ?? stats?.totalOrders ?? 0 }} Order
                        </span>
                    </button>

                    <button
                        type="button"
                        @click="currentTab = 'daily'"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="currentTab === 'daily'
                            ? 'bg-white text-indigo-700 shadow-xs ring-1 ring-slate-200/80'
                            : 'text-slate-600 hover:text-slate-900'"
                    >
                        <Calendar class="w-4 h-4 shrink-0" />
                        <span>Rekap Harian</span>
                        <span
                            class="px-2 py-0.5 rounded-full text-[10px] font-extrabold"
                            :class="currentTab === 'daily' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-200 text-slate-700'"
                        >
                            {{ daysPagination?.total ?? dailyGroups?.length ?? 0 }} Hari
                        </span>
                    </button>
                </div>

                <div class="px-2 text-[11px] text-slate-500">
                    <span v-if="currentTab === 'daily'">Mode: <strong>Rekap Harian</strong> &bull; maks. {{ perPage }} hari/halaman</span>
                    <span v-else>Mode: <strong>Semua Daftar Order</strong> &bull; maks. {{ perPage }} order/halaman</span>
                </div>
            </div>

            <!-- TAB 1: Orders Grouped Per Day (Expand More Per Hari) -->
            <div v-if="currentTab === 'daily'" class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 bg-indigo-100/80 text-indigo-700 rounded-xl">
                            <Calendar class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Daftar Orderan Harian
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Default tertutup per tanggal &bull; Klik tombol <strong>Detail</strong> untuk membuka transaksi tanggal tersebut
                            </p>
                        </div>
                    </div>

                    <button
                        v-if="(dailyGroups?.length || 0) > 0"
                        @click="toggleAllDays"
                        type="button"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 transition cursor-pointer self-start sm:self-auto"
                    >
                        <ChevronDown v-if="!allDaysExpanded" class="w-3.5 h-3.5" />
                        <ChevronRight v-else class="w-3.5 h-3.5 rotate-[-90deg]" />
                        <span>{{ allDaysExpanded ? 'Tutup Semua Hari' : 'Buka Semua Hari' }}</span>
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5 w-36">Detail</th>
                                <th class="px-4 py-3.5">Tanggal Order</th>
                                <th class="px-4 py-3.5 text-center">Order &amp; Box</th>
                                <th class="px-4 py-3.5 text-center">Ringkasan Status</th>
                                <th class="px-4 py-3.5 text-center">Rekap CRM</th>
                                <th class="px-4 py-3.5 text-right">Omset Harian</th>
                                <th class="px-4 py-3.5 text-right">Tagihan Harian</th>
                                <th class="px-4 py-3.5 text-right">Gross Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="day in (dailyGroups || [])" :key="day.date">
                                <tr>
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <button
                                            @click="toggleDayExpand(day.date)"
                                            type="button"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer"
                                            :class="isDayExpanded(day.date) ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs' : 'bg-indigo-50 text-indigo-700 border-indigo-200 hover:bg-indigo-100'"
                                        >
                                            <ChevronDown v-if="isDayExpanded(day.date)" class="w-3.5 h-3.5" />
                                            <ChevronRight v-else class="w-3.5 h-3.5" />
                                            <span>{{ isDayExpanded(day.date) ? 'Tutup' : `Detail • ${day.total_orders}` }}</span>
                                        </button>
                                    </td>
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <div class="font-bold text-slate-900">{{ formatDate(day.date) }}</div>
                                        <div class="text-xs text-slate-400 capitalize">{{ formatDayName(day.date) }}</div>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        <div class="font-bold text-slate-900">{{ day.total_orders }} Order</div>
                                        <div class="text-xs font-bold text-indigo-600">{{ formatBox(day.total_box) }} Box</div>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        <div class="inline-flex flex-wrap items-center justify-center gap-1.5 text-[11px] font-bold">
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                                {{ day.delivered_count }} Terkirim
                                            </span>
                                            <span v-if="day.in_process_count > 0" class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20">
                                                {{ day.in_process_count }} Proses
                                            </span>
                                            <span v-if="day.return_count > 0" class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20">
                                                {{ day.return_count }} Retur
                                            </span>
                                            <span v-if="(day.jd_disbursed_count || 0) > 0" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-600 text-white shadow-2xs">
                                                <CheckCircle2 class="w-3 h-3 shrink-0" />
                                                <span>{{ day.jd_disbursed_count }} Cair</span>
                                            </span>
                                            <span v-if="(day.jd_ready_count || 0) > 0" class="px-2 py-0.5 rounded-full bg-teal-50 text-teal-800 ring-1 ring-inset ring-teal-500/30">
                                                {{ day.jd_ready_count }} Siap Cair
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        <div class="inline-flex items-center gap-1 text-[11px] font-mono font-bold">
                                            <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700">O:{{ day.crm_counts?.O || 0 }}</span>
                                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700">R:{{ day.crm_counts?.R || 0 }}</span>
                                            <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700">F:{{ day.crm_counts?.F || 0 }}</span>
                                            <span class="px-1.5 py-0.5 rounded bg-purple-50 text-purple-700">DB:{{ day.crm_counts?.F_DB || 0 }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5 text-right font-mono font-bold text-slate-900 whitespace-nowrap">
                                        {{ formatCurrency(day.gross_revenue) }}
                                    </td>
                                    <td class="px-4 py-3.5 text-right font-mono text-slate-600 whitespace-nowrap">
                                        {{ formatCurrency(day.cogs_total) }}
                                    </td>
                                    <td class="px-4 py-3.5 text-right font-mono font-extrabold whitespace-nowrap" :class="day.gross_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                        {{ formatCurrency(day.gross_profit) }}
                                    </td>
                                </tr>

                                <!-- Expanded Day Detail Orders Sub-Table -->
                                <tr v-if="isDayExpanded(day.date)" class="!bg-indigo-50/40">
                                    <td colspan="8" class="px-4 py-4 border-l-4 border-l-indigo-500">
                                        <OrdersDataTable
                                            :orders="day.orders || []"
                                            :payment-methods="paymentMethods"
                                            :show-date="false"
                                            :can-manage="canManageOrders"
                                            @edit="openEditModal"
                                            @delete="openDeleteModal"
                                        />
                                    </td>
                                </tr>
                            </template>
                            <tr v-if="!dailyGroups || dailyGroups.length === 0">
                                <td colspan="8" class="text-center py-12 text-slate-400">
                                    Tidak ada data order ditemukan.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="server"
                    :from="daysPagination?.from"
                    :to="daysPagination?.to"
                    :total="daysPagination?.total || 0"
                    :per-page="perPage"
                    :links="daysPagination?.links || []"
                    item-label="tanggal"
                    @update:per-page="handlePerPageChange"
                />
            </div>

            <!-- TAB 2: Seluruh Daftar Order (Flat List Tanpa Expand) -->
            <div v-else class="om-panel">
                <div class="om-panel-header border-l-4 border-l-emerald-600">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 bg-emerald-100/80 text-emerald-700 rounded-xl">
                            <List class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                Seluruh Daftar Order (Urut Terbaru)
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Menampilkan seluruh order secara langsung dengan limit {{ perPage }} data per halaman (opsi 20 / 50 / 100)
                            </p>
                        </div>
                    </div>
                    <span class="text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200/80 px-3 py-1 rounded-full self-start sm:self-auto">
                        Total: {{ orders?.total || 0 }} Order
                    </span>
                </div>

                <div class="p-4 bg-slate-200/35">
                    <OrdersDataTable
                        :orders="orders?.data || []"
                        :payment-methods="paymentMethods"
                        :show-date="true"
                        :can-manage="canManageOrders"
                        empty-text="Tidak ada order ditemukan pada filter ini."
                        @edit="openEditModal"
                        @delete="openDeleteModal"
                    />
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
        </div>

        <!-- Edit Order Modal (Finance Tim, Ketua Tim / Dealer, Akuntansi, Owner) -->
        <div v-if="showEditModal && editingOrder" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">Ubah Detail Order #{{ editingOrder.order_number }}</h3>
                        <p class="text-[11px] text-slate-500">Omset, tagihan HPP, biaya COD &amp; gross profit akan dihitung ulang otomatis.</p>
                    </div>
                    <button type="button" @click="showEditModal = false" class="p-1 text-slate-400 hover:text-slate-700 rounded-lg">
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <form @submit.prevent="submitEditOrder" class="flex-1 overflow-y-auto p-5 space-y-4 text-xs">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Tanggal Order *</label>
                            <input type="date" v-model="editForm.order_date" class="w-full text-xs rounded-xl border-slate-300 py-2" required />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Status Pengiriman *</label>
                            <select v-model="editForm.shipping_status" class="w-full text-xs rounded-xl border-slate-300 py-2">
                                <option value="dalam_proses">Dalam Proses</option>
                                <option value="terkirim">Terkirim</option>
                                <option value="proses_cair">Proses Cair</option>
                                <option value="return">Return</option>
                                <option value="bermasalah">Bermasalah</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Nama Customer *</label>
                            <input type="text" v-model="editForm.customer_name" class="w-full text-xs rounded-xl border-slate-300 py-2" required />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">No. HP / WhatsApp *</label>
                            <input type="text" v-model="editForm.customer_phone" class="w-full text-xs rounded-xl border-slate-300 py-2 font-mono" required />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Advertiser / Pengiklan</label>
                            <select v-model="editForm.advertiser_user_id" class="w-full text-xs rounded-xl border-slate-300 py-2">
                                <option value="">Umum / Tanpa Advertiser</option>
                                <option v-for="adv in (advertiserList || [])" :key="adv.id" :value="adv.id">{{ adv.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">CS Closing *</label>
                            <select v-model="editForm.cs_user_id" class="w-full text-xs rounded-xl border-slate-300 py-2" required>
                                <option v-for="cs in csList" :key="cs.id" :value="cs.id">{{ cs.name }} ({{ cs.cs_code }})</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold text-slate-700 mb-1">Paket Produk *</label>
                            <select v-model="editForm.product_bundle_id" class="w-full text-xs rounded-xl border-slate-300 py-2" required>
                                <option v-for="b in (bundles || [])" :key="b.id" :value="b.id">
                                    {{ b.name }} — {{ formatCurrency(b.selling_price) }} ({{ b.total_box }} Box)
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Ekspedisi *</label>
                            <select v-model="editForm.courier_id" class="w-full text-xs rounded-xl border-slate-300 py-2" required>
                                <option v-for="c in couriers" :key="c.id" :value="c.id">{{ c.name }} ({{ c.code }})</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Pembayaran *</label>
                            <select v-model="editForm.payment_method_id" class="w-full text-xs rounded-xl border-slate-300 py-2" required>
                                <option v-for="pm in paymentMethods" :key="pm.id" :value="pm.id">{{ pm.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Ongkir (Rp) *</label>
                            <input type="number" min="0" v-model.number="editForm.shipping_cost" class="w-full text-xs rounded-xl border-slate-300 py-2 font-mono" required />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Promo / Biaya Lain (Rp)</label>
                            <input type="number" min="0" v-model.number="editForm.promo_other_cost" class="w-full text-xs rounded-xl border-slate-300 py-2 font-mono" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">No. Resi / AWB</label>
                            <input type="text" v-model="editForm.tracking_number" class="w-full text-xs rounded-xl border-slate-300 py-2 font-mono" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Tipe Closing *</label>
                            <select v-model="editForm.closing_type" class="w-full text-xs rounded-xl border-slate-300 py-2">
                                <option value="O">O — Order Baru</option>
                                <option value="F">F — Follow Up</option>
                                <option value="R">R — Repeat Order</option>
                                <option value="F_DB">F-DB — FU Database</option>
                                <option value="R_DB">R-DB — Repeat Database</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold text-slate-700 mb-1">Alamat Lengkap</label>
                            <textarea v-model="editForm.customer_address" rows="2" class="w-full text-xs rounded-xl border-slate-300 py-2"></textarea>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="showEditModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold">
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="editForm.processing"
                            class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold shadow-xs cursor-pointer disabled:opacity-50"
                        >
                            {{ editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Delete Order Confirmation Modal -->
        <div v-if="showDeleteModal && deletingOrder" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md p-6 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="p-2.5 rounded-xl bg-rose-100 text-rose-600 shrink-0">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">Hapus Order #{{ deletingOrder.order_number }}?</h3>
                        <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                            Data order atas nama <strong>{{ deletingOrder.customer?.name }}</strong> senilai <strong>{{ formatCurrency(deletingOrder.gross_revenue) }}</strong> akan dihapus dari laporan harian &amp; tercatat di Log Aktivitas.
                        </p>
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showDeleteModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="confirmDeleteOrder"
                        :disabled="deletingBusy"
                        class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs cursor-pointer disabled:opacity-50"
                    >
                        {{ deletingBusy ? 'Menghapus...' : 'Ya, Hapus Order' }}
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
