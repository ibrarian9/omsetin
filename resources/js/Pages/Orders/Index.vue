<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, Deferred, router, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import {
    Plus, ShoppingBag, TrendingUp, DollarSign,
    Truck, Wallet, Banknote, BarChart3, PieChart, ChevronDown, ChevronRight, Calendar,
    CheckCircle2, List, Lock, Trash2, RefreshCw, RotateCcw, SlidersHorizontal, Search
} from 'lucide-vue-next';
import { formatDate, formatDayName } from '@/utils/date';
import { formatBox, formatPv } from '@/utils/number';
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
import ChartModeToggle from '@/Components/ChartModeToggle.vue';
import AsyncInteractiveChart from '@/Components/AsyncInteractiveChart.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import OrderEditModal from '@/Components/Orders/OrderEditModal.vue';
import OrderDetailModal from '@/Components/Orders/OrderDetailModal.vue';
import OrderTransferModal from '@/Components/Orders/OrderTransferModal.vue';
import BoxStatusPills from '@/Components/BoxStatusPills.vue';
import { useServerTableSort } from '@/composables/useServerTableSort';
import { useDebouncedCallback } from '@/composables/useDebounce';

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
        deliveredBox: number;
        inProcessBox: number;
        returnBox: number;
        totalBoxAll?: number;
        totalPv?: number;
        deliveredPv?: number;
        inProcessPv?: number;
        returnPv?: number;
        totalRevenue: number;
        totalGrossProfit: number;
        avgOrderValue: number;
        avgBoxPerOrder: number;
        profitMargin: number;
        statusCounts: Record<string, number>;
        deliveredCount: number;
        inProcessCount: number;
        allInProcessCount?: number;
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
        dailyBoxes?: number[];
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
        can_manage_jd_payouts?: boolean;
        can_update_own_order_status?: boolean;
        can_mark_own_jd_payout?: boolean;
        can_edit_orders?: boolean;
        can_delete_orders?: boolean;
        can_input_order?: boolean;
        is_advertiser?: boolean;
        is_junior_dealer?: boolean;
        role_summary?: string;
    };
}>();

const page = usePage();
const currentUserId = computed<number>(() => Number((page.props as any).auth?.user?.id || 0));
const effectivePermissions = computed(() => props.permissions || (page.props as any).auth?.permissions || {});
const canManageOrders = computed(() => Boolean(effectivePermissions.value?.can_manage_all_data));
const canManageJdPayouts = computed(() => Boolean(effectivePermissions.value?.can_manage_jd_payouts));
const canUpdateOwnStatus = computed(() => Boolean(effectivePermissions.value?.can_update_own_order_status));
const canMarkOwnJdPayout = computed(() => Boolean(effectivePermissions.value?.can_mark_own_jd_payout));
const canUseBulkToolbar = computed(() =>
    canManageOrders.value || canUpdateOwnStatus.value || canMarkOwnJdPayout.value
);
const canInputOrder = computed(() =>
    effectivePermissions.value?.can_input_order !== false
    && (!Array.isArray((page.props as any).auth?.allowed_menus) || (page.props as any).auth.allowed_menus.includes('orders_input'))
);
const isAutoSelfFilteredRole = computed(() =>
    Boolean(effectivePermissions.value?.is_advertiser || effectivePermissions.value?.is_junior_dealer)
);

// Edit & Delete Order modals (Finance Tim, Ketua Tim, Akuntansi, Owner)
const showEditModal = ref(false);
const editingOrder = ref<any>(null);

const showDeleteModal = ref(false);
const deletingOrder = ref<any>(null);
const deletingBusy = ref(false);

