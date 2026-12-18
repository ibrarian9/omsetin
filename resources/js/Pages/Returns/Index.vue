<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import {
    RotateCcw,
    Plus,
    Download,
    RefreshCw,
    Search,
    Pencil,
    Trash2,
    X,
    PackageX,
    Clock,
    AlertTriangle,
    CheckCircle2,
    BookOpen,
    Table2,
    BarChart3,
    ExternalLink,
    SlidersHorizontal,
    Upload,
} from 'lucide-vue-next';
import ActionMenuDropdown from '@/Components/ActionMenuDropdown.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import ReturnAiImportModal from '@/Components/Returns/ReturnAiImportModal.vue';
import { useEscapeKey } from '@/composables/useEscapeKey';
import { formatDate } from '@/utils/date';
import { formatBox } from '@/utils/number';
import { formatFullCurrency } from '@/utils/chart';

const props = defineProps<{
    returns: any;
    summary: {
        total_cases: number;
        total_box: number;
        total_whole_boxes: number;
        total_sachets: number;
        total_shipping_cost: number;
        total_return_shipping_cost: number;
        total_profit_loss: number;
        avg_days_to_return: number;
        pending_count: number;
        completed_count: number;
        top_reason: string;
        top_reason_count: number;
        top_pic_name: string;
        top_pic_box: number;
    };
    recap: {
        months: Record<number, string>;
        by_pic_box: any[];
        by_pic_box_totals: { months: Record<number, number>; total: number };
        by_pic_loss: any[];
        by_pic_loss_totals: { months: Record<number, number>; total: number };
        by_product: any[];
        by_product_totals: { months: Record<number, number>; total: number };
        by_division: any[];
        by_division_totals: { months: Record<number, number>; total: number };
        by_status: Array<{ key: string; label: string; count: number; total_box: number; profit_loss: number }>;
        by_reason: Array<{ reason: string; count: number; total_box: number; profit_loss: number }>;
    };
    unsyncedReturnOrdersCount: number;
    availableYears: number[];
    teams: Array<{ id: number; code: string; name: string }>;
    defaultTeamId: number | null;
    teamMembers: Array<{ id: number; team_id: number; name: string; division: string }>;
    aiConfig?: {
        default_model: string;
        curated_models: Array<{ id: string; label: string }>;
    };
    options: {
        statuses: Array<{ key: string; label: string }>;
        reasons: string[];
        divisions: string[];
        products: string[];
        pics: string[];
    };
    filters: {
        year: number;
        month: string;
        status: string;
        division: string;
        pic: string;
        product: string;
        reason: string;
        search: string;
        per_page: number;
    };
    permissions: {
        can_create: boolean;
        can_manage: boolean;
        can_delete: boolean;
    };
}>();

const activeTab = ref<'list' | 'recap' | 'guide'>('list');
const recapPicMetric = ref<'box' | 'loss'>('box');
const showAiModal = ref(false);
const showMobileFilters = ref(false);

const year = ref<number>(props.filters.year);
const month = ref<string>(props.filters.month || 'all');
const status = ref<string>(props.filters.status || '');
const division = ref<string>(props.filters.division || '');
const pic = ref<string>(props.filters.pic || '');
const product = ref<string>(props.filters.product || '');
const reason = ref<string>(props.filters.reason || '');
const search = ref<string>(props.filters.search || '');
const perPage = ref<number>(Number(props.filters.per_page || 25));

watch(
    () => props.filters,
    (next) => {
        if (!next) return;
        year.value = next.year;
        month.value = next.month || 'all';
        status.value = next.status || '';
        division.value = next.division || '';
        pic.value = next.pic || '';
        product.value = next.product || '';
        reason.value = next.reason || '';
        search.value = next.search || '';
        perPage.value = Number(next.per_page || 25);
    },
    { deep: true }
);

const monthNumbers = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
const shortMonths: Record<number, string> = {
    1: 'Jan', 2: 'Feb', 3: 'Mar', 4: 'Apr', 5: 'Mei', 6: 'Jun',
    7: 'Jul', 8: 'Agu', 9: 'Sep', 10: 'Okt', 11: 'Nov', 12: 'Des',
};

const hasActiveFilters = computed(() =>
    month.value !== 'all'
    || status.value !== ''
    || division.value !== ''
    || pic.value !== ''
    || product.value !== ''
    || reason.value !== ''
    || search.value.trim() !== ''
);

function buildFilterParams() {
    return {
        year: year.value,
        month: month.value !== 'all' ? month.value : undefined,
        status: status.value || undefined,
        division: division.value || undefined,
        pic: pic.value || undefined,
        product: product.value || undefined,
        reason: reason.value || undefined,
        search: search.value.trim() || undefined,
        per_page: perPage.value,
    };
}

function applyFilters() {
    router.get(route('returns.index'), buildFilterParams(), {
        preserveState: true,
        preserveScroll: true,
    });
}

function resetFilters() {
    month.value = 'all';
    status.value = '';
    division.value = '';
    pic.value = '';
    product.value = '';
    reason.value = '';
    search.value = '';
    applyFilters();
}

function filterByStatusFromRecap(statusKey: string) {
    status.value = statusKey;
    activeTab.value = 'list';
    applyFilters();
}

function handlePerPageChange(nextPerPage: number) {
    perPage.value = nextPerPage;
    applyFilters();
}

const exportUrl = computed(() => {
    const params = new URLSearchParams();
    params.set('year', String(year.value));
    if (month.value !== 'all') params.set('month', month.value);
    if (status.value) params.set('status', status.value);
    if (division.value) params.set('division', division.value);
    if (pic.value) params.set('pic', pic.value);
    if (product.value) params.set('product', product.value);
    if (reason.value) params.set('reason', reason.value);
    if (search.value.trim()) params.set('search', search.value.trim());
    return `${route('returns.export')}?${params.toString()}`;
});

// Status & Reason badge styles
function statusBadgeClass(key: string): string {
    switch (key) {
        case 'selesai':
            return 'bg-emerald-50 text-emerald-800 border-emerald-200';
        case 'dikirim_ulang_customer':
            return 'bg-teal-50 text-teal-800 border-teal-200';
        case 'sampai_gudang_jakarta':
            return 'bg-sky-50 text-sky-800 border-sky-200';
        case 'dikirim_rumah_raden':
        case 'dikirim_rumah_aziz':
            return 'bg-indigo-50 text-indigo-800 border-indigo-200';
        case 'perjalanan_gudang_jakarta':
            return 'bg-blue-50 text-blue-800 border-blue-200';
        case 'proses_dikembalikan':
            return 'bg-amber-50 text-amber-800 border-amber-200';
        default:
            return 'bg-rose-50 text-rose-800 border-rose-200';
    }
}

