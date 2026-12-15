<script setup lang="ts">
import { ref, computed, watch, defineAsyncComponent } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ViewModeToggle from '@/Components/ViewModeToggle.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import SortableTh from '@/Components/SortableTh.vue';
import BoxStatusPills from '@/Components/BoxStatusPills.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { formatDate, formatDayName, todayJakartaYmd } from '@/utils/date';
import { formatBox } from '@/utils/number';
import {
    MessageSquare,
    TrendingUp,
    ShoppingBag,
    Lock,
    Pencil,
    Trash2,
    QrCode,
    ClipboardList,
} from 'lucide-vue-next';

const CsWhatsappPanel = defineAsyncComponent(() => import('@/Components/CsWhatsappPanel.vue'));

const props = defineProps<{
    reports: any[];
    summary: {
        totalIncomingChats: number;
        totalPeriodOrders: number;
        overallClosingRate: number;
        reportsCount: number;
    };
    teams: any[];
    csList: any[];
    activeTeamId: string;
    filters: {
        start_date: string;
        end_date: string;
        cs_id: string;
    };
    permissions?: any;
    waFilters?: {
        tab: string;
        id_status: string;
        search: string;
        cs_phone?: string;
        source?: string;
        date_from?: string;
        date_to?: string;
        sort_by?: string;
        sort_dir?: 'asc' | 'desc';
        per_page?: number;
        today_date: string;
    };
    waSessions?: Record<string, any>;
    waGoogleContacts?: {
        configured: boolean;
        redirect_uri?: string;
        name_presets?: Array<{ key: string; label: string; template: string; example: string }>;
        accounts: Record<string, any>;
        recentItems: any[];
    };
    waCsPhones?: Array<{
        cs_phone: string;
        cs_name: string | null;
        label: string;
        is_connected?: boolean;
        session_status?: string;
        leads_count?: number;
        exports_count?: number;
    }>;
    waSummary?: {
        totalLeads: number;
        withIdCount: number;
        withoutIdCount: number;
        uniqueIdCount: number;
    };
    waExports?: any[];
    waLeads?: any;
    waIgnoredLeads?: any[];
    aiConfig?: any;
}>();

const page = usePage();
const currentUserId = computed<number>(() => Number((page.props as any).auth?.user?.id || 0));
const isSuperAdmin = computed(() => String((page.props as any).auth?.user?.global_role || '') === 'owner');
const allowedMenuSet = computed(() => new Set<string>((page.props as any).auth?.allowed_menus || []));
const hasAllowedMenusProp = computed(() => Array.isArray((page.props as any).auth?.allowed_menus));
const canAccessReports = computed(() => isSuperAdmin.value || !hasAllowedMenusProp.value || allowedMenuSet.value.has('cs_activity'));
const canAccessWa = computed(() => isSuperAdmin.value || !hasAllowedMenusProp.value || allowedMenuSet.value.has('cs_wa_ai'));
const canSyncWaToReport = computed(() => canAccessReports.value && canAccessWa.value);

const effectivePermissions = computed(() => props.permissions || (page.props as any).auth?.permissions || {});
const isManager = computed(() => Boolean(effectivePermissions.value?.can_manage_all_data));
const canInputReport = computed(() => Boolean(isManager.value || effectivePermissions.value?.can_input_cs_report));
const lockCsToSelf = computed(() => Boolean(!isManager.value && effectivePermissions.value?.lock_cs_to_self));

function resolveInitialTab(): 'reports' | 'whatsapp' {
    if (!canAccessReports.value && canAccessWa.value) return 'whatsapp';
    if (!canAccessWa.value && canAccessReports.value) return 'reports';
    return props.waFilters?.tab === 'whatsapp' ? 'whatsapp' : 'reports';
}

const activeTab = ref<'reports' | 'whatsapp'>(resolveInitialTab());