function openEditModal(order: any) {
    if (!canManageOrders.value) return;
    editingOrder.value = order;
    showEditModal.value = true;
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

// Order Detail Modal (includes full customer shipping address)
const showDetailModal = ref(false);
const detailOrder = ref<any>(null);

function openDetailModal(order: any) {
    detailOrder.value = order;
    showDetailModal.value = true;
}

function editOrderFromDetail(order?: any) {
    const target = order || detailOrder.value;
    if (!target || !canManageOrders.value) return;
    showDetailModal.value = false;
    openEditModal(target);
}

// Bulk Selection, Status Updates & JD Pencairan Actions
const selectedOrderIds = ref<number[]>([]);
const bulkStatus = ref<'dalam_proses' | 'terkirim' | 'proses_cair' | 'return' | 'bermasalah'>('terkirim');
const bulkShippingNotes = ref('');
const bulkBusy = ref(false);
const showBulkDeleteModal = ref(false);

const visibleOrdersById = computed<Map<number, any>>(() => {
    const map = new Map<number, any>();
    for (const o of props.orders?.data || []) {
        map.set(Number(o.id), o);
    }
    for (const day of props.dailyGroups || []) {
        for (const o of day.orders || []) {
            map.set(Number(o.id), o);
        }
    }
    return map;
});

function canUpdateOrderStatusRow(order: any): boolean {
    if (canManageOrders.value) return true;
    return canUpdateOwnStatus.value && Number(order?.advertiser_user_id || 0) === currentUserId.value;
}

function canMarkOrderPayoutRow(order: any): boolean {
    if (!order?.advertiser_is_jd || order?.shipping_status !== 'terkirim' || order?.jd_payout_status === 'sudah_tf') {
        return false;
    }
    if (canManageJdPayouts.value) return true;
    return canMarkOwnJdPayout.value && Number(order?.advertiser_user_id || 0) === currentUserId.value;
}

const selectedOrdersList = computed<any[]>(() =>
    selectedOrderIds.value.map((id) => visibleOrdersById.value.get(Number(id))).filter(Boolean)
);

const selectedStatusEditableIds = computed<number[]>(() =>
    selectedOrdersList.value.filter(canUpdateOrderStatusRow).map((o) => Number(o.id))
);

const selectedTransferableJdOrders = computed<any[]>(() =>
    selectedOrdersList.value.filter(canMarkOrderPayoutRow)
);

const showTransferModal = ref(false);
const transferTargetOrders = ref<any[]>([]);
const transferBusy = ref(false);

function openTransferModalForOrders(targetOrders: any[]) {
    const eligible = targetOrders.filter(canMarkOrderPayoutRow);
    if (eligible.length === 0) return;

    transferTargetOrders.value = eligible;
    showTransferModal.value = true;
}

function clearSelection() {
    selectedOrderIds.value = [];
}

function submitBulkStatus() {
    if (!canUseBulkToolbar.value || selectedStatusEditableIds.value.length === 0 || bulkBusy.value) return;
    bulkBusy.value = true;
    router.patch(route('orders.bulk-status'), {
        order_ids: selectedStatusEditableIds.value,
        shipping_status: bulkStatus.value,
        shipping_notes: bulkShippingNotes.value || undefined,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            selectedOrderIds.value = [];
            bulkShippingNotes.value = '';
        },
        onFinish: () => {
            bulkBusy.value = false;
        },
    });
}

function confirmBulkDelete() {
    if (!canManageOrders.value || selectedOrderIds.value.length === 0 || bulkBusy.value) return;
    bulkBusy.value = true;
    router.post(route('orders.bulk-destroy'), {
        order_ids: selectedOrderIds.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            showBulkDeleteModal.value = false;
            selectedOrderIds.value = [];
        },
        onFinish: () => {
            bulkBusy.value = false;
        },
    });
}

const currentTab = ref<'daily' | 'all'>(props.activeTab === 'daily' ? 'daily' : 'all');
const showMobileFilters = ref(false);
const search = ref(props.filters.search || '');
const status = ref(props.filters.status || '');
const payoutStatus = ref(props.filters.payout_status || '');
const csId = ref(props.filters.cs_id || '');
const advertiserId = ref(props.filters?.advertiser_id ? String(props.filters.advertiser_id) : 'all');
const startDate = ref(props.filters.start_date || '');
const endDate = ref(props.filters.end_date || '');
const perPage = ref<number>(Number(props.filters.per_page || props.daysPagination?.per_page || 20));

const { sortBy, sortDir, handleSort, syncFromFilters } = useServerTableSort(
    props.filters?.sort_by || 'order_date',
    props.filters?.sort_dir === 'asc' ? 'asc' : 'desc',
    ['customer_name', 'shipping_status'],
    () => applyTableReload()
);

watch(() => props.activeTab, (val) => {
    if (val === 'daily' || val === 'all') {
        currentTab.value = val;
    }
});

watch(currentTab, () => {
    selectedOrderIds.value = [];
});

watch(() => props.filters, (f) => {
    search.value = f?.search || '';
    status.value = f?.status || '';
    payoutStatus.value = f?.payout_status || '';
    csId.value = f?.cs_id || '';
    advertiserId.value = f?.advertiser_id ? String(f.advertiser_id) : 'all';
    startDate.value = f?.start_date || '';
    endDate.value = f?.end_date || '';
    perPage.value = Number(f?.per_page || props.daysPagination?.per_page || 20);
    syncFromFilters(f?.sort_by, f?.sort_dir);
}, { deep: true });

watch(() => [props.orders?.data, props.dailyGroups], () => {
    selectedOrderIds.value = [];
});