function reasonBadgeClass(val: string): string {
    const lower = (val || '').toLowerCase();
    if (lower.includes('cod') || lower.includes('tolak')) {
        return 'bg-rose-50 text-rose-800 ring-rose-600/20';
    }
    if (lower.includes('alamat') || lower.includes('nomor')) {
        return 'bg-amber-50 text-amber-800 ring-amber-600/20';
    }
    if (lower.includes('rusak') || lower.includes('salah')) {
        return 'bg-purple-50 text-purple-800 ring-purple-600/20';
    }
    return 'bg-slate-100 text-slate-700 ring-slate-500/20';
}

// Inline quick status change
const updatingStatusId = ref<number | null>(null);
function handleInlineStatusChange(row: any, nextStatus: string) {
    if (!nextStatus || nextStatus === row.return_status) return;
    updatingStatusId.value = row.id;
    router.patch(route('returns.update-status', row.id), {
        return_status: nextStatus,
    }, {
        preserveScroll: true,
        onFinish: () => {
            updatingStatusId.value = null;
        },
    });
}

// Sync from Return Orders
const syncBusy = ref(false);
function syncFromOrders() {
    if (syncBusy.value) return;
    syncBusy.value = true;
    router.post(route('returns.sync-orders'), {}, {
        preserveScroll: true,
        onFinish: () => {
            syncBusy.value = false;
        },
    });
}

// Create / Edit Modal
const showFormModal = ref(false);
const editingRow = ref<any | null>(null);
const returnShippingManuallyEdited = ref(false);

useEscapeKey(() => {
    if (showFormModal.value && !form.processing) {
        showFormModal.value = false;
    }
});

const todayStr = new Date().toISOString().slice(0, 10);

const form = useForm({
    team_id: props.defaultTeamId ?? (props.teams[0]?.id ?? null),
    order_ref: '',
    tracking_number: '',
    order_date: '',
    return_reported_date: todayStr,
    customer_name: '',
    product_label: 'DVN',
    whole_boxes: 1,
    sachets: 0,
    pic_user_id: null as number | null,
    pic_name: '',
    division: 'Advertiser',
    closing_type: 'O',
    shipping_cost: 0,
    return_shipping_cost: 0,
    return_reason: 'Customer tolak/batal',
    return_status: 'proses_dikembalikan',
    notes: '',
});

const previewTotalBox = computed(() =>
    Number((Math.max(0, Number(form.whole_boxes || 0)) + Math.max(0, Number(form.sachets || 0)) / 10).toFixed(2))
);
const previewProfitLoss = computed(() =>
    Math.max(0, Number(form.shipping_cost || 0)) + Math.max(0, Number(form.return_shipping_cost || 0))
);
const previewDays = computed(() => {
    if (!form.order_date || !form.return_reported_date) return null;
    const d1 = new Date(`${form.order_date}T00:00:00`);
    const d2 = new Date(`${form.return_reported_date}T00:00:00`);
    const diff = Math.round((d2.getTime() - d1.getTime()) / (1000 * 60 * 60 * 24));
    return diff >= 0 ? diff : 0;
});

watch(
    () => form.shipping_cost,
    (val) => {
        if (!editingRow.value && !returnShippingManuallyEdited.value) {
            form.return_shipping_cost = Number(val || 0);
        }
    }
);

function openCreateModal() {
    editingRow.value = null;
    returnShippingManuallyEdited.value = false;
    form.reset();
    form.team_id = props.defaultTeamId ?? (props.teams[0]?.id ?? null);
    form.return_reported_date = todayStr;
    form.product_label = 'DVN';
    form.whole_boxes = 1;
    form.sachets = 0;
    form.division = 'Advertiser';
    form.closing_type = 'O';
    form.return_reason = 'Customer tolak/batal';
    form.return_status = 'proses_dikembalikan';
    form.clearErrors();
    showFormModal.value = true;
}

function openEditModal(row: any) {
    editingRow.value = row;
    returnShippingManuallyEdited.value = true;
    form.team_id = row.team_id;
    form.order_ref = row.order_ref || '';
    form.tracking_number = row.tracking_number || '';
    form.order_date = row.order_date ? String(row.order_date).slice(0, 10) : '';
    form.return_reported_date = row.return_reported_date ? String(row.return_reported_date).slice(0, 10) : todayStr;
    form.customer_name = row.customer_name || '';
    form.product_label = row.product_label || 'DVN';
    form.whole_boxes = Number(row.whole_boxes || 0);
    form.sachets = Number(row.sachets || 0);
    form.pic_user_id = row.pic_user_id ?? null;
    form.pic_name = row.pic_name || '';
    form.division = row.division || 'Advertiser';
    form.closing_type = row.closing_type || 'O';
    form.shipping_cost = Number(row.shipping_cost || 0);
    form.return_shipping_cost = Number(row.return_shipping_cost || 0);
    form.return_reason = row.return_reason || 'Lainnya';
    form.return_status = row.return_status || 'belum_diproses';
    form.notes = row.notes || '';
    form.clearErrors();
    showFormModal.value = true;
}

function handleSelectTeamMember(memberIdStr: string) {
    if (!memberIdStr) {
        form.pic_user_id = null;
        return;
    }
    const id = Number(memberIdStr);
    const member = props.teamMembers.find((m) => m.id === id);
    if (member) {
        form.pic_user_id = member.id;
        form.pic_name = member.name;
        form.division = member.division;
    }
}

function submitForm() {
    if (editingRow.value) {
        form.patch(route('returns.update', editingRow.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                showFormModal.value = false;
            },
        });
    } else {
        form.post(route('returns.store'), {
            preserveScroll: true,
            onSuccess: () => {
                showFormModal.value = false;
            },
        });
    }
}