watch(
    () => props.waFilters?.tab,
    (tab) => {
        if (tab === 'whatsapp' && canAccessWa.value) {
            activeTab.value = 'whatsapp';
        } else if (tab === 'reports' && canAccessReports.value) {
            activeTab.value = 'reports';
        }
    }
);

const waRouteName = computed<'cs-activity.wa.workspace' | 'cs-activity.index'>(() => {
    if (!canAccessReports.value || route().current('cs-activity.wa.workspace')) {
        return 'cs-activity.wa.workspace';
    }
    return 'cs-activity.index';
});

const reportViewMode = ref<'table' | 'card'>('table');
const startDate = ref(props.filters.start_date);
const endDate = ref(props.filters.end_date);
const csId = ref(props.filters.cs_id || 'all');

const sortBy = ref<'report_date' | 'cs_name' | 'incoming_chats' | 'orders_count' | 'closing_rate' | 'gross_revenue'>('report_date');
const sortDir = ref<'asc' | 'desc'>('desc');

function handleSort(column: string) {
    const col = column as typeof sortBy.value;
    if (sortBy.value === col) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortBy.value = col;
        sortDir.value = col === 'cs_name' ? 'asc' : 'desc';
    }
}

const sortedReports = computed(() => {
    const list = [...(props.reports || [])];
    const dir = sortDir.value === 'asc' ? 1 : -1;
    return list.sort((a: any, b: any) => {
        switch (sortBy.value) {
            case 'cs_name':
                return dir * String(a.cs_name || '').localeCompare(String(b.cs_name || ''), 'id');
            case 'incoming_chats':
                return dir * ((Number(a.incoming_chats) || 0) - (Number(b.incoming_chats) || 0));
            case 'orders_count':
                return dir * ((Number(a.orders_count) || 0) - (Number(b.orders_count) || 0));
            case 'closing_rate':
                return dir * ((Number(a.closing_rate) || 0) - (Number(b.closing_rate) || 0));
            case 'gross_revenue':
                return dir * ((Number(a.gross_revenue) || 0) - (Number(b.gross_revenue) || 0));
            case 'report_date':
            default:
                return dir * String(a.report_date || '').localeCompare(String(b.report_date || ''));
        }
    });
});

const reportPage = ref(1);
const reportPerPage = ref(20);
const paginatedReports = computed(() => {
    const start = (reportPage.value - 1) * reportPerPage.value;
    return sortedReports.value.slice(start, start + reportPerPage.value);
});
const reportTotalPages = computed(() => Math.max(1, Math.ceil((props.reports?.length || 0) / reportPerPage.value)));
const reportFrom = computed(() => (props.reports?.length ? (reportPage.value - 1) * reportPerPage.value + 1 : 0));
const reportTo = computed(() => Math.min(reportPage.value * reportPerPage.value, props.reports?.length || 0));

watch([() => props.reports, reportPerPage, sortBy, sortDir], () => {
    reportPage.value = 1;
});

watch(
    () => props.filters,
    (f) => {
        startDate.value = f.start_date;
        endDate.value = f.end_date;
        csId.value = f.cs_id || 'all';
    },
    { deep: true }
);

const initialTeamId =
    props.activeTeamId && props.activeTeamId !== 'all' && props.activeTeamId !== 'none'
        ? Number(props.activeTeamId)
        : (props.teams[0]?.id || '');

const form = useForm({
    team_id: initialTeamId,
    report_date: todayJakartaYmd(),
    cs_user_id: (lockCsToSelf.value ? currentUserId.value : (props.csList[0]?.id || '')) as string | number,
    incoming_chats: 0,
    notes: '',
});

const selectedTeam = computed(() => props.teams.find((t: any) => Number(t.id) === Number(form.team_id)));

const formCsOptions = computed(() => {
    const members = selectedTeam.value?.active_members || [];
    const csMembers = members.filter((m: any) => m.pivot?.is_cs || m.pivot?.team_role === 'cs');
    const resolved = csMembers.length > 0 ? csMembers : props.csList;
    if (lockCsToSelf.value) {
        return resolved.filter((m: any) => Number(m.id) === currentUserId.value);
    }
    return resolved;
});

