<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, Deferred, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import {
    Plus, ShoppingBag, TrendingUp, DollarSign,
    Truck, Wallet, Banknote, BarChart3, PieChart, ChevronDown, ChevronRight, Calendar,
    CheckCircle2, List, X, Lock, AlertTriangle,
    Eye, MapPin, Phone, Package, Trash2, RefreshCw, ExternalLink
} from 'lucide-vue-next';
import { formatDate, formatDayName } from '@/utils/date';
import { formatBox } from '@/utils/number';
import { INDONESIA_PROVINCES, formatWhatsAppUrl } from '@/utils/regions';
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
import PaymentMethodBadge from '@/Components/PaymentMethodBadge.vue';
import ProductBrandBadges from '@/Components/ProductBrandBadges.vue';
import { shippingStatusMeta } from '@/utils/badges';
import { useEscapeKey } from '@/composables/useEscapeKey';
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
const editForm = useForm({
    order_date: '',
    customer_name: '',
    customer_phone: '',
    customer_address: '',
    customer_province: '',
    customer_city: '',
    customer_subdistrict: '',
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
    editForm.customer_province = order.customer?.province || '';
    editForm.customer_city = order.customer?.city || '';
    editForm.customer_subdistrict = order.customer?.subdistrict || '';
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

// Order Detail Modal (includes full customer shipping address)
const showDetailModal = ref(false);
const detailOrder = ref<any>(null);

function openDetailModal(order: any) {
    detailOrder.value = order;
    showDetailModal.value = true;
}

function editOrderFromDetail() {
    if (!detailOrder.value || !canManageOrders.value) return;
    const target = detailOrder.value;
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
const transferTargetLabel = ref('');
const transferTargetAmount = ref(0);
const transferForm = useForm({
    order_ids: [] as number[],
    transfer_reference: '',
    notes: '',
});

function openTransferModalForOrders(targetOrders: any[]) {
    const eligible = targetOrders.filter(canMarkOrderPayoutRow);
    if (eligible.length === 0) return;

    transferForm.clearErrors();
    transferForm.order_ids = eligible.map((o) => Number(o.id));
    transferForm.transfer_reference = '';
    transferForm.notes = '';

    const advNames = Array.from(new Set(eligible.map((o) => o.advertiser?.name || 'JD')));
    transferTargetLabel.value = `${eligible.length} paket (${advNames.join(', ')})`;
    transferTargetAmount.value = eligible.reduce((sum, o) => sum + Number(o.gross_profit || 0), 0);
    showTransferModal.value = true;
}

function submitMarkTransferred() {
    if (transferForm.order_ids.length === 0 || transferForm.processing) return;
    transferForm.post(route('orders.mark-transferred'), {
        preserveScroll: true,
        onSuccess: () => {
            showTransferModal.value = false;
            selectedOrderIds.value = [];
            transferForm.reset();
        },
    });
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

useEscapeKey(() => {
    if (showTransferModal.value && !transferForm.processing) {
        showTransferModal.value = false;
    } else if (showBulkDeleteModal.value && !bulkBusy.value) {
        showBulkDeleteModal.value = false;
    } else if (showDeleteModal.value && !deletingBusy.value) {
        showDeleteModal.value = false;
    } else if (showEditModal.value && !editForm.processing) {
        showEditModal.value = false;
    } else if (showDetailModal.value) {
        showDetailModal.value = false;
    }
});

const currentTab = ref<'daily' | 'all'>(props.activeTab === 'daily' ? 'daily' : 'all');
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
                    label: 'Jumlah Paket',
                    data: cd?.dailyOrdersCount || [],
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
                        placeholder="Cari Resi, Nama Pelanggan, No HP..."
                        @input="debouncedSearchFilter"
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
                        <option value="all">Semua Pengiklan</option>
                        <option v-for="adv in (advertiserList || [])" :key="adv.id" :value="String(adv.id)">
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
                        <div class="text-[11px] text-slate-400 mt-0.5 flex flex-wrap items-center gap-x-1.5">
                            <span>Margin: {{ stats.profitMargin }}%</span>
                            <span v-if="(stats.jdReadyCount || 0) > 0" class="text-teal-700 font-bold">
                                &bull; {{ stats.jdReadyCount }} Siap Cair
                            </span>
                            <span v-if="(stats.jdDisbursedCount || 0) > 0" class="text-emerald-700 font-semibold">
                                &bull; {{ stats.jdDisbursedCount }} JD Cair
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

            <!-- 2. Interactive Charts Section (Deferred load + Async Chart bundle) -->
            <Deferred data="chartData">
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
                                        Tren Closing Harian: Omset vs Profit vs Paket
                                    </h3>
                                    <p class="text-[11px] text-slate-400">Ringkasan perolehan omset, laba kotor, dan jumlah paket per hari</p>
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
                            class="px-2 py-0.5 rounded-full text-[10px] font-extrabold"
                            :class="currentTab === 'daily' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-200 text-slate-700'"
                        >
                            {{ daysPagination?.total ?? dailyGroups?.length ?? 0 }} Hari
                        </span>
                    </button>
                </div>

                <div class="px-2 text-[11px] text-slate-500">
                    Klik baris tabel mana saja untuk detail &amp; alamat lengkap
                </div>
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
                        :disabled="bulkBusy || transferForm.processing"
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

        <!-- Edit Order Modal (Finance Tim, Ketua Tim / Dealer, Akuntansi, Owner) -->
        <div
            v-if="showEditModal && editingOrder"
            @click.self="!editForm.processing && (showEditModal = false)"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
        >
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">
                            Ubah Detail Order • {{ editingOrder.customer?.name }} (<span class="capitalize">{{ formatDayName(editingOrder.order_date) }}</span>, {{ formatDate(editingOrder.order_date) }})
                        </h3>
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
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Provinsi</label>
                            <input type="text" list="edit-order-province-options" v-model="editForm.customer_province" placeholder="Cth: Jawa Barat" class="w-full text-xs rounded-xl border-slate-300 py-2" />
                            <datalist id="edit-order-province-options">
                                <option v-for="prov in INDONESIA_PROVINCES" :key="prov" :value="prov" />
                            </datalist>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Kota / Kabupaten</label>
                            <input type="text" v-model="editForm.customer_city" placeholder="Cth: Bandung" class="w-full text-xs rounded-xl border-slate-300 py-2" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold text-slate-700 mb-1">Kecamatan</label>
                            <input type="text" v-model="editForm.customer_subdistrict" placeholder="Cth: Coblong" class="w-full text-xs rounded-xl border-slate-300 py-2" />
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
        <div
            v-if="showDeleteModal && deletingOrder"
            @click.self="!deletingBusy && (showDeleteModal = false)"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
        >
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md p-6 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="p-2.5 rounded-xl bg-rose-100 text-rose-600 shrink-0">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">
                            Hapus Order {{ deletingOrder.customer?.name }} (<span class="capitalize">{{ formatDayName(deletingOrder.order_date) }}</span>, {{ formatDate(deletingOrder.order_date) }})?
                        </h3>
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

        <!-- Bulk Delete Confirmation Modal -->
        <div
            v-if="showBulkDeleteModal && canManageOrders"
            @click.self="!bulkBusy && (showBulkDeleteModal = false)"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
        >
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md p-6 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="p-2.5 rounded-xl bg-rose-100 text-rose-600 shrink-0">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">Hapus {{ selectedOrderIds.length }} Order Terpilih?</h3>
                        <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                            Seluruh <strong>{{ selectedOrderIds.length }} order</strong> yang Anda pilih akan dihapus dari daftar &amp; rekap harian, pengajuan JD yang masih terbuka akan disesuaikan otomatis, dan aksi tercatat di Log Aktivitas.
                        </p>
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showBulkDeleteModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600">
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="confirmBulkDelete"
                        :disabled="bulkBusy"
                        class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs cursor-pointer disabled:opacity-50"
                    >
                        {{ bulkBusy ? 'Menghapus...' : `Ya, Hapus ${selectedOrderIds.length} Order` }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Detail Order Modal (Full Shipping Address, Items & Financials) -->
        <div
            v-if="showDetailModal && detailOrder"
            @click.self="showDetailModal = false"
            role="dialog"
            aria-modal="true"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 overflow-y-auto"
        >
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl overflow-hidden my-6">
                <div class="px-5 py-4 border-b border-slate-100 bg-slate-50 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-indigo-100 text-indigo-700 shrink-0">
                            <Eye class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">Detail Order • {{ detailOrder.customer?.name }}</h3>
                            <p class="text-[11px] text-slate-500 mt-1 flex flex-wrap items-center gap-1.5">
                                <span>{{ formatDate(detailOrder.order_date) }} (<span class="capitalize">{{ formatDayName(detailOrder.order_date) }}</span>)</span>
                                <span
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold ring-1 ring-inset"
                                    :class="shippingStatusMeta(detailOrder.shipping_status).badgeClass"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full" :class="shippingStatusMeta(detailOrder.shipping_status).dotClass"></span>
                                    <span>{{ shippingStatusMeta(detailOrder.shipping_status).label }}</span>
                                </span>
                                <PaymentMethodBadge
                                    :code="detailOrder.payment_method?.code"
                                    :name="detailOrder.payment_method?.name"
                                    size="xs"
                                />
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <Link
                            :href="route('orders.show', detailOrder.id)"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-[11px] font-semibold text-indigo-600 hover:bg-indigo-50 transition"
                        >
                            <span>Halaman Penuh</span>
                            <ExternalLink class="w-3 h-3" />
                        </Link>
                        <button type="button" @click="showDetailModal = false" class="p-1 text-slate-400 hover:text-slate-700 cursor-pointer">
                            <X class="w-4 h-4" />
                        </button>
                    </div>
                </div>

                <div class="p-5 space-y-4 text-xs max-h-[75vh] overflow-y-auto">
                    <!-- Pelanggan & Alamat Lengkap -->
                    <div class="rounded-xl border border-sky-200 bg-sky-50/50 p-4 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5 font-extrabold text-sky-900">
                                <MapPin class="w-4 h-4 text-sky-600 shrink-0" />
                                <span>Data Pelanggan &amp; Alamat Lengkap Pengiriman</span>
                            </div>
                            <a
                                v-if="formatWhatsAppUrl(detailOrder.customer?.phone_normalized)"
                                :href="formatWhatsAppUrl(detailOrder.customer?.phone_normalized) || '#'"
                                target="_blank"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold transition"
                            >
                                <Phone class="w-3 h-3" />
                                <span>Chat WA ({{ detailOrder.customer?.phone_normalized }})</span>
                            </a>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                            <div>
                                <div class="text-[11px] text-slate-500">Nama Pelanggan</div>
                                <div class="font-bold text-slate-900">{{ detailOrder.customer?.name || '-' }}</div>
                            </div>
                            <div>
                                <div class="text-[11px] text-slate-500">No. HP / WhatsApp</div>
                                <div class="font-mono font-semibold text-slate-800">{{ detailOrder.customer?.phone_normalized || '-' }}</div>
                            </div>
                        </div>

                        <div class="pt-1 border-t border-sky-200/70">
                            <div class="text-[11px] text-slate-500">Alamat Lengkap</div>
                            <div class="font-medium text-slate-900 mt-0.5 leading-relaxed">
                                {{ detailOrder.customer?.address_detail || 'Belum ada detail jalan/rumah.' }}
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 pt-1">
                            <div>
                                <div class="text-[10px] uppercase text-slate-500">Kecamatan</div>
                                <div class="font-semibold text-slate-800">{{ detailOrder.customer?.subdistrict || '-' }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] uppercase text-slate-500">Kota / Kab</div>
                                <div class="font-semibold text-slate-800">{{ detailOrder.customer?.city || '-' }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] uppercase text-slate-500">Provinsi</div>
                                <div class="font-semibold text-slate-800">{{ detailOrder.customer?.province || '-' }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] uppercase text-slate-500">Kode Pos</div>
                                <div class="font-mono font-semibold text-slate-800">{{ detailOrder.customer?.postal_code || '-' }}</div>
                            </div>
                        </div>

                        <div v-if="detailOrder.shipping_notes" class="pt-1.5 border-t border-sky-200/70">
                            <div class="text-[11px] text-slate-500">Catatan Pengiriman</div>
                            <div class="text-slate-700 italic">{{ detailOrder.shipping_notes }}</div>
                        </div>
                    </div>

                    <!-- Paket, Tim & Ekspedisi -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="rounded-xl border border-slate-200 p-3.5 space-y-2">
                            <div class="flex items-center gap-1.5 font-bold text-slate-900">
                                <Package class="w-4 h-4 text-indigo-600 shrink-0" />
                                <span>Produk &amp; Ekspedisi</span>
                            </div>
                            <div v-if="detailOrder.items && detailOrder.items.length > 0" class="space-y-1.5">
                                <div v-for="item in detailOrder.items" :key="item.id" class="flex items-center justify-between gap-2 text-slate-700">
                                    <span class="flex items-center gap-1.5 min-w-0">
                                        <ProductBrandBadges :label="item.bundle?.name || item.item_label || 'Paket Order'" display="full" size="xs" />
                                        <span class="text-[11px] font-bold text-slate-500 shrink-0">({{ formatBox(item.quantity_box) }} Box)</span>
                                    </span>
                                    <span class="font-mono font-semibold shrink-0">{{ formatCurrency(item.subtotal_revenue) }}</span>
                                </div>
                            </div>
                            <div v-else class="text-slate-600">Total Qty: <strong>{{ formatBox(detailOrder.total_box) }} Box</strong></div>

                            <div class="pt-2 border-t border-slate-100 space-y-1.5 text-[11px]">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-500">Ekspedisi &amp; Bayar:</span>
                                    <span class="inline-flex items-center gap-1.5">
                                        <span class="inline-flex items-center uppercase font-bold text-[10px] px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200/90">
                                            {{ detailOrder.courier?.code || '-' }}
                                        </span>
                                        <PaymentMethodBadge
                                            :code="detailOrder.payment_method?.code"
                                            :name="detailOrder.payment_method?.name"
                                            size="xs"
                                        />
                                    </span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-500">Nomor Resi:</span>
                                    <a
                                        v-if="detailOrder.tracking_number"
                                        :href="detailOrder.tracking_url"
                                        target="_blank"
                                        class="font-mono font-semibold text-indigo-600 hover:underline inline-flex items-center gap-1"
                                    >
                                        <span>{{ detailOrder.tracking_number }}</span>
                                        <ExternalLink class="w-3 h-3" />
                                    </a>
                                    <span v-else class="text-slate-400 italic">Belum ada resi</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-500">CS &amp; Pengiklan:</span>
                                    <span class="font-semibold text-slate-800">
                                        {{ detailOrder.cs?.name || '-' }}
                                        <template v-if="detailOrder.advertiser">
                                            / {{ detailOrder.advertiser_is_jd ? 'JD' : 'Adv' }}: {{ detailOrder.advertiser.name }}
                                        </template>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-xl border border-slate-200 p-3.5 space-y-1.5">
                            <div class="font-bold text-slate-900 mb-1">Rincian Keuangan</div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Omset Bruto:</span>
                                <span class="font-mono font-bold text-slate-900">{{ formatCurrency(detailOrder.gross_revenue) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Tagihan Dealer (COGS):</span>
                                <span class="font-mono text-slate-700">{{ formatCurrency(detailOrder.cogs_total) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Ongkos Kirim:</span>
                                <span class="font-mono text-slate-700">{{ formatCurrency(detailOrder.shipping_cost) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Fee Pembayaran (COD 3,33%):</span>
                                <span class="font-mono text-amber-700">{{ formatCurrency(detailOrder.payment_fee_amount) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Biaya Promo / Lain:</span>
                                <span class="font-mono text-slate-700">{{ formatCurrency(detailOrder.promo_other_cost) }}</span>
                            </div>
                            <div class="pt-2 border-t border-slate-100 flex justify-between font-extrabold text-sm">
                                <span class="text-slate-900">Gross Profit:</span>
                                <span class="font-mono" :class="detailOrder.gross_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                    {{ formatCurrency(detailOrder.gross_profit) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Checklist CRM -->
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="font-bold text-slate-700 mr-1">Checklist CRM:</span>
                            <span class="px-2 py-0.5 rounded font-bold" :class="detailOrder.checklist?.crm_order_at ? 'bg-blue-600 text-white' : 'bg-white text-slate-400 border border-slate-200'">O</span>
                            <span class="px-2 py-0.5 rounded font-bold" :class="detailOrder.checklist?.crm_repeat_at ? 'bg-emerald-600 text-white' : 'bg-white text-slate-400 border border-slate-200'">R</span>
                            <span class="px-2 py-0.5 rounded font-bold" :class="detailOrder.checklist?.crm_fu_at ? 'bg-amber-500 text-white' : 'bg-white text-slate-400 border border-slate-200'">F</span>
                            <span class="px-2 py-0.5 rounded font-bold" :class="detailOrder.checklist?.crm_fu_db_at ? 'bg-purple-600 text-white' : 'bg-white text-slate-400 border border-slate-200'">F-DB</span>
                        </div>
                    </div>
                </div>

                <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                    <button
                        v-if="canManageOrders"
                        type="button"
                        @click="editOrderFromDetail"
                        class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold cursor-pointer"
                    >
                        Ubah Order
                    </button>
                    <button
                        type="button"
                        @click="showDetailModal = false"
                        class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal: Catat Pencairan Dana JD (Tandai Cair / Sudah TF) -->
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
                    <button type="button" @click="showTransferModal = false" class="p-1 text-slate-400 hover:text-slate-700 rounded-lg cursor-pointer">
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <form @submit.prevent="submitMarkTransferred" class="p-5 space-y-4 text-xs">
                    <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 text-emerald-900 space-y-1">
                        <div>Target: <strong>{{ transferTargetLabel }}</strong></div>
                        <div>Nominal Profit: <strong class="font-mono text-sm">{{ formatCurrency(transferTargetAmount) }}</strong></div>
                    </div>

                    <div v-if="transferForm.errors.order_ids" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-semibold">
                        {{ transferForm.errors.order_ids }}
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
                        <button type="button" @click="showTransferModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold cursor-pointer">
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