// Delete confirm
const deleteTarget = ref<any | null>(null);
const deleteBusy = ref(false);
function confirmDelete() {
    if (!deleteTarget.value || deleteBusy.value) return;
    deleteBusy.value = true;
    router.delete(route('returns.destroy', deleteTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            deleteTarget.value = null;
        },
        onFinish: () => {
            deleteBusy.value = false;
        },
    });
}

const maxReasonCount = computed(() =>
    Math.max(1, ...props.recap.by_reason.map((r) => r.count))
);

function formatCompactMoney(val: number): string {
    if (!val) return '-';
    if (val >= 1000000) return `${(val / 1000000).toFixed(1).replace('.0', '')} jt`;
    if (val >= 1000) return `${Math.round(val / 1000)} rb`;
    return String(val);
}
</script>

<template>
    <Head title="Tracker Return Paket" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        Tracker Return Paket
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Pantau posisi fisik paket return, jumlah box dan sachet, kerugian ongkir balik, serta rekap bulanan per PIC dan produk.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 self-start lg:self-auto">
                    <ActionMenuDropdown
                        label="Opsi Lain"
                        :badge-count="permissions.can_create ? unsyncedReturnOrdersCount : 0"
                    >
                        <template #default="{ close }">
                            <button
                                v-if="permissions.can_create"
                                type="button"
                                @click="close(); syncFromOrders()"
                                :disabled="syncBusy"
                                role="menuitem"
                                class="w-full min-h-[40px] flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-xs font-semibold text-slate-700 hover:bg-amber-50 hover:text-amber-900 transition cursor-pointer disabled:opacity-60"
                            >
                                <span class="inline-flex items-center gap-2">
                                    <RefreshCw class="w-3.5 h-3.5 text-amber-600" :class="{ 'animate-spin': syncBusy }" aria-hidden="true" />
                                    <span>Tarik Order Return</span>
                                </span>
                                <span
                                    v-if="unsyncedReturnOrdersCount > 0"
                                    class="px-1.5 py-0.5 rounded-full bg-amber-600 text-white text-[10px] font-mono"
                                >{{ unsyncedReturnOrdersCount }}</span>
                            </button>

                            <a
                                :href="exportUrl"
                                @click="close()"
                                role="menuitem"
                                class="w-full min-h-[40px] flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-semibold text-slate-700 hover:bg-slate-100 transition"
                            >
                                <Download class="w-3.5 h-3.5 text-slate-600" aria-hidden="true" />
                                <span>Ekspor CSV</span>
                            </a>
                        </template>
                    </ActionMenuDropdown>

                    <button
                        v-if="permissions.can_create"
                        type="button"
                        @click="showAiModal = true"
                        class="min-h-[44px] sm:min-h-[38px] inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 px-3.5 py-2 text-xs font-bold shadow-2xs transition cursor-pointer"
                    >
                        <Upload class="w-4 h-4 text-indigo-600" aria-hidden="true" />
                        <span>Upload / AI Return</span>
                    </button>

                    <button
                        v-if="permissions.can_create"
                        type="button"
                        @click="openCreateModal"
                        class="min-h-[44px] sm:min-h-[38px] inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 text-xs font-bold shadow-xs transition cursor-pointer"
                    >
                        <Plus class="w-4 h-4" aria-hidden="true" />
                        <span>Catat Return</span>
                    </button>
                </div>
            </div>
        </template>

        <div class="space-y-5">
            <!-- 1. KPI Summary Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="om-kpi-card">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total Box Return</span>
                        <div class="p-2 rounded-xl bg-rose-50 text-rose-600">
                            <PackageX class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-2xl font-black text-slate-900 font-mono tabular-nums">
                        {{ formatBox(summary.total_box) }} <span class="text-sm font-bold text-slate-500">Box</span>
                    </div>
                    <div class="text-xs text-slate-500 mt-1">
                        {{ summary.total_cases }} kasus
                        <span v-if="summary.total_sachets > 0"> • termasuk {{ summary.total_sachets }} sachet</span>
                    </div>
                </div>

                <div class="om-kpi-card">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Kerugian Profit</span>
                        <div class="p-2 rounded-xl bg-amber-50 text-amber-600">
                            <AlertTriangle class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-2xl font-black text-rose-600 font-mono tabular-nums">
                        {{ formatFullCurrency(summary.total_profit_loss) }}
                    </div>
                    <div class="text-xs text-slate-500 mt-1">
                        Kirim {{ formatFullCurrency(summary.total_shipping_cost) }} + Balik {{ formatFullCurrency(summary.total_return_shipping_cost) }}
                    </div>
                </div>

                <div class="om-kpi-card">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Rata-rata Waktu Return</span>
                        <div class="p-2 rounded-xl bg-indigo-50 text-indigo-600">
                            <Clock class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-2xl font-black text-slate-900 font-mono tabular-nums">
                        {{ summary.avg_days_to_return }} <span class="text-sm font-bold text-slate-500">Hari</span>
                    </div>
                    <div class="text-xs text-slate-500 mt-1">
                        Alasan terbanyak: <span class="font-semibold text-slate-700">{{ summary.top_reason }}</span>
                    </div>
                </div>

                <div class="om-kpi-card">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Paket Belum Selesai</span>
                        <div class="p-2 rounded-xl bg-emerald-50 text-emerald-600">
                            <CheckCircle2 class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 text-2xl font-black text-amber-600 font-mono tabular-nums">
                        {{ summary.pending_count }} <span class="text-sm font-bold text-slate-500">Paket</span>
                    </div>
                    <div class="text-xs text-slate-500 mt-1">
                        {{ summary.completed_count }} paket sudah berstatus Selesai
                    </div>
                </div>
            </div>

            <!-- 2. Tabs Navigation + Year Switcher -->
            <div class="om-panel p-3 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        @click="activeTab = 'list'"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                        :class="activeTab === 'list' ? 'bg-slate-900 text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-100'"
                    >
                        <Table2 class="w-4 h-4" />
                        <span>Data Return ({{ returns.total || 0 }})</span>
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'recap'"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                        :class="activeTab === 'recap' ? 'bg-slate-900 text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-100'"
                    >
                        <BarChart3 class="w-4 h-4" />
                        <span>Rekap Bulanan {{ year }}</span>
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'guide'"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                        :class="activeTab === 'guide' ? 'bg-slate-900 text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-100'"
                    >
                        <BookOpen class="w-4 h-4" />
                        <span>Panduan SOP</span>
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <label for="return-year" class="text-xs font-semibold text-slate-500">Tahun Rekap:</label>
                    <select
                        id="return-year"
                        v-model="year"
                        @change="applyFilters"
                        class="text-xs font-bold rounded-xl border-slate-300 py-1.5 px-3 bg-white shadow-2xs"
                    >
                        <option v-for="y in availableYears" :key="y" :value="y">{{ y }}</option>
                    </select>
                </div>
            </div>

            <!-- TAB 1: DATA RETURN LIST -->
            <template v-if="activeTab === 'list'">
                <div class="om-panel p-4 space-y-3">
                    <div class="flex items-center gap-2 md:hidden">
                        <div class="relative flex-1">
                            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                v-model="search"
                                type="text"
                                placeholder="Cari customer, resi, Order ID, PIC..."
                                @keyup.enter="applyFilters"
                                class="w-full min-h-[44px] pl-9 pr-3 py-2 text-xs rounded-xl border-slate-300 bg-white"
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

                    <div :class="showMobileFilters ? 'block space-y-2.5' : 'hidden md:block space-y-2.5'">
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
                            <div class="hidden md:block relative lg:col-span-2">
                                <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    v-model="search"
                                    type="text"
                                    placeholder="Cari customer, resi, Order ID, atau PIC..."
                                    @keyup.enter="applyFilters"
                                    class="w-full pl-9 pr-3 py-2 text-xs rounded-xl border-slate-300 bg-white"
                                />
                            </div>

                            <select v-model="month" @change="applyFilters" class="min-h-[42px] md:min-h-0 text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-medium">
                                <option value="all">Semua Bulan</option>
                                <option v-for="m in monthNumbers" :key="m" :value="String(m)">{{ recap.months[m] }}</option>
                            </select>

                            <select v-model="status" @change="applyFilters" class="min-h-[42px] md:min-h-0 text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-medium">
                                <option value="">Semua Status Posisi</option>
                                <option v-for="st in options.statuses" :key="st.key" :value="st.key">{{ st.label }}</option>
                            </select>

                            <select v-model="pic" @change="applyFilters" class="min-h-[42px] md:min-h-0 text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-medium">
                                <option value="">Semua PIC</option>
                                <option v-for="p in options.pics" :key="p" :value="p">{{ p }}</option>
                            </select>

                            <select v-model="division" @change="applyFilters" class="min-h-[42px] md:min-h-0 text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-medium">
                                <option value="">Semua Divisi</option>
                                <option v-for="d in options.divisions" :key="d" :value="d">{{ d }}</option>
                            </select>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
                                <select v-model="product" @change="applyFilters" class="min-h-[42px] md:min-h-0 flex-1 sm:flex-initial text-xs rounded-xl border-slate-300 py-1.5 px-3 bg-white font-medium">
                                    <option value="">Semua Produk</option>
                                    <option v-for="pr in options.products" :key="pr" :value="pr">{{ pr }}</option>
                                </select>

                                <select v-model="reason" @change="applyFilters" class="min-h-[42px] md:min-h-0 flex-1 sm:flex-initial text-xs rounded-xl border-slate-300 py-1.5 px-3 bg-white font-medium">
                                    <option value="">Semua Alasan Return</option>
                                    <option v-for="rs in options.reasons" :key="rs" :value="rs">{{ rs }}</option>
                                </select>
                            </div>

                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="applyFilters"
                                    class="min-h-[40px] md:min-h-0 text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 px-3 py-1.5 rounded-xl transition cursor-pointer"
                                >
                                    Cari
                                </button>
                                <button
                                    v-if="hasActiveFilters"
                                    type="button"
                                    @click="resetFilters"
                                    class="min-h-[40px] md:min-h-0 inline-flex items-center gap-1 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 px-3 py-1.5 rounded-xl transition cursor-pointer"
                                >
                                    <RotateCcw class="w-3.5 h-3.5" />
                                    <span>Reset</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="om-panel">
                    <!-- Mobile Card List -->
                    <div class="md:hidden divide-y divide-slate-200">
                        <div v-for="row in returns.data" :key="`mob-${row.id}`" class="p-4 space-y-2.5 bg-white">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-extrabold text-sm text-slate-900 truncate">{{ row.customer_name }}</div>
                                    <div class="text-[11px] font-mono text-slate-500 mt-0.5">
                                        {{ row.tracking_number || row.order_ref || '-' }}
                                        <span v-if="row.days_to_return !== null && row.days_to_return !== undefined" class="ml-1.5 px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">{{ row.days_to_return }} hr</span>
                                    </div>
                                </div>
                                <span
                                    :class="reasonBadgeClass(row.return_reason)"
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold ring-1 ring-inset shrink-0"
                                >
                                    {{ row.return_reason }}
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs bg-slate-50 rounded-xl px-3 py-2 border border-slate-200/80">
                                <div>
                                    <span class="font-bold text-slate-800">{{ row.product_label }}</span>
                                    <span class="text-indigo-700 font-bold ml-1.5">{{ formatBox(row.total_box) }} Box</span>
                                </div>
                                <div class="font-mono font-extrabold text-rose-600">
                                    {{ formatFullCurrency(row.profit_loss) }}
                                </div>
                            </div>

                            <div class="flex items-center justify-between text-[11px] text-slate-500">
                                <span>Lapor: <strong class="text-slate-800">{{ formatDate(row.return_reported_date) }}</strong></span>
                                <span>PIC: <strong class="text-slate-800">{{ row.pic_name }}</strong> ({{ row.closing_type }})</span>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <select
                                    :value="row.return_status"
                                    :disabled="updatingStatusId === row.id"
                                    @change="handleInlineStatusChange(row, ($event.target as HTMLSelectElement).value)"
                                    :class="statusBadgeClass(row.return_status)"
                                    class="flex-1 min-h-[44px] text-xs font-bold rounded-xl border py-2 pl-3 pr-7 cursor-pointer transition disabled:opacity-60"
                                    aria-label="Ubah posisi paket return"
                                >
                                    <option v-for="st in options.statuses" :key="st.key" :value="st.key">
                                        {{ st.label }}
                                    </option>
                                </select>
                                <button
                                    type="button"
                                    @click="openEditModal(row)"
                                    class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-indigo-600 hover:bg-indigo-50 cursor-pointer"
                                    aria-label="Ubah catatan return"
                                >
                                    <Pencil class="w-4 h-4" />
                                </button>
                                <button
                                    v-if="permissions.can_delete"
                                    type="button"
                                    @click="deleteTarget = row"
                                    class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl border border-rose-200 bg-rose-50 text-rose-600 hover:bg-rose-100 cursor-pointer"
                                    aria-label="Hapus catatan return"
                                >
                                    <Trash2 class="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        <div v-if="!returns.data || returns.data.length === 0" class="text-center py-10 text-xs text-slate-400">
                            Belum ada data paket return untuk filter ini.
                        </div>
                    </div>

                    <div class="hidden md:block overflow-x-auto">
                        <table class="om-table">
                            <thead>
                                <tr>
                                    <th class="px-4 py-3.5">Tgl Return &amp; Order</th>
                                    <th class="px-4 py-3.5">Customer &amp; Resi</th>
                                    <th class="px-4 py-3.5">Produk &amp; Box</th>
                                    <th class="px-4 py-3.5">PIC &amp; Divisi</th>
                                    <th class="px-4 py-3.5 text-right">Kerugian Profit</th>
                                    <th class="px-4 py-3.5">Alasan Return</th>
                                    <th class="px-4 py-3.5">Posisi Paket Saat Ini</th>
                                    <th class="px-4 py-3.5 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in returns.data" :key="row.id">
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <div class="font-bold text-slate-900">{{ formatDate(row.return_reported_date) }}</div>
                                        <div class="text-xs text-slate-500 mt-0.5 flex items-center gap-1.5">
                                            <span v-if="row.order_date">Order {{ formatDate(row.order_date) }}</span>
                                            <span
                                                v-if="row.days_to_return !== null && row.days_to_return !== undefined"
                                                class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold text-[11px]"
                                            >{{ row.days_to_return }} hari</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <div class="font-bold text-slate-900">{{ row.customer_name }}</div>
                                        <div class="text-xs font-mono text-slate-600 mt-0.5">{{ row.tracking_number || '-' }}</div>
                                        <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                            <span v-if="row.order_ref" class="text-[11px] font-mono text-slate-400">{{ row.order_ref }}</span>
                                            <Link
                                                v-if="row.order_id"
                                                :href="route('orders.show', row.order_id)"
                                                class="inline-flex items-center gap-0.5 text-[11px] font-semibold text-indigo-600 hover:text-indigo-800"
                                            >
                                                <span>Lihat Order</span>
                                                <ExternalLink class="w-3 h-3" />
                                            </Link>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <div class="font-semibold text-slate-900">{{ row.product_label }}</div>
                                        <div class="text-xs text-indigo-700 font-bold mt-0.5">
                                            {{ formatBox(row.total_box) }} Box
                                            <span v-if="Number(row.sachets) > 0" class="text-slate-500 font-medium">
                                                ({{ Number(row.whole_boxes) }} utuh, {{ row.sachets }} sachet)
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <div class="font-semibold text-slate-900">{{ row.pic_name }}</div>
                                        <div class="flex items-center gap-1.5 mt-0.5">
                                            <span class="text-xs text-slate-500">{{ row.division }}</span>
                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[11px]">{{ row.closing_type }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5 text-right whitespace-nowrap font-mono">
                                        <div class="font-extrabold text-rose-600">{{ formatFullCurrency(row.profit_loss) }}</div>
                                        <div class="text-[11px] text-slate-500 font-sans mt-0.5">
                                            Kirim {{ formatFullCurrency(row.shipping_cost) }} + Balik {{ formatFullCurrency(row.return_shipping_cost) }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <span
                                            :class="reasonBadgeClass(row.return_reason)"
                                            class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold ring-1 ring-inset"
                                        >
                                            {{ row.return_reason }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <select
                                            :value="row.return_status"
                                            :disabled="updatingStatusId === row.id"
                                            @change="handleInlineStatusChange(row, ($event.target as HTMLSelectElement).value)"
                                            :class="statusBadgeClass(row.return_status)"
                                            class="text-xs font-bold rounded-xl border py-1.5 pl-2.5 pr-7 cursor-pointer transition disabled:opacity-60"
                                            aria-label="Ubah posisi paket return"
                                        >
                                            <option v-for="st in options.statuses" :key="st.key" :value="st.key">
                                                {{ st.label }}
                                            </option>
                                        </select>
                                    </td>
                                    <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1">
                                            <button
                                                type="button"
                                                @click="openEditModal(row)"
                                                class="p-1.5 rounded-lg text-slate-500 hover:text-indigo-600 hover:bg-indigo-50 transition cursor-pointer"
                                                title="Ubah catatan return"
                                            >
                                                <Pencil class="w-4 h-4" />
                                            </button>
                                            <button
                                                v-if="permissions.can_delete"
                                                type="button"
                                                @click="deleteTarget = row"
                                                class="p-1.5 rounded-lg text-slate-500 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer"
                                                title="Hapus catatan return"
                                            >
                                                <Trash2 class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="!returns.data || returns.data.length === 0">
                                    <td colspan="8" class="text-center py-12 text-slate-400">
                                        Belum ada data paket return untuk filter ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <TablePaginationBar
                        mode="server"
                        :from="returns.from"
                        :to="returns.to"
                        :total="returns.total || 0"
                        :per-page="perPage"
                        :links="returns.links || []"
                        item-label="paket return"
                        @update:per-page="handlePerPageChange"
                    />
                </div>
            </template>

            <!-- TAB 2: REKAP BULANAN (PIC, PRODUK, DIVISI, STATUS, ALASAN) -->
            <template v-else-if="activeTab === 'recap'">
                <!-- Posisi Paket (8 Status) & Alasan Return -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                    <div class="om-panel p-5 space-y-3">
                        <div class="flex items-center justify-between pb-2 border-b border-slate-200">
                            <h3 class="text-sm font-extrabold text-slate-900">Posisi Paket Saat Ini (Tahun {{ year }})</h3>
                            <span class="text-xs text-slate-500">Klik kartu untuk lihat daftar</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <button
                                v-for="st in recap.by_status"
                                :key="st.key"
                                type="button"
                                @click="filterByStatusFromRecap(st.key)"
                                class="flex items-center justify-between p-3 rounded-xl border text-left transition hover:shadow-2xs cursor-pointer"
                                :class="st.count > 0 ? statusBadgeClass(st.key) : 'bg-slate-50/80 border-slate-200 text-slate-500'"
                            >
                                <div class="min-w-0 pr-2">
                                    <div class="text-xs font-bold leading-snug">{{ st.label }}</div>
                                    <div v-if="st.count > 0" class="text-[11px] opacity-80 mt-0.5">
                                        {{ formatBox(st.total_box) }} Box • {{ formatFullCurrency(st.profit_loss) }}
                                    </div>
                                </div>
                                <span class="text-lg font-black font-mono tabular-nums shrink-0">{{ st.count }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="om-panel p-5 space-y-3">
                        <div class="flex items-center justify-between pb-2 border-b border-slate-200">
                            <h3 class="text-sm font-extrabold text-slate-900">Penyebab Return Tertinggi</h3>
                            <span class="text-xs text-slate-500">Berdasarkan jumlah kasus</span>
                        </div>
                        <div v-if="recap.by_reason.length" class="space-y-3">
                            <div v-for="rs in recap.by_reason" :key="rs.reason" class="space-y-1">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-bold text-slate-800">{{ rs.reason }}</span>
                                    <span class="font-mono text-slate-600">
                                        <strong class="text-slate-900">{{ rs.count }} kasus</strong> • {{ formatBox(rs.total_box) }} Box • {{ formatFullCurrency(rs.profit_loss) }}
                                    </span>
                                </div>
                                <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                                    <div
                                        class="h-full rounded-full bg-rose-500"
                                        :style="{ width: `${Math.max(6, Math.round((rs.count / maxReasonCount) * 100))}%` }"
                                    ></div>
                                </div>
                            </div>
                        </div>
                        <div v-else class="py-10 text-center text-xs text-slate-400">
                            Belum ada data return pada tahun {{ year }}.
                        </div>
                    </div>
                </div>

                <!-- Rekap Per PIC (Box & Kerugian Profit) -->
                <div class="om-panel">
                    <div class="om-panel-header border-l-4 border-l-indigo-600">
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">
                                Rekap Return per PIC ({{ year }})
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Bandingkan jumlah box return maupun total kerugian ongkir balik tiap penjual per bulan.
                            </p>
                        </div>
                        <div class="inline-flex rounded-xl bg-slate-100 p-1">
                            <button
                                type="button"
                                @click="recapPicMetric = 'box'"
                                class="px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="recapPicMetric === 'box' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600'"
                            >
                                Jumlah Box
                            </button>
                            <button
                                type="button"
                                @click="recapPicMetric = 'loss'"
                                class="px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="recapPicMetric === 'loss' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600'"
                            >
                                Kerugian Profit (Rp)
                            </button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="om-table text-xs">
                            <thead>
                                <tr>
                                    <th class="px-3 py-3">PIC</th>
                                    <th class="px-3 py-3">Divisi</th>
                                    <th v-for="m in monthNumbers" :key="m" class="px-2 py-3 text-right">{{ shortMonths[m] }}</th>
                                    <th class="px-3 py-3 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody v-if="recapPicMetric === 'box'">
                                <tr v-for="row in recap.by_pic_box" :key="row.pic_name">
                                    <td class="px-3 py-2.5 font-bold text-slate-900 whitespace-nowrap">{{ row.pic_name }}</td>
                                    <td class="px-3 py-2.5 text-slate-500 whitespace-nowrap">{{ row.division }}</td>
                                    <td v-for="m in monthNumbers" :key="m" class="px-2 py-2.5 text-right font-mono tabular-nums" :class="row.months[m] > 0 ? 'font-bold text-slate-900' : 'text-slate-300'">
                                        {{ row.months[m] > 0 ? formatBox(row.months[m]) : '-' }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono font-black text-rose-600 tabular-nums">{{ formatBox(row.total) }}</td>
                                </tr>
                                <tr v-if="recap.by_pic_box.length" class="bg-slate-50 font-black">
                                    <td colspan="2" class="px-3 py-2.5 text-slate-900">TOTAL BOX</td>
                                    <td v-for="m in monthNumbers" :key="m" class="px-2 py-2.5 text-right font-mono tabular-nums text-slate-800">
                                        {{ recap.by_pic_box_totals.months[m] > 0 ? formatBox(recap.by_pic_box_totals.months[m]) : '-' }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono text-rose-700 tabular-nums">{{ formatBox(recap.by_pic_box_totals.total) }}</td>
                                </tr>
                            </tbody>
                            <tbody v-else>
                                <tr v-for="row in recap.by_pic_loss" :key="row.pic_name">
                                    <td class="px-3 py-2.5 font-bold text-slate-900 whitespace-nowrap">{{ row.pic_name }}</td>
                                    <td class="px-3 py-2.5 text-slate-500 whitespace-nowrap">{{ row.division }}</td>
                                    <td v-for="m in monthNumbers" :key="m" class="px-2 py-2.5 text-right font-mono tabular-nums whitespace-nowrap" :class="row.months[m] > 0 ? 'font-bold text-slate-900' : 'text-slate-300'">
                                        {{ formatCompactMoney(row.months[m]) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono font-black text-rose-600 tabular-nums whitespace-nowrap">{{ formatFullCurrency(row.total) }}</td>
                                </tr>
                                <tr v-if="recap.by_pic_loss.length" class="bg-slate-50 font-black">
                                    <td colspan="2" class="px-3 py-2.5 text-slate-900">TOTAL KERUGIAN</td>
                                    <td v-for="m in monthNumbers" :key="m" class="px-2 py-2.5 text-right font-mono tabular-nums whitespace-nowrap text-slate-800">
                                        {{ formatCompactMoney(recap.by_pic_loss_totals.months[m]) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono text-rose-700 tabular-nums whitespace-nowrap">{{ formatFullCurrency(recap.by_pic_loss_totals.total) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Rekap Per Produk & Per Divisi -->
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
                    <div class="om-panel">
                        <div class="om-panel-header border-l-4 border-l-amber-500">
                            <div>
                                <h3 class="text-sm font-extrabold text-slate-900">Return per Produk ({{ year }})</h3>
                                <p class="text-xs text-slate-500 mt-0.5">Paket bundling dihitung pada tiap komponen produknya.</p>
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="om-table text-xs">
                                <thead>
                                    <tr>
                                        <th class="px-3 py-3">Produk</th>
                                        <th v-for="m in monthNumbers" :key="m" class="px-1.5 py-3 text-right">{{ shortMonths[m] }}</th>
                                        <th class="px-3 py-3 text-right">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in recap.by_product" :key="row.product">
                                        <td class="px-3 py-2.5 font-bold text-slate-900 whitespace-nowrap">{{ row.product }}</td>
                                        <td v-for="m in monthNumbers" :key="m" class="px-1.5 py-2.5 text-right font-mono tabular-nums" :class="row.months[m] > 0 ? 'font-bold text-slate-900' : 'text-slate-300'">
                                            {{ row.months[m] > 0 ? formatBox(row.months[m]) : '-' }}
                                        </td>
                                        <td class="px-3 py-2.5 text-right font-mono font-black text-amber-700 tabular-nums">{{ formatBox(row.total) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="om-panel">
                        <div class="om-panel-header border-l-4 border-l-emerald-500">
                            <div>
                                <h3 class="text-sm font-extrabold text-slate-900">Return per Divisi ({{ year }})</h3>
                                <p class="text-xs text-slate-500 mt-0.5">Distribusi box return antara Advertiser, CS, dan Junior Dealer.</p>
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="om-table text-xs">
                                <thead>
                                    <tr>
                                        <th class="px-3 py-3">Divisi</th>
                                        <th v-for="m in monthNumbers" :key="m" class="px-1.5 py-3 text-right">{{ shortMonths[m] }}</th>
                                        <th class="px-3 py-3 text-right">Total Box</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in recap.by_division" :key="row.division">
                                        <td class="px-3 py-2.5 font-bold text-slate-900 whitespace-nowrap">{{ row.division }}</td>
                                        <td v-for="m in monthNumbers" :key="m" class="px-1.5 py-2.5 text-right font-mono tabular-nums" :class="row.months[m] > 0 ? 'font-bold text-slate-900' : 'text-slate-300'">
                                            {{ row.months[m] > 0 ? formatBox(row.months[m]) : '-' }}
                                        </td>
                                        <td class="px-3 py-2.5 text-right font-mono font-black text-slate-900 tabular-nums">{{ formatBox(row.total) }}</td>
                                    </tr>
                                    <tr class="bg-slate-50 font-black">
                                        <td class="px-3 py-2.5 text-slate-900">TOTAL</td>
                                        <td v-for="m in monthNumbers" :key="m" class="px-1.5 py-2.5 text-right font-mono tabular-nums text-slate-800">
                                            {{ recap.by_division_totals.months[m] > 0 ? formatBox(recap.by_division_totals.months[m]) : '-' }}
                                        </td>
                                        <td class="px-3 py-2.5 text-right font-mono text-rose-700 tabular-nums">{{ formatBox(recap.by_division_totals.total) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </template>

            <!-- TAB 3: PANDUAN SOP -->
            <template v-else>
                <div class="om-panel p-6 space-y-5">
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900">Panduan SOP Pencatatan Tracker Return</h3>
                        <p class="text-xs text-slate-500 mt-1">Alur rutin tim akuntansi untuk memantau paket return dari Everpro hingga barang kembali diterima.</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div class="rounded-2xl border border-slate-200 p-4 space-y-2">
                            <div class="font-extrabold text-indigo-700">1. Cek Mutasi Return di Everpro</div>
                            <ol class="list-decimal pl-4 space-y-1 text-slate-600">
                                <li>Login ke aplikasi Everpro dan buka ikon dompet atau saldo.</li>
                                <li>Masuk ke menu <strong>Mutasi Berhasil</strong>, lalu periksa transaksi debit atau kredit berstatus <strong>return</strong>.</li>
                                <li>Catat Nomor Resi, Order ID, serta nominal Ongkos Balik dari Everpro.</li>
                            </ol>
                        </div>

                        <div class="rounded-2xl border border-slate-200 p-4 space-y-2">
                            <div class="font-extrabold text-indigo-700">2. Infokan Resi &amp; Bukti Kendala</div>
                            <ol class="list-decimal pl-4 space-y-1 text-slate-600">
                                <li>Infokan resi yang return ke grup WA <strong>Paket Bermasalah &amp; Return</strong>.</li>
                                <li>Buka <strong>Kelola Paket → Kendala Pengiriman</strong> (atau Pesanan Selesai) untuk mengambil screenshot bukti kendala kurir.</li>
                                <li>Cocokkan nama customer, PIC, dan ongkos kirim dari data order.</li>
                            </ol>
                        </div>

                        <div class="rounded-2xl border border-slate-200 p-4 space-y-2">
                            <div class="font-extrabold text-indigo-700">3. Rumus Otomatis Sistem</div>
                            <ul class="list-disc pl-4 space-y-1 text-slate-600">
                                <li><strong>Jumlah Box</strong> dihitung otomatis: <code>Box Utuh + (Sachet ÷ 10)</code>. Satu box Coffiy setara 10 sachet (misal 5 sachet = 0,5 box).</li>
                                <li><strong>Kerugian Profit</strong> dihitung otomatis: <code>Ongkos Kirim + Ongkos Balik</code>.</li>
                                <li><strong>Selisih Hari</strong> dihitung otomatis dari tanggal order sampai tanggal info return.</li>
                            </ul>
                        </div>

                        <div class="rounded-2xl border border-slate-200 p-4 space-y-2">
                            <div class="font-extrabold text-indigo-700">4. Pantau Posisi Fisik Paket</div>
                            <p class="text-slate-600 leading-relaxed">
                                Perbarui dropdown <strong>Posisi Paket Saat Ini</strong> langsung di tabel setiap kali paket berpindah tahap: dari <em>Proses dikembalikan</em> → <em>Dalam perjalanan ke gudang Jakarta</em> → <em>Sampai gudang Jakarta</em> → <em>Dikirim ke rumah Raden atau Aziz</em> → <em>Sudah dikirim ulang ke customer</em> → <em>Selesai</em>.
                            </p>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Modal Tambah / Edit Return -->
        <div
            v-if="showFormModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4 overflow-y-auto"
            @click.self="showFormModal = false"
        >
            <div class="w-full max-w-2xl rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden my-auto">
                <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-50">
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900">
                            {{ editingRow ? 'Ubah Data Return Paket' : 'Catat Paket Return Baru' }}
                        </h3>
                        <p class="text-xs text-slate-500">Jumlah box, selisih hari, dan kerugian profit dihitung otomatis.</p>
                    </div>
                    <button type="button" @click="showFormModal = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="submitForm" class="p-5 space-y-4 max-h-[80vh] overflow-y-auto">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div v-if="teams.length > 1 && !editingRow" class="sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 mb-1">Tim</label>
                            <select v-model="form.team_id" class="w-full text-xs rounded-xl border-slate-300">
                                <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Nama Customer *</label>
                            <input v-model="form.customer_name" type="text" required class="w-full text-xs rounded-xl border-slate-300" placeholder="Nama penerima paket" />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Nomor Resi</label>
                            <input v-model="form.tracking_number" type="text" class="w-full text-xs font-mono rounded-xl border-slate-300" placeholder="Contoh: C2ZFQNGU atau 0137..." />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Order ID Everpro</label>
                            <input v-model="form.order_ref" type="text" class="w-full text-xs font-mono rounded-xl border-slate-300" placeholder="Contoh: TRD2026120100105" />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Tipe Closing *</label>
                            <select v-model="form.closing_type" class="w-full text-xs rounded-xl border-slate-300">
                                <option value="O">O (Order Baru)</option>
                                <option value="F">F (Follow Up)</option>
                                <option value="R">R (Repeat Order)</option>
                                <option value="F_DB">F_DB (Follow Up DB)</option>
                                <option value="R_DB">R_DB (Repeat DB)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Order</label>
                            <input v-model="form.order_date" type="date" class="w-full text-xs rounded-xl border-slate-300" />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Return (Info Akuntan) *</label>
                            <input v-model="form.return_reported_date" type="date" required class="w-full text-xs rounded-xl border-slate-300" />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Produk *</label>
                            <input
                                v-model="form.product_label"
                                list="return-product-datalist"
                                required
                                class="w-full text-xs rounded-xl border-slate-300"
                                placeholder="Pilih atau ketik nama produk"
                            />
                            <datalist id="return-product-datalist">
                                <option v-for="pr in options.products" :key="pr" :value="pr" />
                            </datalist>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Box Utuh *</label>
                                <input v-model.number="form.whole_boxes" type="number" step="0.5" min="0" required class="w-full text-xs rounded-xl border-slate-300 font-mono" />
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Sachet</label>
                                <input v-model.number="form.sachets" type="number" min="0" max="999" required class="w-full text-xs rounded-xl border-slate-300 font-mono" />
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Pilih dari Anggota Tim</label>
                            <select
                                :value="form.pic_user_id || ''"
                                @change="handleSelectTeamMember(($event.target as HTMLSelectElement).value)"
                                class="w-full text-xs rounded-xl border-slate-300"
                            >
                                <option value="">Ketik nama PIC manual</option>
                                <option v-for="m in teamMembers" :key="m.id" :value="m.id">{{ m.name }} ({{ m.division }})</option>
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Nama PIC *</label>
                                <input v-model="form.pic_name" type="text" required class="w-full text-xs rounded-xl border-slate-300" placeholder="Raden, Ibra, Via..." />
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Divisi *</label>
                                <select v-model="form.division" class="w-full text-xs rounded-xl border-slate-300">
                                    <option v-for="d in options.divisions" :key="d" :value="d">{{ d }}</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Ongkos Kirim (Rp) *</label>
                            <input v-model.number="form.shipping_cost" type="number" min="0" step="1" required class="w-full text-xs font-mono rounded-xl border-slate-300" />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Ongkos Balik Everpro (Rp) *</label>
                            <input
                                v-model.number="form.return_shipping_cost"
                                @input="returnShippingManuallyEdited = true"
                                type="number"
                                min="0"
                                step="1"
                                required
                                class="w-full text-xs font-mono rounded-xl border-slate-300"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Return *</label>
                            <select v-model="form.return_reason" class="w-full text-xs rounded-xl border-slate-300">
                                <option v-for="rs in options.reasons" :key="rs" :value="rs">{{ rs }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Posisi Paket Saat Ini *</label>
                            <select v-model="form.return_status" class="w-full text-xs rounded-xl border-slate-300">
                                <option v-for="st in options.statuses" :key="st.key" :value="st.key">{{ st.label }}</option>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 mb-1">Catatan Tambahan</label>
                            <textarea v-model="form.notes" rows="2" class="w-full text-xs rounded-xl border-slate-300" placeholder="Keterangan kendala atau nomor resi kirim ulang (opsional)"></textarea>
                        </div>
                    </div>

                    <!-- Live Auto-Calc Preview -->
                    <div class="rounded-2xl bg-slate-900 text-white px-4 py-3 flex flex-wrap items-center justify-between gap-3 text-xs">
                        <div>
                            <span class="text-slate-400">Total Box:</span>
                            <strong class="ml-1.5 font-mono text-indigo-300">{{ formatBox(previewTotalBox) }} Box</strong>
                        </div>
                        <div v-if="previewDays !== null">
                            <span class="text-slate-400">Selisih Waktu:</span>
                            <strong class="ml-1.5 font-mono text-amber-300">{{ previewDays }} hari</strong>
                        </div>
                        <div>
                            <span class="text-slate-400">Total Kerugian Profit:</span>
                            <strong class="ml-1.5 font-mono text-rose-300">{{ formatFullCurrency(previewProfitLoss) }}</strong>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200">
                        <button
                            type="button"
                            @click="showFormModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white shadow-xs transition cursor-pointer disabled:opacity-60"
                        >
                            {{ form.processing ? 'Menyimpan...' : (editingRow ? 'Simpan Perubahan' : 'Simpan Data Return') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <ConfirmModal
            :show="Boolean(deleteTarget)"
            tone="danger"
            title="Hapus Catatan Return?"
            :message="deleteTarget ? `Catatan return milik ${deleteTarget.customer_name} (${deleteTarget.product_label}) akan dihapus dari Tracker Return.` : ''"
            confirm-label="Ya, Hapus"
            :busy="deleteBusy"
            @confirm="confirmDelete"
            @cancel="deleteTarget = null"
        />

        <ReturnAiImportModal
            :show="showAiModal"
            :teams="teams"
            :default-team-id="defaultTeamId"
            :options="options"
            :ai-config="aiConfig"
            @close="showAiModal = false"
        />
    </AuthenticatedLayout>
</template>