watch(
    () => [selectedTeam.value?.id, lockCsToSelf.value],
    () => {
        if (lockCsToSelf.value && currentUserId.value) {
            form.cs_user_id = currentUserId.value;
        } else if (!form.cs_user_id && formCsOptions.value.length > 0) {
            form.cs_user_id = formCsOptions.value[0].id;
        }
    },
    { immediate: true }
);

function formatCurrency(val: number): string {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(val || 0);
}

function submitReport() {
    form.post(route('cs-activity.reports.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.notes = '';
        },
    });
}

function loadRowIntoForm(row: any) {
    form.team_id = row.team_id;
    form.report_date = row.report_date;
    form.cs_user_id = row.cs_user_id;
    form.incoming_chats = row.incoming_chats;
    form.notes = row.notes || '';
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

const showDeleteModal = ref(false);
const deletingReport = ref<any>(null);
const deletingBusy = ref(false);

function requestDeleteReport(row: any) {
    if (!isManager.value) return;
    deletingReport.value = row;
    showDeleteModal.value = true;
}

function confirmDeleteReport() {
    if (!isManager.value || !deletingReport.value || deletingBusy.value) return;
    deletingBusy.value = true;
    router.delete(route('cs-activity.reports.destroy', deletingReport.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            deletingReport.value = null;
        },
        onFinish: () => {
            deletingBusy.value = false;
        },
    });
}

function buildPreservedWaQuery(): Record<string, any> {
    const wf = props.waFilters;
    if (!wf) return {};

    const headerDatesUnchanged =
        startDate.value === props.filters.start_date && endDate.value === props.filters.end_date;

    return {
        wa_id_status: wf.id_status && wf.id_status !== 'all' ? wf.id_status : undefined,
        wa_cs_phone: wf.cs_phone && wf.cs_phone !== 'all' ? wf.cs_phone : undefined,
        wa_source: wf.source && wf.source !== 'all' ? wf.source : undefined,
        wa_search: wf.search?.trim() || undefined,
        wa_date_from: headerDatesUnchanged && wf.date_from ? wf.date_from : undefined,
        wa_date_to: headerDatesUnchanged && wf.date_to ? wf.date_to : undefined,
        wa_sort_by: wf.sort_by && wf.sort_by !== 'export_date' ? wf.sort_by : undefined,
        wa_sort_dir: wf.sort_by && wf.sort_by !== 'export_date' ? wf.sort_dir : (wf.sort_dir && wf.sort_dir !== 'desc' ? wf.sort_dir : undefined),
        wa_per_page: wf.per_page && wf.per_page !== 25 ? wf.per_page : undefined,
    };
}

function applyFilters() {
    const targetRoute = activeTab.value === 'whatsapp' ? waRouteName.value : 'cs-activity.index';
    router.get(
        route(targetRoute),
        {
            start_date: startDate.value,
            end_date: endDate.value,
            cs_id: csId.value,
            ...(targetRoute === 'cs-activity.index' ? { tab: activeTab.value } : {}),
            ...(activeTab.value === 'whatsapp' ? buildPreservedWaQuery() : {}),
        },
        { preserveState: true, preserveScroll: true }
    );
}

function switchTab(nextTab: 'reports' | 'whatsapp') {
    if (nextTab === 'reports' && !canAccessReports.value) return;
    if (nextTab === 'whatsapp' && !canAccessWa.value) return;
    activeTab.value = nextTab;
}
</script>