// Expand More state per hari (default tidak expand; auto-open bila pencarian aktif)
const expandedDates = ref<Record<string, boolean>>({});
const showOrderCharts = ref(false);

const hasActiveOrderFilters = computed(() =>
    Boolean(
        search.value.trim() ||
        status.value ||
        payoutStatus.value ||
        csId.value ||
        (advertiserId.value && advertiserId.value !== 'all' && (!isAutoSelfFilteredRole.value || advertiserId.value !== String(currentUserId.value)))
    )
);

function applyQuickStatus(nextStatus: string, nextPayout = '') {
    status.value = nextStatus;
    payoutStatus.value = nextPayout;
    applyFilter();
}

function resetAllOrderFilters() {
    search.value = '';
    status.value = '';
    payoutStatus.value = '';
    csId.value = '';
    advertiserId.value = isAutoSelfFilteredRole.value ? String(currentUserId.value) : 'all';
    applyFilter();
}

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

function formatCurrency(val: number): string {
    return formatFullCurrency(val);
}

const trendChartConfig = computed(() => {
    const cd = props.chartData;
    return {
        data: {
            labels: cd?.dates || [],
            datasets: [
                {
                    label: 'Omset Closing • Rp',
                    data: cd?.dailyRevenue || [],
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
                    data: cd?.dailyProfit || [],
                    type: 'line' as const,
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
                    label: 'Total Box',
                    data: cd?.dailyBoxes || cd?.dailyOrdersCount || [],
                    type: 'line' as const,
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
                        const ordCount = cd?.dailyOrdersCount?.[ctx.dataIndex];
                        return ` Total Box: ${formatBox(Number(ctx.raw))} Box${ordCount !== undefined ? ` (${ordCount} order)` : ''}`;
                    }
                    return ` ${ctx.dataset.label}: ${formatCurrency(Number(ctx.raw))}`;
                }),
            },
            scales: {
                yRevenue: currencyYAxisOptions('left'),
                yOrders: countYAxisOptions('right', ' box'),
                x: categoryXAxisOptions(),
            },
        },
    };
});