<template>
    <Head :title="activeTab === 'whatsapp' ? 'WA Business & ID Chat AI' : 'Report Chat Harian CS'" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold leading-tight text-slate-900">
                        {{ activeTab === 'whatsapp' ? 'WA Business & ID Chat AI' : 'Report Chat Harian CS' }}
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        {{
                            activeTab === 'whatsapp'
                                ? 'Hubungkan WA Business, ambil ID chat harian, dan simpan kontak ke Google Contacts.'
                                : 'Catat jumlah chat masuk harian & ukur Closing Rate CS otomatis terhadap jumlah order harian'
                        }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <MetaDateRangePicker
                        v-model:start-date="startDate"
                        v-model:end-date="endDate"
                        @apply="applyFilters()"
                    />

                    <select
                        v-if="!lockCsToSelf"
                        v-model="csId"
                        @change="applyFilters()"
                        class="text-xs rounded-xl border-slate-300 py-2 px-3 bg-white font-semibold text-slate-700"
                    >
                        <option value="all">Semua CS Tim</option>
                        <option v-for="cs in csList" :key="cs.id" :value="String(cs.id)">
                            {{ cs.name }} {{ cs.cs_code ? `(${cs.cs_code})` : '' }}
                        </option>
                    </select>
                    <span
                        v-else
                        class="inline-flex items-center gap-1.5 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 select-none"
                        title="Terkunci ke akun CS Anda (bukan tombol)"
                    >
                        <Lock class="w-3.5 h-3.5 text-slate-400" />
                        Akun: {{ ($page.props as any).auth?.user?.name || 'CS' }}
                    </span>
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <!-- Submenu Switcher (hanya tampil jika user punya akses ke kedua menu) -->
            <div
                v-if="canAccessReports && canAccessWa"
                class="inline-flex flex-wrap items-center gap-1.5 rounded-2xl bg-white p-1.5 border border-slate-300/90 shadow-xs"
            >
                <button
                    type="button"
                    @click="switchTab('reports')"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-extrabold transition cursor-pointer"
                    :class="activeTab === 'reports' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                >
                    <ClipboardList class="w-4 h-4" />
                    Report Chat Harian CS
                </button>
                <button
                    type="button"
                    @click="switchTab('whatsapp')"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-extrabold transition cursor-pointer"
                    :class="activeTab === 'whatsapp' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                >
                    <QrCode class="w-4 h-4" />
                    WA Business &amp; ID Chat AI
                    <span
                        v-if="waSummary?.withIdCount"
                        class="px-1.5 py-0.5 rounded-full text-[10px] font-mono"
                        :class="activeTab === 'whatsapp' ? 'bg-white/20 text-white' : 'bg-indigo-50 text-indigo-700'"
                    >
                        {{ waSummary.withIdCount }}
                    </span>
                </button>
            </div>

            <div v-if="activeTab === 'reports' && canAccessReports" class="space-y-6">
            <!-- KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="om-kpi-card border-t-sky-500 flex items-center justify-between">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Chat Masuk CS</div>
                        <div class="text-2xl font-black font-mono text-sky-700 mt-1">
                            {{ summary.totalIncomingChats.toLocaleString('id-ID') }}
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">
                            Dari <strong>{{ summary.reportsCount }}</strong> laporan harian
                        </div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-sky-50 text-sky-600">
                        <MessageSquare class="w-5 h-5" />
                    </div>
                </div>

                <div class="om-kpi-card border-t-emerald-500 flex items-center justify-between">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Closing Order</div>
                        <div class="text-2xl font-black font-mono text-emerald-700 mt-1">
                            {{ summary.totalPeriodOrders.toLocaleString('id-ID') }} Order
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">
                            Order terjaring CS pada periode ini
                        </div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-emerald-50 text-emerald-600">
                        <ShoppingBag class="w-5 h-5" />
                    </div>
                </div>

                <div class="om-kpi-card border-t-indigo-600 flex items-center justify-between">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Closing Rate CS</div>
                        <div class="text-2xl font-black font-mono text-indigo-700 mt-1">
                            {{ summary.overallClosingRate }}%
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">
                            Total Order &divide; Total Chat Masuk
                        </div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-indigo-50 text-indigo-600">
                        <TrendingUp class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Input Form -->
            <div v-if="canInputReport" class="om-panel">
                <div class="om-panel-header border-l-4 border-l-sky-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                            Input / Update Report Chat Harian CS
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Catat jumlah chat masuk hari ini, lalu jumlah closing order dan Closing Rate (%) dihitung otomatis.
                        </p>
                    </div>
                    <span v-if="lockCsToSelf" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-bold">
                        <Lock class="w-3 h-3" /> Porsi Akun CS Sendiri
                    </span>
                </div>

                <form @submit.prevent="submitReport" class="p-5 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 items-end">
                        <div v-if="teams.length > 1">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Tim *</label>
                            <select v-model="form.team_id" class="w-full text-xs rounded-xl border-slate-300 py-2">
                                <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }} ({{ t.code }})</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Laporan *</label>
                            <input type="date" v-model="form.report_date" class="w-full text-xs rounded-xl border-slate-300 py-2" required />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Nama CS *</label>
                            <select
                                v-model="form.cs_user_id"
                                :disabled="lockCsToSelf"
                                class="w-full text-xs rounded-xl border-slate-300 py-2 disabled:bg-slate-100 disabled:text-slate-700"
                                required
                            >
                                <option v-for="cs in formCsOptions" :key="cs.id" :value="cs.id">
                                    {{ cs.name }} {{ cs.cs_code ? `(${cs.cs_code})` : '' }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Chat Masuk Baru *</label>
                            <input
                                type="number"
                                min="0"
                                max="100000"
                                v-model.number="form.incoming_chats"
                                placeholder="0"
                                class="w-full text-xs rounded-xl border-slate-300 py-2 font-mono font-bold text-sky-700"
                                required
                            />
                        </div>

                        <div class="sm:col-span-2 lg:col-span-3">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan / Kendala Chat Hari Ini (Opsional)</label>
                            <input
                                type="text"
                                v-model="form.notes"
                                placeholder="Cth: Banyak chat tanya harga ongkir Kalimantan..."
                                class="w-full text-xs rounded-xl border-slate-300 py-2"
                            />
                        </div>

                        <div class="flex justify-end">
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="w-full px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-bold shadow-xs transition cursor-pointer"
                            >
                                {{ form.processing ? 'Menyimpan...' : 'Simpan Report Chat' }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Reports History Table / Card -->
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                            Rekap Report Chat Harian vs Closing CS ({{ reports.length }} Entri)
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Closing Rate = Total Closing Order CS pada hari tersebut dibagi Chat Masuk Baru
                        </p>
                    </div>
                    <ViewModeToggle v-model="reportViewMode" />
                </div>

                <div v-if="reportViewMode === 'card'" class="p-5 bg-slate-200/45 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    <div v-for="row in paginatedReports" :key="row.id" class="om-card">
                        <div class="om-card-header">
                            <div>
                                <div class="font-extrabold text-sm text-slate-900">{{ row.cs_name }}</div>
                                <div class="text-xs text-slate-500 mt-0.5">
                                    <span class="capitalize">{{ formatDayName(row.report_date) }}</span>, {{ formatDate(row.report_date) }}
                                </div>
                            </div>
                            <span
                                class="px-2.5 py-1 rounded-full text-xs font-black font-mono"
                                :class="row.closing_rate >= 20 ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-indigo-50 text-indigo-700 ring-1 ring-indigo-200'"
                            >
                                CR {{ row.closing_rate }}%
                            </span>
                        </div>

                        <div class="om-card-body">
                            <div class="grid grid-cols-2 gap-2">
                                <div class="om-card-tile">
                                    <div class="text-[10px] font-bold uppercase text-slate-500">Chat Masuk</div>
                                    <div class="text-sm font-black font-mono text-sky-700 mt-0.5">{{ row.incoming_chats }}</div>
                                </div>
                                <div class="om-card-tile">
                                    <div class="text-[10px] font-bold uppercase text-slate-500">Closing</div>
                                    <div class="text-sm font-black font-mono text-emerald-700 mt-0.5">{{ row.orders_count }} Ord ({{ formatBox(row.total_box) }} Box)</div>
                                </div>
                            </div>
                            <BoxStatusPills
                                :delivered="row.delivered_box"
                                :in-process="row.in_process_box"
                                :returned="row.return_box"
                                compact
                            />
                            <div v-if="row.notes" class="text-xs text-slate-600 bg-slate-50 rounded-xl p-2.5 border border-slate-200">
                                {{ row.notes }}
                            </div>
                        </div>

                        <div class="om-card-footer">
                            <span class="text-[11px] text-slate-500 font-mono">
                                Omset: <strong class="text-slate-800">{{ formatCurrency(row.gross_revenue) }}</strong>
                            </span>
                            <div class="flex items-center gap-1.5">
                                <button
                                    v-if="isManager || Number(row.cs_user_id) === currentUserId"
                                    type="button"
                                    @click="loadRowIntoForm(row)"
                                    class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 text-[11px] font-bold hover:bg-indigo-100 cursor-pointer"
                                >
                                    Ubah
                                </button>
                                <button
                                    v-if="isManager"
                                    type="button"
                                    @click="requestDeleteReport(row)"
                                    class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-600 text-[11px] font-bold hover:bg-rose-100 cursor-pointer"
                                >
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-if="paginatedReports.length === 0" class="md:col-span-2 xl:col-span-3 text-center py-10 text-xs text-slate-400 bg-white rounded-xl border border-slate-200">
                        Belum ada report chat harian CS pada periode ini.
                    </div>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <SortableTh label="Hari & Tanggal" column="report_date" :sort-by="sortBy" :sort-dir="sortDir" @sort="handleSort" />
                                <SortableTh label="Nama CS" column="cs_name" :sort-by="sortBy" :sort-dir="sortDir" @sort="handleSort" />
                                <SortableTh label="Chat Masuk" column="incoming_chats" :sort-by="sortBy" :sort-dir="sortDir" align="center" @sort="handleSort" />
                                <SortableTh label="Closing & O/F/R" column="orders_count" :sort-by="sortBy" :sort-dir="sortDir" align="center" @sort="handleSort" />
                                <SortableTh label="Closing Rate CS" column="closing_rate" :sort-by="sortBy" :sort-dir="sortDir" align="center" @sort="handleSort" />
                                <SortableTh label="Omset & Box" column="gross_revenue" :sort-by="sortBy" :sort-dir="sortDir" align="right" @sort="handleSort" />
                                <th class="px-4 py-3.5">Catatan Kendala</th>
                                <th class="px-4 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in paginatedReports" :key="row.id">
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-bold text-slate-900 capitalize">{{ formatDayName(row.report_date) }}</div>
                                    <div class="text-[11px] text-slate-500">{{ formatDate(row.report_date) }}</div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-slate-900">{{ row.cs_name }}</div>
                                    <div v-if="row.cs_code" class="text-[11px] font-mono text-indigo-600">{{ row.cs_code }}</div>
                                </td>
                                <td class="px-4 py-3.5 text-center font-mono font-black text-sky-700">
                                    {{ row.incoming_chats }}
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ row.orders_count }} Order</div>
                                    <div class="inline-flex items-center gap-1 text-[10px] font-mono mt-0.5">
                                        <span class="px-1.5 py-0 rounded bg-blue-50 text-blue-700 font-bold">O:{{ row.closing_O }}</span>
                                        <span class="px-1.5 py-0 rounded bg-amber-50 text-amber-700 font-bold">F:{{ row.closing_F }}</span>
                                        <span class="px-1.5 py-0 rounded bg-emerald-50 text-emerald-700 font-bold">R:{{ row.closing_R }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-black font-mono ring-1 ring-inset"
                                        :class="row.closing_rate >= 20
                                            ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
                                            : row.closing_rate > 0
                                                ? 'bg-indigo-50 text-indigo-700 ring-indigo-200'
                                                : 'bg-slate-100 text-slate-500 ring-slate-200'"
                                    >
                                        {{ row.closing_rate }}%
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap font-mono">
                                    <div class="font-semibold text-slate-900">{{ formatCurrency(row.gross_revenue) }}</div>
                                    <div class="text-[11px] font-bold text-indigo-600">{{ formatBox(row.total_box) }} Box</div>
                                    <BoxStatusPills
                                        :delivered="row.delivered_box"
                                        :in-process="row.in_process_box"
                                        :returned="row.return_box"
                                        compact
                                        align="right"
                                        class="mt-1 font-sans"
                                    />
                                </td>
                                <td class="px-4 py-3.5 max-w-xs">
                                    <span v-if="row.notes" class="text-xs text-slate-700 line-clamp-2">{{ row.notes }}</span>
                                    <span v-else class="text-[11px] text-slate-400 italic">-</span>
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        <button
                                            v-if="isManager || Number(row.cs_user_id) === currentUserId"
                                            type="button"
                                            @click="loadRowIntoForm(row)"
                                            title="Muat ke Form untuk Ubah"
                                            class="p-1.5 rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100 transition cursor-pointer"
                                        >
                                            <Pencil class="w-3.5 h-3.5" />
                                        </button>
                                        <button
                                            v-if="isManager"
                                            type="button"
                                            @click="requestDeleteReport(row)"
                                            title="Hapus Report Chat"
                                            class="p-1.5 rounded-lg bg-rose-50 text-rose-600 hover:bg-rose-100 transition cursor-pointer"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="paginatedReports.length === 0">
                                <td colspan="8" class="text-center py-12 text-slate-400">
                                    Belum ada report chat harian CS pada periode &amp; filter ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    mode="client"
                    :from="reportFrom"
                    :to="reportTo"
                    :total="reports.length"
                    :per-page="reportPerPage"
                    :current-page="reportPage"
                    :total-pages="reportTotalPages"
                    item-label="laporan chat"
                    @update:current-page="reportPage = $event"
                    @update:per-page="reportPerPage = $event"
                />
            </div>
            </div>

            <CsWhatsappPanel
                v-else-if="canAccessWa"
                :teams="teams"
                :cs-list="csList"
                :active-team-id="activeTeamId"
                :filters="filters"
                :wa-filters="waFilters || { tab: 'whatsapp', id_status: 'all', search: '', cs_phone: 'all', source: 'all', date_from: '', date_to: '', sort_by: 'export_date', sort_dir: 'desc', per_page: 25, today_date: todayJakartaYmd() }"
                :wa-sessions="waSessions || {}"
                :wa-google-contacts="waGoogleContacts || { configured: false, accounts: {}, recentItems: [] }"
                :wa-cs-phones="waCsPhones || []"
                :wa-summary="waSummary || { totalLeads: 0, withIdCount: 0, withoutIdCount: 0, uniqueIdCount: 0 }"
                :wa-exports="waExports"
                :wa-leads="waLeads"
                :wa-ignored-leads="waIgnoredLeads || []"
                :ai-config="aiConfig || { provider: '9router', default_model: 'ag/gemini-2.5-flash', has_api_key: false, curated_models: [] }"
                :current-user-id="currentUserId"
                :is-manager="isManager"
                :can-manage-wa="canInputReport"
                :lock-cs-to-self="lockCsToSelf"
                :can-sync-report="canSyncWaToReport"
                :wa-route-name="waRouteName"
            />
        </div>

        <ConfirmModal
            :show="showDeleteModal"
            title="Hapus Report Chat Harian?"
            :message="deletingReport ? `Yakin ingin menghapus report chat CS ${deletingReport.cs_name} pada tanggal ${formatDate(deletingReport.report_date)}? Tindakan ini tidak dapat dibatalkan.` : ''"
            confirm-label="Ya, Hapus Report"
            tone="danger"
            :busy="deletingBusy"
            @confirm="confirmDeleteReport"
            @cancel="showDeleteModal = false"
        />
    </AuthenticatedLayout>
</template>