const statusChartConfig = computed(() => {
    const sb = props.chartData?.statusBreakdown;
    const rawData = sb?.data || [];
    const statusTotal = rawData.reduce((acc, n) => acc + Number(n || 0), 0);

    return {
        data: {
            labels: sb?.labels || [],
            datasets: [
                {
                    data: rawData,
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
            layout: baseChartLayoutPadding(),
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
    };
});

function buildOrderFilterParams() {
    return {
        tab: currentTab.value,
        per_page: perPage.value,
        search: search.value || undefined,
        status: status.value || undefined,
        payout_status: payoutStatus.value || undefined,
        cs_id: csId.value || undefined,
        advertiser_id: advertiserId.value || 'all',
        start_date: startDate.value || undefined,
        end_date: endDate.value || undefined,
        sort_by: sortBy.value,
        sort_dir: sortDir.value,
    };
}

function applyFilter() {
    selectedOrderIds.value = [];
    router.get(route('orders.index'), buildOrderFilterParams(), {
        only: ['orders', 'dailyGroups', 'daysPagination', 'activeTab', 'stats', 'chartData', 'filters'],
        preserveState: true,
        preserveScroll: true,
    });
}

function applyTableReload() {
    selectedOrderIds.value = [];
    router.get(route('orders.index'), buildOrderFilterParams(), {
        only: ['orders', 'dailyGroups', 'daysPagination', 'filters'],
        preserveState: true,
        preserveScroll: true,
    });
}

const debouncedSearchFilter = useDebouncedCallback(applyFilter, 350);

function showAllAdvertisers() {
    advertiserId.value = 'all';
    applyFilter();
}

function showMyOrdersOnly() {
    if (!currentUserId.value) return;
    advertiserId.value = String(currentUserId.value);
    applyFilter();
}

function handlePerPageChange(nextPerPage: number) {
    perPage.value = nextPerPage;
    applyTableReload();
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
                        Kelola daftar order dan rekap harian beserta status kirim, rincian box, dan pencairan.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                    <Link
                        v-if="canInputOrder"
                        :href="route('orders.ai-import')"
                        class="min-h-[44px] sm:min-h-0 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-4 py-2 rounded-xl shadow-xs transition flex items-center gap-1.5"
                    >
                        <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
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
                    Pengubahan dan penghapusan data order hanya dapat dilakukan oleh <strong>Finance Tim</strong> atau <strong>Ketua Tim</strong>.
                </span>
            </div>

            <!-- Filter Bar + Quick Status Pills -->
            <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-2xs space-y-3">
                <!-- Mobile Quick Search + Filter Drawer Button -->
                <div class="flex items-center gap-2 md:hidden">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            type="text"
                            v-model="search"
                            placeholder="Cari resi, pelanggan, HP..."
                            @input="debouncedSearchFilter"
                            @keyup.enter="applyFilter"
                            class="w-full min-h-[44px] text-xs rounded-xl border-slate-300 py-2 pl-9 pr-3"
                        />
                    </div>
                    <button
                        type="button"
                        @click="showMobileFilters = !showMobileFilters"
                        class="min-h-[44px] inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 cursor-pointer shrink-0"
                    >
                        <SlidersHorizontal class="w-4 h-4 text-indigo-600" />
                        <span>{{ showMobileFilters ? 'Tutup' : 'Filter' }}</span>
                    </button>
                </div>

                <div :class="showMobileFilters ? 'flex flex-wrap items-center gap-2.5' : 'hidden md:flex flex-wrap items-center gap-2.5'">
                    <div class="hidden md:block flex-1 min-w-[200px]">
                        <input
                            type="text"
                            v-model="search"
                            placeholder="Cari resi, nama pelanggan, atau nomor HP..."
                            @input="debouncedSearchFilter"
                            @keyup.enter="applyFilter"
                            class="w-full text-xs rounded-xl border-slate-300 py-2 px-3"
                        />
                    </div>

                    <select v-model="payoutStatus" @change="applyFilter" aria-label="Filter Pencairan" class="min-h-[44px] md:min-h-0 flex-1 sm:flex-initial text-xs rounded-xl border-slate-300 py-2 px-3">
                        <option value="">Semua Pencairan</option>
                        <option value="sudah_tf">Sudah Dicairkan (JD)</option>
                        <option value="siap_cair">Siap Cair (JD)</option>
                        <option value="belum_sampai">Belum Sampai (JD)</option>
                        <option value="non_jd">Non-JD (Tim)</option>
                        <option value="cod_matched">COD Sudah Cair</option>
                    </select>

                    <select v-model="advertiserId" @change="applyFilter" class="min-h-[42px] md:min-h-0 flex-1 sm:flex-initial text-xs rounded-xl border-slate-300 py-2 px-3">
                        <option value="all">Semua Pengiklan</option>
                        <option v-for="adv in (advertiserList || [])" :key="adv.id" :value="String(adv.id)">
                            {{ adv.name }}
                        </option>
                    </select>

                    <select v-model="csId" @change="applyFilter" class="min-h-[42px] md:min-h-0 flex-1 sm:flex-initial text-xs rounded-xl border-slate-300 py-2 px-3">
                        <option value="">Semua CS</option>
                        <option v-for="cs in csList" :key="cs.id" :value="cs.id">
                            {{ cs.name }} ({{ cs.cs_code || 'CS' }})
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
                        v-if="hasActiveOrderFilters"
                        type="button"
                        @click="resetAllOrderFilters"
                        class="min-h-[40px] md:min-h-0 inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition cursor-pointer"
                    >
                        <RotateCcw class="w-3.5 h-3.5" />
                        <span>Reset</span>
                    </button>
                </div>

                <!-- 1-Click Quick Status Pills -->
                <div class="flex items-center gap-1.5 pt-2 border-t border-slate-100 overflow-x-auto pb-0.5">
                    <button
                        type="button"
                        @click="applyQuickStatus('', '')"
                        class="min-h-[38px] sm:min-h-0 shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="!status && !payoutStatus ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                    >
                        Semua
                    </button>
                    <button
                        type="button"
                        @click="applyQuickStatus('dalam_proses', '')"
                        class="min-h-[38px] sm:min-h-0 shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="status === 'dalam_proses' && !payoutStatus ? 'bg-amber-600 text-white' : 'bg-amber-50 text-amber-800 hover:bg-amber-100'"
                    >
                        Dalam Proses
                    </button>
                    <button
                        type="button"
                        @click="applyQuickStatus('terkirim', '')"
                        class="min-h-[38px] sm:min-h-0 shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="status === 'terkirim' && !payoutStatus ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-800 hover:bg-emerald-100'"
                    >
                        Terkirim
                    </button>
                    <button
                        type="button"
                        @click="applyQuickStatus('return', '')"
                        class="min-h-[40px] sm:min-h-0 shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="status === 'return' && !payoutStatus ? 'bg-rose-600 text-white' : 'bg-rose-50 text-rose-800 hover:bg-rose-100'"
                    >
                        Return
                    </button>
                    <button
                        type="button"
                        @click="applyQuickStatus('bermasalah', '')"
                        class="min-h-[40px] sm:min-h-0 shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="status === 'bermasalah' && !payoutStatus ? 'bg-orange-600 text-white' : 'bg-orange-50 text-orange-800 hover:bg-orange-100'"
                    >
                        Bermasalah
                    </button>
                    <button
                        type="button"
                        @click="applyQuickStatus('proses_cair', '')"
                        class="min-h-[40px] sm:min-h-0 shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="status === 'proses_cair' && !payoutStatus ? 'bg-sky-600 text-white' : 'bg-sky-50 text-sky-800 hover:bg-sky-100'"
                    >
                        Proses Cair
                    </button>
                    <button
                        type="button"
                        @click="applyQuickStatus('', 'siap_cair')"
                        class="min-h-[40px] sm:min-h-0 shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="payoutStatus === 'siap_cair' ? 'bg-teal-600 text-white' : 'bg-teal-50 text-teal-800 hover:bg-teal-100'"
                    >
                        Siap Cair JD
                    </button>
                </div>
            </div>

            <!-- Auto-Filter Notice for JD / Advertiser -->
            <div
                v-if="isAutoSelfFilteredRole"
                class="rounded-xl border border-indigo-200 bg-indigo-50/70 px-4 py-2.5 text-xs text-indigo-900 flex flex-wrap items-center justify-between gap-2"
            >
                <span v-if="advertiserId === String(currentUserId)">
                    <strong>Filter Otomatis Akun Anda:</strong> Daftar order disaring otomatis ke orderan iklan milik Anda sendiri.
                </span>
                <span v-else>
                    Menampilkan order dari semua pengiklan tim. Anda dapat kembali menyaring ke order akun Anda kapan saja.
                </span>
                <button
                    v-if="advertiserId === String(currentUserId)"
                    type="button"
                    @click="showAllAdvertisers"
                    class="px-3 py-1 rounded-lg bg-white border border-indigo-200 text-indigo-700 font-bold hover:bg-indigo-100 transition cursor-pointer"
                >
                    Tampilkan Semua Pengiklan
                </button>
                <button
                    v-else
                    type="button"
                    @click="showMyOrdersOnly"
                    class="px-3 py-1 rounded-lg bg-indigo-600 text-white font-bold hover:bg-indigo-700 transition cursor-pointer"
                >
                    Filter ke Akun Saya
                </button>
            </div>

            <!-- 1. 4 Kartu KPI Ringkas (Box-First) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4" v-if="stats">
                <div class="om-kpi-card border-t-indigo-600 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Total Box Aktif</span>
                        <div class="p-2 bg-indigo-50 text-indigo-600 rounded-lg">
                            <ShoppingBag class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-xl font-black text-slate-900 font-mono">
                            {{ formatBox(stats.totalBox) }} <span class="text-xs font-bold text-indigo-700 font-sans">Box</span>
                        </div>
                        <div class="text-xs text-slate-600 mt-0.5">
                            {{ stats.totalOrders.toLocaleString('id-ID') }} paket &middot; <strong class="text-violet-700 font-mono">{{ formatPv(stats.totalPv || 0) }} PV</strong>
                        </div>
                        <BoxStatusPills
                            class="mt-1.5"
                            :delivered="stats.deliveredBox"
                            :in-process="stats.inProcessBox"
                            :returned="stats.returnBox"
                            compact
                        />
                    </div>
                </div>

                <div class="om-kpi-card border-t-violet-500 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Omset Closing</span>
                        <div class="p-2 bg-violet-50 text-violet-600 rounded-lg">
                            <TrendingUp class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-xl font-black text-violet-700 font-mono">
                            {{ formatCurrency(stats.totalRevenue) }}
                        </div>
                        <div class="text-xs text-slate-600 mt-1">
                            Rata-rata {{ formatCurrency(stats.avgOrderValue) }} per order
                        </div>
                    </div>
                </div>

                <div class="om-kpi-card border-t-emerald-500 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Gross Profit &amp; JD</span>
                        <div class="p-2 bg-emerald-50 text-emerald-600 rounded-lg">
                            <DollarSign class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-xl font-black text-emerald-700 font-mono">
                            {{ formatCurrency(stats.totalGrossProfit) }}
                        </div>
                        <div class="text-xs text-slate-600 mt-1 flex flex-wrap items-center gap-x-1.5">
                            <span>Margin {{ stats.profitMargin }}%</span>
                            <span v-if="(stats.jdReadyCount || 0) > 0" class="text-teal-700 font-bold">
                                &middot; {{ stats.jdReadyCount }} Siap Cair
                            </span>
                            <span v-if="(stats.jdDisbursedCount || 0) > 0" class="text-emerald-700 font-semibold">
                                &middot; {{ stats.jdDisbursedCount }} Cair
                            </span>
                        </div>
                    </div>
                </div>

                <div class="om-kpi-card border-t-teal-500 flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Kirim Sukses &amp; COD</span>
                        <div class="p-2 bg-teal-50 text-teal-600 rounded-lg">
                            <Truck class="w-4 h-4" aria-hidden="true" />
                        </div>
                    </div>
                    <div class="mt-2.5">
                        <div class="text-xl font-black text-teal-700 font-mono">
                            {{ stats.deliverySuccessRate }}%
                        </div>
                        <div class="text-xs text-slate-600 mt-1">
                            COD {{ stats.codPercent }}% ({{ stats.codCount }}) &middot; TF {{ stats.transferCount }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Interactive Charts Section (Collapsible so orders table appears immediately on first screen) -->
            <Deferred v-if="showOrderCharts" data="chartData">
                <template #fallback>
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                        <div class="lg:col-span-2 bg-white p-5 rounded-2xl border border-slate-200 shadow-sm h-96 animate-pulse flex items-center justify-center text-xs text-slate-400">
                            Memuat grafik tren closing...
                        </div>
                        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm h-96 animate-pulse flex items-center justify-center text-xs text-slate-400">
                            Memuat grafik proporsi status...
                        </div>
                    </div>
                </template>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4" v-if="chartData">
                    <div class="lg:col-span-2 bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between pb-3 border-b border-slate-100 gap-2">
                            <div class="flex items-center gap-2">
                                <div class="p-2 bg-indigo-50 text-indigo-600 rounded-lg">
                                    <BarChart3 class="w-4 h-4" />
                                </div>
                                <div>
                                    <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wide">
                                        Tren Closing Harian: Omset vs Profit vs Box
                                    </h3>
                                    <p class="text-[11px] text-slate-600">Ringkasan perolehan omset, laba kotor, dan jumlah Box per hari</p>
                                </div>
                            </div>
                            <ChartModeToggle />
                        </div>
                        <div class="h-80 relative">
                            <AsyncInteractiveChart
                                v-if="chartData.dates && chartData.dates.length"
                                type="bar"
                                :data="trendChartConfig.data"
                                :options="trendChartConfig.options"
                            />
                            <div v-else class="flex flex-col items-center justify-center h-full text-slate-400 text-xs">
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
                            <ChartModeToggle />
                        </div>
                        <div class="h-80 flex items-center justify-center relative">
                            <AsyncInteractiveChart
                                v-if="chartData.statusBreakdown?.data?.length"
                                type="doughnut"
                                :data="statusChartConfig.data"
                                :options="statusChartConfig.options"
                            />
                            <div v-else class="flex flex-col items-center justify-center h-full text-slate-400 text-xs">
                                <PieChart class="w-8 h-8 text-slate-300 mb-1" />
                                <span>Tidak ada data status.</span>
                            </div>
                        </div>
                    </div>
                </div>
            </Deferred>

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
                            class="px-2 py-0.5 rounded-full text-[11px] font-extrabold"
                            :class="currentTab === 'daily' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-200 text-slate-700'"
                        >
                            {{ daysPagination?.total ?? dailyGroups?.length ?? 0 }} Hari
                        </span>
                    </button>
                </div>

                <button
                    type="button"
                    @click="showOrderCharts = !showOrderCharts"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold border transition cursor-pointer"
                    :class="showOrderCharts
                        ? 'bg-indigo-50 text-indigo-700 border-indigo-200 hover:bg-indigo-100'
                        : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                >
                    <BarChart3 class="w-3.5 h-3.5" />
                    <span>{{ showOrderCharts ? 'Tutup Grafik' : 'Lihat Grafik Tren' }}</span>
                </button>
            </div>

            <!-- Bulk Action Toolbar (Managers & Self-Service JD / Advertiser Accounts) -->
            <div
                v-if="canUseBulkToolbar && selectedOrderIds.length > 0"
                class="bg-slate-900 text-white rounded-xl px-4 py-3 shadow-lg flex flex-wrap items-center justify-between gap-3"
            >
                <div class="flex items-center gap-2.5 text-xs">
                    <span class="px-2.5 py-1 rounded-lg bg-indigo-500 font-extrabold text-white">
                        {{ selectedOrderIds.length }} Dipilih
                    </span>
                    <span class="text-slate-300 hidden sm:inline">Aksi massal untuk order terpilih:</span>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <template v-if="selectedStatusEditableIds.length > 0">
                        <select
                            v-model="bulkStatus"
                            class="text-xs rounded-lg bg-slate-800 border-slate-700 text-white py-1.5 px-3"
                        >
                            <option value="dalam_proses">Dalam Proses</option>
                            <option value="terkirim">Terkirim</option>
                            <option value="proses_cair">Proses Cair</option>
                            <option value="return">Return</option>
                            <option value="bermasalah">Bermasalah</option>
                        </select>
                        <input
                            type="text"
                            v-model="bulkShippingNotes"
                            placeholder="Catatan status (opsional)"
                            class="text-xs rounded-lg bg-slate-800 border-slate-700 text-white placeholder-slate-400 py-1.5 px-3 w-44 sm:w-52"
                        />
                        <button
                            type="button"
                            @click="submitBulkStatus"
                            :disabled="bulkBusy"
                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-white text-xs font-bold transition cursor-pointer disabled:opacity-50"
                        >
                            <RefreshCw class="w-3.5 h-3.5 shrink-0" />
                            <span>Ubah Status ({{ selectedStatusEditableIds.length }})</span>
                        </button>
                    </template>
                    <button
                        v-if="selectedTransferableJdOrders.length > 0"
                        type="button"
                        @click="openTransferModalForOrders(selectedTransferableJdOrders)"
                        :disabled="bulkBusy || transferBusy"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition cursor-pointer disabled:opacity-50"
                    >
                        <Banknote class="w-3.5 h-3.5 shrink-0" />
                        <span>Tandai Cair / TF ({{ selectedTransferableJdOrders.length }})</span>
                    </button>
                    <button
                        v-if="canManageOrders"
                        type="button"
                        @click="showBulkDeleteModal = true"
                        :disabled="bulkBusy"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold transition cursor-pointer disabled:opacity-50"
                    >
                        <Trash2 class="w-3.5 h-3.5 shrink-0" />
                        <span>Hapus Terpilih</span>
                    </button>
                    <button
                        type="button"
                        @click="clearSelection"
                        class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold transition cursor-pointer"
                    >
                        Batal
                    </button>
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

                <!-- Kartu Mobile Rekap Harian -->
                <div class="md:hidden p-4 bg-slate-100/70 space-y-3">
                    <div v-for="day in (dailyGroups || [])" :key="`m-${day.date}`" class="bg-white rounded-xl border border-slate-200 overflow-hidden shadow-2xs">
                        <div class="p-3.5 space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-extrabold text-sm text-slate-900">{{ formatDate(day.date) }}</div>
                                    <div class="text-xs text-slate-600 capitalize">{{ formatDayName(day.date) }}</div>
                                </div>
                                <button
                                    @click="toggleDayExpand(day.date)"
                                    type="button"
                                    class="min-h-[40px] inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer shrink-0"
                                    :class="isDayExpanded(day.date) ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-indigo-50 text-indigo-700 border-indigo-200'"
                                >
                                    <ChevronDown v-if="isDayExpanded(day.date)" class="w-3.5 h-3.5" aria-hidden="true" />
                                    <ChevronRight v-else class="w-3.5 h-3.5" aria-hidden="true" />
                                    <span>{{ isDayExpanded(day.date) ? 'Tutup' : `Detail (${day.total_orders})` }}</span>
                                </button>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <span class="font-bold text-indigo-700">{{ formatBox(day.total_box) }} Box Aktif <span class="font-normal text-slate-600">({{ day.total_orders }} order)</span></span>
                                <span class="font-mono font-bold" :class="day.gross_profit >= 0 ? 'text-emerald-700' : 'text-rose-700'">
                                    GP {{ formatCurrency(day.gross_profit) }}
                                </span>
                            </div>

                            <BoxStatusPills
                                :delivered="day.delivered_box"
                                :in-process="day.in_process_box"
                                :returned="day.return_box"
                                compact
                            />

                            <div class="flex items-center justify-between text-xs pt-2 border-t border-slate-100 font-mono">
                                <span class="text-slate-600">Omset <strong class="text-slate-900">{{ formatCurrency(day.gross_revenue) }}</strong></span>
                                <span class="text-slate-600">HPP {{ formatCurrency(day.cogs_total) }}</span>
                            </div>
                        </div>

                        <div v-if="isDayExpanded(day.date)" class="p-3 bg-indigo-50/40 border-t border-indigo-200">
                            <OrdersDataTable
                                :orders="day.orders || []"
                                :payment-methods="paymentMethods"
                                :show-date="false"
                                :can-manage="canManageOrders"
                                :permissions="effectivePermissions"
                                :client-sort="true"
                                v-model:selected-ids="selectedOrderIds"
                                @detail="openDetailModal"
                                @edit="openEditModal"
                                @delete="openDeleteModal"
                                @mark-payout="openTransferModalForOrders([$event])"
                            />
                        </div>
                    </div>

                    <div v-if="!dailyGroups || dailyGroups.length === 0" class="text-center py-10 text-xs text-slate-600 bg-white rounded-xl border border-slate-200">
                        Tidak ada data order ditemukan.
                    </div>
                </div>

                <div class="hidden md:block overflow-x-auto">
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
                                        <div class="text-xs font-bold text-indigo-600">{{ formatBox(day.total_box) }} Box Aktif</div>
                                        <BoxStatusPills
                                            class="mt-1"
                                            :delivered="day.delivered_box"
                                            :in-process="day.in_process_box"
                                            :returned="day.return_box"
                                            compact
                                            align="center"
                                        />
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        <div class="inline-flex flex-wrap items-center justify-center gap-1.5 text-[11px] font-bold">
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                                {{ day.delivered_count }} Terkirim ({{ formatBox(day.delivered_box) }} Box)
                                            </span>
                                            <span v-if="day.in_process_count > 0" class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20">
                                                {{ day.in_process_count }} Proses ({{ formatBox(day.in_process_box) }} Box)
                                            </span>
                                            <span v-if="day.return_count > 0" class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20">
                                                {{ day.return_count }} Retur ({{ formatBox(day.return_box) }} Box)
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
                                            :permissions="effectivePermissions"
                                            :client-sort="true"
                                            v-model:selected-ids="selectedOrderIds"
                                            @detail="openDetailModal"
                                            @edit="openEditModal"
                                            @delete="openDeleteModal"
                                            @mark-payout="openTransferModalForOrders([$event])"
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
                                Klik baris mana saja untuk melihat detail &amp; alamat lengkap, atau klik judul kolom untuk mengurutkan
                            </p>
                        </div>
                    </div>
                </div>

                <div class="p-4 bg-slate-200/35">
                    <OrdersDataTable
                        :orders="orders?.data || []"
                        :payment-methods="paymentMethods"
                        :show-date="true"
                        :can-manage="canManageOrders"
                        :permissions="effectivePermissions"
                        :sort-by="sortBy"
                        :sort-dir="sortDir"
                        v-model:selected-ids="selectedOrderIds"
                        empty-text="Tidak ada order ditemukan pada filter ini."
                        @sort="handleSort"
                        @detail="openDetailModal"
                        @edit="openEditModal"
                        @delete="openDeleteModal"
                        @mark-payout="openTransferModalForOrders([$event])"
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

        <OrderEditModal
            :show="showEditModal"
            :order="editingOrder"
            :cs-list="csList"
            :advertiser-list="advertiserList"
            :bundles="bundles"
            :couriers="couriers"
            :payment-methods="paymentMethods"
            @close="showEditModal = false"
        />

        <ConfirmModal
            :show="showDeleteModal && !!deletingOrder"
            :title="deletingOrder ? `Hapus Order ${deletingOrder.customer?.name} (${formatDayName(deletingOrder.order_date)}, ${formatDate(deletingOrder.order_date)})?` : 'Hapus Order?'"
            :message="deletingOrder ? `Data order atas nama ${deletingOrder.customer?.name} senilai ${formatCurrency(deletingOrder.gross_revenue)} akan dihapus dari laporan harian & tercatat di Log Aktivitas.` : ''"
            confirm-label="Ya, Hapus Order"
            :busy="deletingBusy"
            @confirm="confirmDeleteOrder"
            @cancel="showDeleteModal = false"
        />

        <ConfirmModal
            :show="showBulkDeleteModal && canManageOrders"
            :title="`Hapus ${selectedOrderIds.length} Order Terpilih?`"
            :message="`Seluruh ${selectedOrderIds.length} order yang Anda pilih akan dihapus dari daftar & rekap harian, pengajuan JD yang masih terbuka akan disesuaikan otomatis, dan aksi tercatat di Log Aktivitas.`"
            :confirm-label="`Ya, Hapus ${selectedOrderIds.length} Order`"
            :busy="bulkBusy"
            @confirm="confirmBulkDelete"
            @cancel="showBulkDeleteModal = false"
        />

        <OrderDetailModal
            :show="showDetailModal"
            :order="detailOrder"
            :can-manage-orders="canManageOrders"
            @close="showDetailModal = false"
            @edit="editOrderFromDetail"
        />

        <OrderTransferModal
            :show="showTransferModal"
            :target-orders="transferTargetOrders"
            @close="showTransferModal = false"
            @success="selectedOrderIds = []"
            @processing-change="transferBusy = $event"
        />
    </AuthenticatedLayout>
</template>
