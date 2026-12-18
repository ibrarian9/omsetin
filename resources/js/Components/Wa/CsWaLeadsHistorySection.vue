<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Deferred, router } from '@inertiajs/vue3';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import SortableTh from '@/Components/SortableTh.vue';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import { useEscapeKey } from '@/composables/useEscapeKey';
import { formatDate, formatDateTime } from '@/utils/date';
import {
    notifyError,
    notifySuccess,
    notifyWarning,
    toFriendlyErrorMessage,
} from '@/utils/notifications';
import {
    AlertCircle,
    Check,
    Copy,
    Download,
    FileSpreadsheet,
    FileText,
    Loader2,
    PhoneOff,
    RotateCcw,
    Search,
    Send,
    SlidersHorizontal,
    Trash2,
    X,
} from 'lucide-vue-next';

const props = defineProps<{
    waLeads?: {
        data: any[];
        from: number | null;
        to: number | null;
        total: number;
        per_page: number;
        current_page: number;
        last_page: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    waExports?: any[];
    waIgnoredLeads?: any[];
    filters: {
        start_date: string;
        end_date: string;
        cs_id: string;
    };
    waSearch: string;
    waIdStatus: string;
    waCsPhone: string;
    waSource: string;
    waCsId: string;
    waDateFrom: string;
    waDateTo: string;
    waSortBy: string;
    waSortDir: 'asc' | 'desc';
    waCsPhones?: Array<{
        cs_phone: string;
        cs_name: string | null;
        label: string;
        is_connected?: boolean;
        session_status?: string;
        leads_count?: number;
        exports_count?: number;
    }>;
    csList?: any[];
    lockCsToSelf?: boolean;
    filteringBusy?: boolean;
    syncCountMode: 'matched_only' | 'all_chats';
    syncingReport: boolean;
    captureEndDate: string;
    currentUserId: number;
    isManager: boolean;
    canManageWa: boolean;
    canSyncReport?: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:waSearch', val: string): void;
    (e: 'update:waIdStatus', val: string): void;
    (e: 'update:waCsPhone', val: string): void;
    (e: 'update:waSource', val: string): void;
    (e: 'update:waCsId', val: string): void;
    (e: 'update:syncCountMode', val: 'matched_only' | 'all_chats'): void;
    (e: 'apply-date-range', payload: { startDate: string; endDate: string }): void;
    (e: 'sort', column: string): void;
    (e: 'per-page', size: number): void;
    (e: 'reset'): void;
    (e: 'filter'): void;
    (e: 'sync'): void;
}>();

const copiedKey = ref<string | null>(null);
const showIgnoredPanel = ref<boolean>(true);
const deletingLead = ref<any>(null);
const deletingBusy = ref<boolean>(false);
const selectedLeadIds = ref<number[]>([]);
const bulkDeleteConfirmOpen = ref<boolean>(false);
const bulkDeletingBusy = ref<boolean>(false);
const showMobileFilters = ref<boolean>(false);

useEscapeKey(() => {
    if (phoneManagerOpen.value && !phonePurgeBusy.value) {
        phoneManagerOpen.value = false;
    }
});
const deleteAllConfirmOpen = ref<boolean>(false);
const deleteAllIncludeIgnored = ref<boolean>(false);
const deletingAllBusy = ref<boolean>(false);

const phoneManagerOpen = ref<boolean>(false);
const selectedPhonesToPurge = ref<string[]>([]);
const phonePurgeConfirmTargets = ref<string[] | null>(null);
const phonePurgeBusy = ref<boolean>(false);

function canDeleteRow(row: any): boolean {
    return props.isManager || Number(row?.cs_user_id) === props.currentUserId;
}

const deletableVisibleIds = computed<number[]>(() =>
    (props.waLeads?.data || [])
        .filter((r: any) => canDeleteRow(r))
        .map((r: any) => Number(r.id))
        .filter((id: number) => Number.isFinite(id) && id > 0)
);

const allVisibleSelected = computed(
    () =>
        deletableVisibleIds.value.length > 0 &&
        deletableVisibleIds.value.every((id) => selectedLeadIds.value.includes(id))
);

const someVisibleSelected = computed(
    () =>
        deletableVisibleIds.value.some((id) => selectedLeadIds.value.includes(id)) &&
        !allVisibleSelected.value
);

watch(
    () => props.waLeads?.data,
    () => {
        selectedLeadIds.value = [];
    }
);

function toggleSelectAllVisible(checked: boolean) {
    if (checked) {
        selectedLeadIds.value = [...deletableVisibleIds.value];
    } else {
        selectedLeadIds.value = [];
    }
}

function toggleSelectLead(id: number) {
    const idx = selectedLeadIds.value.indexOf(id);
    if (idx === -1) {
        selectedLeadIds.value.push(id);
    } else {
        selectedLeadIds.value.splice(idx, 1);
    }
}

function confirmBulkDeleteLeads() {
    if (!selectedLeadIds.value.length || bulkDeletingBusy.value) return;
    bulkDeletingBusy.value = true;
    const count = selectedLeadIds.value.length;
    router.post(
        route('cs-activity.wa.leads.bulk-destroy'),
        { lead_ids: [...selectedLeadIds.value] },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedLeadIds.value = [];
                bulkDeleteConfirmOpen.value = false;
                notifySuccess(`${count} baris ID chat WA berhasil dihapus.`, 'Hapus Batch Selesai');
            },
            onError: (errors) => {
                notifyError(
                    toFriendlyErrorMessage({ response: { data: { errors } } }, 'Gagal menghapus data ID chat WA terpilih.'),
                    'Gagal Hapus Batch'
                );
            },
            onFinish: () => {
                bulkDeletingBusy.value = false;
            },
        }
    );
}

function openDeleteAllModal() {
    if (!hasAnyDeletableScope.value || deletingAllBusy.value) return;
    deleteAllIncludeIgnored.value = props.waIdStatus === 'without_id' || (props.waLeads?.total || 0) === 0;
    deleteAllConfirmOpen.value = true;
}

function confirmDeleteAllLeads() {
    if (deletingAllBusy.value) return;
    deletingAllBusy.value = true;
    const deletedLeadsTarget = props.waLeads?.total || 0;
    const clearingIgnoredTarget = deleteAllIncludeIgnored.value ? (props.waIgnoredLeads?.length || 0) : 0;

    router.post(
        route('cs-activity.wa.leads.destroy-all'),
        {
            start_date: props.filters.start_date,
            end_date: props.filters.end_date,
            cs_id: props.lockCsToSelf ? props.filters.cs_id : (props.waCsId || 'all'),
            wa_date_from: props.waDateFrom || undefined,
            wa_date_to: props.waDateTo || undefined,
            wa_cs_phone: props.waCsPhone && props.waCsPhone !== 'all' ? props.waCsPhone : undefined,
            wa_source: props.waSource && props.waSource !== 'all' ? props.waSource : undefined,
            wa_id_status: props.waIdStatus && props.waIdStatus !== 'all' ? props.waIdStatus : undefined,
            wa_search: props.waSearch.trim() || undefined,
            include_ignored: deleteAllIncludeIgnored.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedLeadIds.value = [];
                deleteAllConfirmOpen.value = false;
                notifySuccess(
                    deletedLeadsTarget > 0
                        ? `Berhasil menghapus semua data (${deletedLeadsTarget} baris ID chat WA${clearingIgnoredTarget > 0 ? ` & ${clearingIgnoredTarget} catatan diabaikan` : ''}).`
                        : `Berhasil membersihkan ${clearingIgnoredTarget} catatan chat diabaikan.`,
                    'Hapus Semua Selesai'
                );
            },
            onError: (errors) => {
                notifyError(
                    toFriendlyErrorMessage({ response: { data: { errors } } }, 'Gagal menghapus semua data ID chat WA.'),
                    'Gagal Hapus Semua'
                );
            },
            onFinish: () => {
                deletingAllBusy.value = false;
            },
        }
    );
}

const hasAnyDeletableScope = computed(
    () => (props.canManageWa || props.isManager) && ((props.waLeads?.total || 0) > 0 || (props.waIgnoredLeads?.length || 0) > 0)
);

const disconnectedPhones = computed(() =>
    (props.waCsPhones || []).filter((p) => !p.is_connected)
);

watch(
    () => disconnectedPhones.value,
    (next) => {
        const allowed = new Set(next.map((p) => p.cs_phone));
        selectedPhonesToPurge.value = selectedPhonesToPurge.value.filter((p) => allowed.has(p));
    }
);

function toggleSelectPhone(phone: string) {
    const idx = selectedPhonesToPurge.value.indexOf(phone);
    if (idx === -1) {
        selectedPhonesToPurge.value.push(phone);
    } else {
        selectedPhonesToPurge.value.splice(idx, 1);
    }
}

function requestPurgePhones(phones: string[]) {
    if (!phones.length) return;
    phonePurgeConfirmTargets.value = [...phones];
}

function confirmPurgePhones() {
    const targets = phonePurgeConfirmTargets.value;
    if (!targets?.length || phonePurgeBusy.value) return;
    phonePurgeBusy.value = true;
    router.post(
        route('cs-activity.wa.cs-phones.purge'),
        {
            cs_phones: targets,
            cs_id: props.lockCsToSelf ? props.filters.cs_id : props.waCsId,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                const purgedActiveFilter = targets.includes(props.waCsPhone);
                if (purgedActiveFilter) {
                    emit('update:waCsPhone', 'all');
                }
                selectedPhonesToPurge.value = selectedPhonesToPurge.value.filter((p) => !targets.includes(p));
                phonePurgeConfirmTargets.value = null;
                if (disconnectedPhones.value.length <= targets.length) {
                    phoneManagerOpen.value = false;
                }
                notifySuccess(
                    targets.length === 1
                        ? `Nomor ${targets[0]} dan arsipnya berhasil dihapus.`
                        : `${targets.length} nomor WA nonaktif berhasil dihapus.`,
                    'Nomor WA Dihapus'
                );
                if (purgedActiveFilter) {
                    emit('filter');
                }
            },
            onError: (errors) => {
                notifyError(
                    toFriendlyErrorMessage({ response: { data: { errors } } }, 'Gagal menghapus nomor WA nonaktif.'),
                    'Gagal Hapus Nomor'
                );
                phonePurgeConfirmTargets.value = null;
            },
            onFinish: () => {
                phonePurgeBusy.value = false;
            },
        }
    );
}

const csPhoneOptions = computed(() => {
    const list = [...(props.waCsPhones || [])];
    if (props.waCsPhone && props.waCsPhone !== 'all' && !list.some((item) => item.cs_phone === props.waCsPhone)) {
        list.unshift({ cs_phone: props.waCsPhone, cs_name: null, label: props.waCsPhone });
    }
    return list;
});

interface FilterChip {
    key: string;
    label: string;
    clear: () => void;
}

const activeFilterChips = computed<FilterChip[]>(() => {
    const chips: FilterChip[] = [];

    if (props.waSearch.trim()) {
        chips.push({
            key: 'search',
            label: `Cari: "${props.waSearch.trim()}"`,
            clear: () => {
                emit('update:waSearch', '');
                emit('filter');
            },
        });
    }

    if (props.waDateFrom || props.waDateTo) {
        const from = props.waDateFrom || props.waDateTo;
        const to = props.waDateTo || props.waDateFrom;
        const label = from === to ? `Tgl: ${formatDate(from)}` : `Tgl: ${formatDate(from)} – ${formatDate(to)}`;
        chips.push({
            key: 'date',
            label,
            clear: () => emit('apply-date-range', { startDate: '', endDate: '' }),
        });
    }

    if (props.waCsPhone && props.waCsPhone !== 'all') {
        const matchedPhone = csPhoneOptions.value.find((p) => p.cs_phone === props.waCsPhone);
        chips.push({
            key: 'cs_phone',
            label: `WA CS: ${matchedPhone?.label || props.waCsPhone}`,
            clear: () => {
                emit('update:waCsPhone', 'all');
                emit('filter');
            },
        });
    }

    if (!props.lockCsToSelf && props.waCsId && props.waCsId !== 'all') {
        const matchedCs = (props.csList || []).find((c: any) => String(c.id) === String(props.waCsId));
        chips.push({
            key: 'cs_id',
            label: `CS: ${matchedCs?.name || props.waCsId}`,
            clear: () => {
                emit('update:waCsId', 'all');
                emit('filter');
            },
        });
    }

    if (props.waSource && props.waSource !== 'all') {
        chips.push({
            key: 'source',
            label: `Sumber: ${props.waSource === 'ai' ? '9Router AI' : 'Parser Lokal'}`,
            clear: () => {
                emit('update:waSource', 'all');
                emit('filter');
            },
        });
    }

    if (props.waIdStatus && props.waIdStatus !== 'all') {
        chips.push({
            key: 'id_status',
            label: `Status: ${props.waIdStatus === 'with_id' ? 'Hanya Punya ID' : 'Tanpa ID (Arsip)'}`,
            clear: () => {
                emit('update:waIdStatus', 'all');
                emit('filter');
            },
        });
    }

    return chips;
});

const hasActiveFilters = computed(
    () => activeFilterChips.value.length > 0 || props.waSortBy !== 'export_date' || props.waSortDir !== 'desc'
);

function clearSearchAndFilter() {
    emit('update:waSearch', '');
    emit('filter');
}

function buildSpreadsheetUrl(format: 'xlsx' | 'csv' | 'txt'): string {
    const isDefaultSort = props.waSortBy === 'export_date' && props.waSortDir === 'desc';
    return route('cs-activity.wa.leads.export', {
        start_date: props.filters.start_date,
        end_date: props.filters.end_date,
        cs_id: props.lockCsToSelf ? props.filters.cs_id : (props.waCsId || 'all'),
        wa_date_from: props.waDateFrom || undefined,
        wa_date_to: props.waDateTo || undefined,
        wa_cs_phone: props.waCsPhone && props.waCsPhone !== 'all' ? props.waCsPhone : undefined,
        wa_source: props.waSource && props.waSource !== 'all' ? props.waSource : undefined,
        wa_id_status: props.waIdStatus && props.waIdStatus !== 'all' ? props.waIdStatus : undefined,
        wa_search: props.waSearch.trim() || undefined,
        wa_sort_by: !isDefaultSort ? props.waSortBy : undefined,
        wa_sort_dir: !isDefaultSort ? props.waSortDir : undefined,
        format,
    });
}

async function copyText(val: string, key: string) {
    if (!val) return;
    try {
        await navigator.clipboard.writeText(val);
        copiedKey.value = key;
        setTimeout(() => {
            if (copiedKey.value === key) copiedKey.value = null;
        }, 1800);
    } catch {
        notifyWarning('Browser memblokir salin otomatis. Silakan salin teks secara manual.', 'Gagal Salin');
    }
}

async function copyAllVisibleList() {
    const rows = props.waLeads?.data || [];
    if (!rows.length) return;
    const text = rows
        .map((r: any) => `${r.lead_code || 'TANPA_ID'}\t${r.customer_phone || '-'}\t${r.cs_phone || '-'}`)
        .join('\n');
    await copyText(text, 'bulk-list');
}

function confirmDeleteLead() {
    if (!deletingLead.value || deletingBusy.value) return;
    deletingBusy.value = true;
    router.delete(route('cs-activity.wa.leads.destroy', deletingLead.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            deletingLead.value = null;
        },
        onError: (errors) => {
            notifyError(toFriendlyErrorMessage({ response: { data: { errors } } }, 'Gagal menghapus baris ID chat.'), 'Gagal Hapus');
        },
        onFinish: () => {
            deletingBusy.value = false;
        },
    });
}
</script>

<template>
    <Deferred :data="['waLeads', 'waExports']">
        <template #fallback>
            <div class="om-panel p-8 flex items-center justify-center gap-2 text-xs text-slate-500">
                <Loader2 class="w-4 h-4 animate-spin text-indigo-600" />
                Memuat data ID chat WhatsApp CS &amp; riwayat export .txt...
            </div>
        </template>

        <div class="space-y-6">
            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-sky-600">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                            Hasil Koleksi ID Chat Valid ({{ waLeads?.total || 0 }} Baris)
                        </h3>
                        <button
                            v-if="(waIgnoredLeads?.length || 0) > 0 && waIdStatus === 'all'"
                            type="button"
                            @click="showIgnoredPanel = !showIgnoredPanel"
                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-amber-100 border border-amber-300 text-amber-900 text-[11px] font-bold hover:bg-amber-200 transition cursor-pointer"
                        >
                            <AlertCircle class="w-3 h-3 text-amber-700" />
                            {{ waIgnoredLeads?.length }} Diabaikan ({{ showIgnoredPanel ? 'Tutup' : 'Lihat' }})
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            v-if="waLeads?.data?.length"
                            :href="buildSpreadsheetUrl('txt')"
                            class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition"
                            title="Unduh hasil olahan ID dalam format id,no_hp_customer,no_hp_cs"
                        >
                            <FileText class="w-3.5 h-3.5" /> Unduh .txt
                        </a>
                        <button
                            v-else
                            type="button"
                            @click="notifyWarning('Belum ada ID chat tersimpan di periode ini. Jalankan Ambil & Analisis ID Chat terlebih dahulu.', 'Data Masih Kosong')"
                            class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-600/50 text-white text-xs font-bold shadow-xs cursor-not-allowed"
                        >
                            <FileText class="w-3.5 h-3.5" /> Unduh .txt
                        </button>

                        <a
                            :href="buildSpreadsheetUrl('xlsx')"
                            class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-emerald-300 hover:bg-emerald-50 text-emerald-800 text-xs font-bold transition"
                        >
                            <FileSpreadsheet class="w-3.5 h-3.5" /> Excel
                        </a>

                        <a
                            :href="buildSpreadsheetUrl('csv')"
                            class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-bold transition"
                        >
                            <Download class="w-3.5 h-3.5" /> CSV
                        </a>

                        <button
                            type="button"
                            @click="copyAllVisibleList"
                            :disabled="!(waLeads?.data?.length)"
                            class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 disabled:opacity-40 text-slate-700 text-xs font-bold transition cursor-pointer"
                        >
                            <Check v-if="copiedKey === 'bulk-list'" class="w-3.5 h-3.5 text-emerald-600" />
                            <Copy v-else class="w-3.5 h-3.5" />
                            {{ copiedKey === 'bulk-list' ? 'Tersalin!' : 'Salin Tabel' }}
                        </button>

                        <button
                            v-if="hasAnyDeletableScope"
                            type="button"
                            :disabled="deletingAllBusy"
                            @click="openDeleteAllModal"
                            class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-rose-50 border border-rose-300 hover:bg-rose-100 disabled:opacity-50 text-rose-700 text-xs font-bold transition cursor-pointer"
                            title="Hapus seluruh data pada tabel sesuai periode & filter aktif"
                        >
                            <Trash2 class="w-3.5 h-3.5" /> Hapus Semua
                        </button>
                    </div>
                </div>

                <div class="px-4 sm:px-5 py-3.5 bg-slate-50 border-b border-slate-200 space-y-3">
                    <!-- Mobile Quick Search + Filter Toggle -->
                    <div class="flex items-center gap-2 md:hidden">
                        <div class="relative flex-1">
                            <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                :value="waSearch"
                                @input="emit('update:waSearch', ($event.target as HTMLInputElement).value)"
                                @keyup.enter="emit('filter')"
                                type="text"
                                placeholder="Cari ID, nomor HP, atau nama..."
                                class="w-full min-h-[44px] pl-8 pr-7 py-2 text-xs rounded-xl border-slate-300 bg-white"
                            />
                            <button
                                v-if="waSearch.trim()"
                                type="button"
                                @click="clearSearchAndFilter"
                                title="Hapus pencarian"
                                class="absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded-full text-slate-400 hover:text-slate-700 cursor-pointer"
                            >
                                <X class="w-3.5 h-3.5" />
                            </button>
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

                    <div :class="showMobileFilters ? 'flex flex-wrap items-center gap-2' : 'hidden md:flex flex-wrap items-center gap-2'">
                        <div class="hidden md:block relative">
                            <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                :value="waSearch"
                                @input="emit('update:waSearch', ($event.target as HTMLInputElement).value)"
                                @keyup.enter="emit('filter')"
                                type="text"
                                placeholder="Cari ID, nomor HP, atau nama..."
                                class="pl-8 pr-7 py-1.5 text-xs rounded-xl border-slate-300 w-56 bg-white"
                            />
                            <button
                                v-if="waSearch.trim()"
                                type="button"
                                @click="clearSearchAndFilter"
                                title="Hapus pencarian"
                                class="absolute right-2 top-1/2 -translate-y-1/2 p-0.5 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
                            >
                                <X class="w-3 h-3" />
                            </button>
                        </div>

                        <MetaDateRangePicker
                            :start-date="waDateFrom"
                            :end-date="waDateTo"
                            :allow-clear="true"
                            empty-label="Sesuai Periode Atas"
                            align="left"
                            @apply="emit('apply-date-range', $event)"
                        />

                        <select
                            :value="waCsPhone"
                            @change="emit('update:waCsPhone', ($event.target as HTMLSelectElement).value); emit('filter')"
                            class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-semibold text-slate-700 bg-white"
                            title="Filter & export khusus untuk satu Nomor WA CS"
                        >
                            <option value="all">Semua Nomor WA CS</option>
                            <option v-for="p in csPhoneOptions" :key="p.cs_phone" :value="p.cs_phone">
                                {{ p.label }}{{ p.is_connected ? ' • Aktif' : '' }}
                            </option>
                        </select>

                        <button
                            v-if="disconnectedPhones.length > 0"
                            type="button"
                            @click="phoneManagerOpen = true"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-50 border border-amber-300 hover:bg-amber-100 text-amber-900 text-xs font-bold shadow-2xs transition cursor-pointer"
                            title="Lihat & hapus nomor WA yang sudah tidak terhubung lagi"
                        >
                            <PhoneOff class="w-3.5 h-3.5 text-amber-700" />
                            Hapus No. Nonaktif ({{ disconnectedPhones.length }})
                        </button>

                        <select
                            v-if="!lockCsToSelf && (csList?.length || 0) > 1"
                            :value="waCsId"
                            @change="emit('update:waCsId', ($event.target as HTMLSelectElement).value); emit('filter')"
                            class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-semibold text-slate-700 bg-white"
                            title="Filter berdasarkan akun CS"
                        >
                            <option value="all">Semua CS</option>
                            <option v-for="cs in (csList || [])" :key="cs.id" :value="String(cs.id)">
                                {{ cs.name }}{{ cs.cs_code ? ` (${cs.cs_code})` : '' }}
                            </option>
                        </select>

                        <select
                            :value="waSource"
                            @change="emit('update:waSource', ($event.target as HTMLSelectElement).value); emit('filter')"
                            class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-semibold text-slate-700 bg-white"
                            title="Filter metode ekstraksi"
                        >
                            <option value="all">Semua Sumber</option>
                            <option value="ai">9Router AI</option>
                            <option value="local">Parser Lokal</option>
                        </select>

                        <select
                            :value="waIdStatus"
                            @change="emit('update:waIdStatus', ($event.target as HTMLSelectElement).value); emit('filter')"
                            class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-semibold text-slate-700 bg-white"
                            title="Filter status kepemilikan ID"
                        >
                            <option value="all">Semua Data Tersimpan</option>
                            <option value="with_id">Hanya Punya ID Valid</option>
                            <option value="without_id">Chat Diabaikan &amp; Alasannya ({{ waIgnoredLeads?.length || 0 }})</option>
                        </select>

                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            @click="emit('reset')"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-600 text-xs font-semibold shadow-2xs transition cursor-pointer"
                            title="Kembalikan semua filter & urutan ke awal"
                        >
                            <RotateCcw class="w-3.5 h-3.5" />
                            Reset
                        </button>

                        <span v-if="filteringBusy" class="inline-flex items-center gap-1 text-[11px] text-indigo-600 font-semibold">
                            <Loader2 class="w-3.5 h-3.5 animate-spin" />
                            Menyaring...
                        </span>
                        <button
                            type="button"
                            @click="copyAllVisibleList"
                            :disabled="!(waLeads?.data?.length)"
                            class="sm:hidden min-h-[38px] inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-300 disabled:opacity-40 text-slate-700 text-xs font-bold cursor-pointer"
                        >
                            <Copy class="w-3.5 h-3.5" /> Salin Tabel
                        </button>
                    </div>

                    <div
                        v-if="activeFilterChips.length > 0 || (canManageWa && canSyncReport !== false)"
                        class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2.5 pt-2 border-t border-slate-200/80"
                    >
                        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                            <template v-if="activeFilterChips.length > 0">
                                <span class="text-slate-500 font-semibold mr-0.5">Filter aktif:</span>
                                <button
                                    v-for="chip in activeFilterChips"
                                    :key="chip.key"
                                    type="button"
                                    @click="chip.clear"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-800 font-semibold hover:bg-indigo-100 transition cursor-pointer"
                                    title="Klik untuk hapus filter ini"
                                >
                                    <span>{{ chip.label }}</span>
                                    <X class="w-3 h-3" />
                                </button>
                            </template>
                        </div>

                        <div v-if="canManageWa && canSyncReport !== false" class="flex flex-wrap items-center gap-2 lg:ml-auto">
                            <select
                                :value="syncCountMode"
                                @change="emit('update:syncCountMode', ($event.target as HTMLSelectElement).value as 'matched_only' | 'all_chats')"
                                class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white text-slate-700 font-semibold"
                            >
                                <option value="matched_only">Hitung ID Valid Saja</option>
                                <option value="all_chats">Hitung Semua Chat Unik</option>
                            </select>

                            <button
                                type="button"
                                :disabled="syncingReport"
                                @click="emit('sync')"
                                class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 disabled:opacity-50 text-white text-xs font-bold shadow-xs transition cursor-pointer"
                            >
                                <Send class="w-3.5 h-3.5" />
                                {{ syncingReport ? 'Menyinkronkan...' : `Sync ke Report Chat (${formatDate(captureEndDate)})` }}
                            </button>
                        </div>
                    </div>
                </div>

                <div
                    v-if="selectedLeadIds.length > 0"
                    class="px-5 py-2.5 bg-indigo-50/90 border-b border-indigo-200 flex flex-wrap items-center justify-between gap-2"
                >
                    <div class="text-xs font-bold text-indigo-900 flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded-lg bg-indigo-600 text-white font-mono">
                            {{ selectedLeadIds.length }}
                        </span>
                        <span>baris ID chat WA dipilih di halaman ini</span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            @click="selectedLeadIds = []"
                            class="px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-semibold transition cursor-pointer"
                        >
                            Batal Pilih
                        </button>
                        <button
                            type="button"
                            :disabled="bulkDeletingBusy"
                            @click="bulkDeleteConfirmOpen = true"
                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white text-xs font-bold shadow-xs transition cursor-pointer"
                        >
                            <Trash2 class="w-3.5 h-3.5" />
                            Hapus Terpilih ({{ selectedLeadIds.length }})
                        </button>
                    </div>
                </div>

                <!-- Mobile Cards for Valid WA Leads -->
                <div
                    v-if="waIdStatus !== 'without_id' || (waLeads?.data?.length || 0) > 0 || !(waIgnoredLeads?.length)"
                    class="md:hidden divide-y divide-slate-200"
                >
                    <div
                        v-for="row in (waLeads?.data || [])"
                        :key="`mlead-${row.id}`"
                        class="p-4 space-y-2 bg-white"
                        :class="{ 'bg-indigo-50/40': selectedLeadIds.includes(Number(row.id)) }"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <input
                                    v-if="canDeleteRow(row)"
                                    type="checkbox"
                                    :checked="selectedLeadIds.includes(Number(row.id))"
                                    @change="toggleSelectLead(Number(row.id))"
                                    :aria-label="`Pilih baris ID ${row.lead_code || row.id}`"
                                    class="w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer shrink-0"
                                />
                                <span
                                    v-if="row.has_lead_code && row.lead_code"
                                    class="px-2.5 py-0.5 rounded-md bg-slate-100 border border-dashed border-indigo-300 text-indigo-800 font-mono text-xs font-black"
                                >
                                    {{ row.lead_code }}
                                </span>
                                <span v-else class="px-2 py-0.5 rounded-md bg-amber-50 border border-dashed border-amber-300 text-amber-800 text-[11px] font-semibold">
                                    Tanpa ID
                                </span>
                            </div>
                            <span class="text-[11px] font-mono text-slate-500 shrink-0">
                                {{ formatDate(row.export_date) }} {{ row.first_message_time ? `${row.first_message_time} WIB` : '' }}
                            </span>
                        </div>

                        <div class="flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0">
                                <div class="font-mono font-bold text-slate-900">{{ row.customer_phone || '-' }}</div>
                                <div v-if="row.customer_name" class="text-[11px] text-slate-500 truncate">{{ row.customer_name }}</div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <button
                                    v-if="row.customer_phone"
                                    type="button"
                                    @click="copyText(row.customer_phone, `mcust-${row.id}`)"
                                    class="min-h-[40px] min-w-[40px] inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white text-slate-700 cursor-pointer"
                                    aria-label="Salin nomor customer"
                                >
                                    <Check v-if="copiedKey === `mcust-${row.id}`" class="w-4 h-4 text-emerald-600" />
                                    <Copy v-else class="w-4 h-4" />
                                </button>
                                <button
                                    v-if="isManager || Number(row.cs_user_id) === currentUserId"
                                    type="button"
                                    @click="deletingLead = row"
                                    class="min-h-[40px] min-w-[40px] inline-flex items-center justify-center rounded-xl border border-rose-300 bg-rose-50 text-rose-600 cursor-pointer"
                                    aria-label="Hapus baris ID chat"
                                >
                                    <Trash2 class="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        <div v-if="row.top_snippet" class="text-xs text-slate-600 bg-slate-50 rounded-lg px-2.5 py-1.5 line-clamp-2">
                            {{ row.top_snippet }}
                        </div>

                        <div class="flex items-center justify-between text-[11px] text-slate-500">
                            <span>CS: <strong class="text-slate-800">{{ row.cs?.name || 'CS' }}</strong></span>
                            <span class="font-mono text-emerald-700">{{ row.cs_phone || '-' }}</span>
                        </div>
                    </div>

                    <div v-if="!(waLeads?.data?.length) && waIdStatus !== 'without_id'" class="text-center py-8 px-4 text-xs text-slate-400">
                        Belum ada data ID chat WA valid pada periode ini.
                    </div>
                </div>

                <div
                    v-if="waIdStatus !== 'without_id' || (waLeads?.data?.length || 0) > 0 || !(waIgnoredLeads?.length)"
                    class="hidden md:block overflow-x-auto"
                >
                    <table class="om-table" :class="{ 'opacity-65 transition-opacity': filteringBusy }">
                        <thead>
                            <tr>
                                <th v-if="deletableVisibleIds.length > 0" class="px-3 py-3.5 w-10 text-center">
                                    <input
                                        type="checkbox"
                                        :checked="allVisibleSelected"
                                        :indeterminate="someVisibleSelected"
                                        @change="toggleSelectAllVisible(($event.target as HTMLInputElement).checked)"
                                        aria-label="Pilih semua baris di halaman ini"
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                    />
                                </th>
                                <SortableTh label="Tanggal & Jam" column="export_date" :sort-by="waSortBy" :sort-dir="waSortDir" @sort="emit('sort', $event)" />
                                <SortableTh label="ID Chat" column="lead_code" align="center" :sort-by="waSortBy" :sort-dir="waSortDir" @sort="emit('sort', $event)" />
                                <SortableTh label="No HP Customer" column="customer_phone" :sort-by="waSortBy" :sort-dir="waSortDir" @sort="emit('sort', $event)" />
                                <SortableTh label="No HP CS" column="cs_phone" :sort-by="waSortBy" :sort-dir="waSortDir" @sort="emit('sort', $event)" />
                                <SortableTh label="CS & Tim" column="cs_name" :sort-by="waSortBy" :sort-dir="waSortDir" @sort="emit('sort', $event)" />
                                <th class="px-4 py-3.5">Cuplikan Chat</th>
                                <th class="px-4 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in (waLeads?.data || [])"
                                :key="row.id"
                                :class="{ 'bg-indigo-50/40': selectedLeadIds.includes(Number(row.id)) }"
                            >
                                <td v-if="deletableVisibleIds.length > 0" class="px-3 py-3 text-center">
                                    <input
                                        v-if="canDeleteRow(row)"
                                        type="checkbox"
                                        :checked="selectedLeadIds.includes(Number(row.id))"
                                        @change="toggleSelectLead(Number(row.id))"
                                        :aria-label="`Pilih baris ID ${row.lead_code || row.id}`"
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                    />
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatDate(row.export_date) }}</div>
                                    <div class="text-[11px] font-mono text-slate-500">
                                        {{ row.first_message_time ? `${row.first_message_time} WIB` : '-' }}
                                    </div>
                                </td>

                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <span
                                        v-if="row.has_lead_code && row.lead_code"
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-slate-100 border border-dashed border-indigo-300 text-indigo-800 font-mono text-xs font-black select-all cursor-default"
                                    >
                                        {{ row.lead_code }}
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-amber-50 border border-dashed border-amber-300 text-amber-800 text-[11px] font-semibold select-none cursor-default"
                                    >
                                        Tanpa ID
                                    </span>
                                </td>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono font-bold text-slate-900">{{ row.customer_phone || '-' }}</span>
                                        <button
                                            v-if="row.customer_phone"
                                            type="button"
                                            @click="copyText(row.customer_phone, `cust-${row.id}`)"
                                            title="Tombol salin No HP Customer"
                                            class="p-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-600 shadow-2xs cursor-pointer"
                                        >
                                            <Check v-if="copiedKey === `cust-${row.id}`" class="w-3 h-3 text-emerald-600" />
                                            <Copy v-else class="w-3 h-3" />
                                        </button>
                                    </div>
                                    <div v-if="row.customer_name" class="text-[11px] text-slate-500 truncate max-w-[180px]">
                                        {{ row.customer_name }}
                                    </div>
                                </td>

                                <td class="px-4 py-3 whitespace-nowrap font-mono font-semibold text-emerald-700">
                                    {{ row.cs_phone || '-' }}
                                </td>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="font-bold text-slate-800">{{ row.cs?.name || 'CS' }}</div>
                                    <div class="text-[10px] text-slate-500">
                                        {{ row.team?.name || '-' }} &bull;
                                        <span :class="row.extraction_source === 'ai' ? 'text-indigo-600 font-bold' : 'text-slate-500'">
                                            {{ row.extraction_source === 'ai' ? 'AI' : 'Lokal' }}
                                        </span>
                                    </div>
                                </td>

                                <td class="px-4 py-3 max-w-xs">
                                    <div class="text-xs text-slate-600 line-clamp-2" :title="row.top_snippet || ''">
                                        {{ row.top_snippet || '-' }}
                                    </div>
                                </td>

                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <button
                                        v-if="isManager || Number(row.cs_user_id) === currentUserId"
                                        type="button"
                                        @click="deletingLead = row"
                                        title="Tombol hapus baris ini"
                                        class="p-1.5 rounded-lg bg-white border border-rose-300 text-rose-600 hover:bg-rose-50 shadow-2xs transition cursor-pointer"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="!(waLeads?.data?.length) && waIdStatus !== 'without_id'">
                                <td :colspan="deletableVisibleIds.length > 0 ? 8 : 7" class="text-center py-10 text-xs text-slate-400">
                                    <template v-if="hasActiveFilters">
                                        Tidak ada data ID chat WA yang cocok dengan filter aktif.
                                        <button
                                            type="button"
                                            @click="emit('reset')"
                                            class="ml-2 inline-flex items-center gap-1 text-indigo-600 hover:text-indigo-800 font-bold underline cursor-pointer"
                                        >
                                            Reset Filter
                                        </button>
                                    </template>
                                    <template v-else>
                                        Belum ada data ID chat WA valid pada periode ini. Mulai dari Langkah 1 &amp; Langkah 2 di atas.
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="(waIgnoredLeads?.length || 0) > 0 && (waIdStatus === 'without_id' || (waIdStatus === 'all' && showIgnoredPanel))"
                    class="border-t-2 border-amber-200 bg-amber-50/40"
                >
                    <div class="px-5 py-3 bg-amber-50 border-b border-amber-200 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2 text-xs font-extrabold text-amber-900">
                            <AlertCircle class="w-4 h-4 text-amber-600 shrink-0" />
                            <span>
                                Chat Diabaikan ({{ waIgnoredLeads?.length }} Chat)
                            </span>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="om-table">
                            <thead>
                                <tr class="bg-amber-100/50">
                                    <th class="px-4 py-2.5">Tanggal &amp; Jam</th>
                                    <th class="px-4 py-2.5">Status ID</th>
                                    <th class="px-4 py-2.5">No HP &amp; Kontak</th>
                                    <th class="px-4 py-2.5">No HP CS</th>
                                    <th class="px-4 py-2.5">CS &amp; Tim</th>
                                    <th class="px-4 py-2.5">Cuplikan Chat</th>
                                    <th class="px-4 py-2.5">Alasan Diabaikan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="ign in (waIgnoredLeads || [])" :key="ign.id" class="bg-white/80 hover:bg-amber-50/60">
                                    <td class="px-4 py-2.5 whitespace-nowrap">
                                        <div class="font-bold text-slate-900">{{ formatDate(ign.chat_date || ign.export_date) }}</div>
                                        <div class="text-[11px] font-mono text-slate-500">
                                            {{ ign.first_message_time ? `${ign.first_message_time} WIB` : '-' }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-amber-50 border border-dashed border-amber-300 text-amber-800 text-[11px] font-semibold">
                                            Diabaikan (Tanpa ID)
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap">
                                        <div class="font-mono font-bold text-slate-900">{{ ign.customer_phone || '-' }}</div>
                                        <div v-if="ign.customer_name" class="text-[11px] text-slate-500 truncate max-w-[180px]">
                                            {{ ign.customer_name }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap font-mono font-semibold text-emerald-700">
                                        {{ ign.cs_phone || '-' }}
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap">
                                        <div class="font-bold text-slate-800">{{ ign.cs?.name || 'CS' }}</div>
                                        <div class="text-[10px] text-slate-500">
                                            {{ ign.team?.name || '-' }} &bull;
                                            <span :class="ign.extraction_source === 'ai' ? 'text-indigo-600 font-bold' : 'text-slate-500'">
                                                {{ ign.extraction_source === 'ai' ? 'AI' : 'Lokal' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-2.5 max-w-xs">
                                        <div class="text-xs text-slate-600 line-clamp-2" :title="ign.top_snippet || ''">
                                            {{ ign.top_snippet || '-' }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-2.5 max-w-sm">
                                        <span class="inline-block rounded-lg bg-amber-100/80 border border-amber-300 px-2.5 py-1 text-[11px] font-semibold text-amber-900 leading-snug">
                                            {{ ign.ignore_reason }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div
                    v-if="waIdStatus === 'without_id' && !(waLeads?.data?.length) && !(waIgnoredLeads?.length)"
                    class="text-center py-8 text-xs text-slate-400"
                >
                    Tidak ada chat yang diabaikan pada periode &amp; filter aktif ini.
                </div>

                <TablePaginationBar
                    v-if="waLeads && (waIdStatus !== 'without_id' || (waLeads?.data?.length || 0) > 0)"
                    mode="server"
                    :from="waLeads.from"
                    :to="waLeads.to"
                    :total="waLeads.total"
                    :per-page="waLeads.per_page"
                    :per-page-options="[25, 50, 100]"
                    :links="waLeads.links"
                    item-label="ID chat WA"
                    @update:per-page="emit('per-page', $event)"
                />
            </div>

            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-slate-600">
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                        <FileText class="w-4 h-4 text-slate-700" />
                        Riwayat Export Hasil ID (.txt)
                    </h3>
                </div>

                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">CS &amp; No HP CS</th>
                                <th class="px-4 py-3">Sumber</th>
                                <th class="px-4 py-3 text-center">Ringkasan Chat</th>
                                <th class="px-4 py-3">Engine</th>
                                <th class="px-4 py-3 text-center">Unduh</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="exp in (waExports || [])" :key="exp.id">
                                <td class="px-4 py-2.5 whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatDate(exp.export_date) }}</div>
                                    <div v-if="exp.analyzed_at" class="text-[11px] font-mono text-slate-500">
                                        {{ formatDateTime(exp.analyzed_at) }}
                                    </div>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap">
                                    <div class="font-bold text-slate-800">{{ exp.cs_name }}</div>
                                    <div class="text-[11px] font-mono text-emerald-700">{{ exp.cs_phone || '-' }}</div>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-xs">
                                    <span class="px-2 py-0.5 rounded-md bg-slate-50 border border-dashed border-slate-300 text-slate-700 font-semibold select-none">
                                        {{ exp.source_type === 'wa_bridge' ? 'WA Terhubung' : exp.source_type === 'txt_upload' ? 'Upload .txt' : 'Tempel Teks' }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 text-center whitespace-nowrap font-mono text-xs">
                                    <strong>{{ exp.total_chats_in_txt }}</strong> chat &bull;
                                    <span class="text-indigo-700 font-bold">{{ exp.matched_id_count }} ID</span> &bull;
                                    <span class="text-amber-700 font-bold">{{ exp.unmatched_count }} abaikan</span>
                                </td>
                                <td class="px-4 py-2.5 text-xs text-slate-600">
                                    {{ exp.ai_model_used || exp.analysis_source || '-' }}
                                </td>
                                <td class="px-4 py-2.5 text-center whitespace-nowrap">
                                    <a
                                        v-if="exp.has_txt_file && exp.download_txt_url"
                                        :href="exp.download_txt_url"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border-2 border-indigo-300 text-indigo-700 hover:bg-indigo-50 text-[11px] font-bold shadow-2xs"
                                    >
                                        <Download class="w-3 h-3" /> Unduh Hasil (.txt)
                                    </a>
                                    <span v-else class="text-[11px] text-slate-400">-</span>
                                </td>
                            </tr>
                            <tr v-if="!(waExports?.length)">
                                <td colspan="6" class="text-center py-8 text-xs text-slate-400">
                                    Belum ada riwayat export .txt pada periode ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </Deferred>

    <ConfirmModal
        :show="Boolean(deletingLead)"
        title="Hapus Data ID Chat WA?"
        :message="deletingLead ? `Yakin ingin menghapus baris ${deletingLead.lead_code ? 'ID ' + deletingLead.lead_code : 'Tanpa ID'} (${deletingLead.customer_phone || '-'})?` : ''"
        confirm-label="Ya, Hapus"
        tone="danger"
        :busy="deletingBusy"
        @confirm="confirmDeleteLead"
        @cancel="deletingLead = null"
    />

    <ConfirmModal
        :show="bulkDeleteConfirmOpen"
        title="Hapus Batch ID Chat WA?"
        :message="`Yakin ingin menghapus ${selectedLeadIds.length} baris ID chat WA terpilih? Tindakan ini tidak dapat dibatalkan.`"
        confirm-label="Ya, Hapus Semua Terpilih"
        tone="danger"
        :busy="bulkDeletingBusy"
        @confirm="confirmBulkDeleteLeads"
        @cancel="bulkDeleteConfirmOpen = false"
    />

    <ConfirmModal
        :show="deleteAllConfirmOpen"
        title="Hapus Semua Data ID Chat WA?"
        :message="waIdStatus === 'without_id'
            ? `Yakin ingin membersihkan ${waIgnoredLeads?.length || 0} catatan chat diabaikan sesuai filter aktif?`
            : `Yakin ingin menghapus semua ${waLeads?.total || 0} baris data ID chat WA pada seluruh halaman sesuai periode & filter aktif? Tindakan ini tidak dapat dibatalkan.`"
        confirm-label="Ya, Hapus Semua"
        tone="danger"
        :busy="deletingAllBusy"
        @confirm="confirmDeleteAllLeads"
        @cancel="deleteAllConfirmOpen = false"
    >
        <label
            v-if="(waIgnoredLeads?.length || 0) > 0 && waIdStatus !== 'without_id' && waIdStatus !== 'with_id'"
            class="mt-3 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 cursor-pointer select-none"
        >
            <input
                type="checkbox"
                v-model="deleteAllIncludeIgnored"
                class="mt-0.5 rounded border-amber-400 text-rose-600 focus:ring-rose-500 cursor-pointer"
            />
            <span>
                Sekalian bersihkan <strong>{{ waIgnoredLeads?.length }}</strong> catatan <strong>Chat Diabaikan (Tanpa ID)</strong> pada filter aktif.
            </span>
        </label>
    </ConfirmModal>

    <!-- Modal Kelola / Hapus Nomor WA CS yang Sudah Tidak Terhubung -->
    <div
        v-if="phoneManagerOpen"
        @click.self="!phonePurgeBusy && (phoneManagerOpen = false)"
        role="dialog"
        aria-modal="true"
        aria-label="Kelola Nomor WA CS"
        class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
    >
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                        <PhoneOff class="w-4 h-4 text-amber-600" />
                        Hapus Nomor WA yang Sudah Tidak Konek
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Bersihkan nomor WA lama yang sudah putus beserta arsip datanya. Nomor yang masih terhubung tidak dapat dihapus.
                    </p>
                </div>
                <button
                    type="button"
                    @click="phoneManagerOpen = false"
                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
                    aria-label="Tutup modal"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>

            <div class="p-5 max-h-[60vh] overflow-y-auto space-y-2.5">
                <div
                    v-for="p in (waCsPhones || [])"
                    :key="p.cs_phone"
                    class="rounded-xl border px-3.5 py-2.5 flex items-center justify-between gap-3"
                    :class="p.is_connected ? 'border-emerald-200 bg-emerald-50/40' : 'border-slate-200 bg-white'"
                >
                    <div class="flex items-center gap-3 min-w-0">
                        <input
                            v-if="!p.is_connected"
                            type="checkbox"
                            :checked="selectedPhonesToPurge.includes(p.cs_phone)"
                            @change="toggleSelectPhone(p.cs_phone)"
                            class="rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer"
                        />
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono font-bold text-xs text-slate-900">{{ p.cs_phone }}</span>
                                <span v-if="p.cs_name" class="text-xs font-semibold text-slate-600">({{ p.cs_name }})</span>
                                <span
                                    class="px-2 py-0.5 rounded-md text-[10px] font-bold"
                                    :class="p.is_connected ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                >
                                    {{ p.is_connected ? 'Masih Terhubung' : 'Tidak Terkoneksi' }}
                                </span>
                            </div>
                            <div class="text-[11px] text-slate-500 mt-0.5">
                                {{ p.leads_count || 0 }} baris ID &bull; {{ p.exports_count || 0 }} file export
                            </div>
                        </div>
                    </div>

                    <button
                        v-if="!p.is_connected"
                        type="button"
                        :disabled="phonePurgeBusy"
                        @click="requestPurgePhones([p.cs_phone])"
                        class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-50 border border-rose-300 hover:bg-rose-100 text-rose-700 text-xs font-bold cursor-pointer"
                    >
                        <Trash2 class="w-3.5 h-3.5" />
                        Hapus
                    </button>
                    <span v-else class="shrink-0 text-[11px] text-emerald-700 font-semibold">
                        Aktif
                    </span>
                </div>

                <div v-if="disconnectedPhones.length === 0" class="text-center py-6 text-xs text-slate-500">
                    Semua nomor WA CS saat ini masih terhubung.
                </div>
            </div>

            <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2">
                <button
                    type="button"
                    @click="phoneManagerOpen = false"
                    class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold cursor-pointer"
                >
                    Tutup
                </button>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="selectedPhonesToPurge.length > 0"
                        type="button"
                        :disabled="phonePurgeBusy"
                        @click="requestPurgePhones(selectedPhonesToPurge)"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs cursor-pointer"
                    >
                        <Trash2 class="w-3.5 h-3.5" />
                        Hapus Terpilih ({{ selectedPhonesToPurge.length }})
                    </button>
                    <button
                        v-if="disconnectedPhones.length > 0"
                        type="button"
                        :disabled="phonePurgeBusy"
                        @click="requestPurgePhones(disconnectedPhones.map((d) => d.cs_phone))"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-xs cursor-pointer"
                    >
                        Hapus Semua Nonaktif ({{ disconnectedPhones.length }})
                    </button>
                </div>
            </div>
        </div>
    </div>

    <ConfirmModal
        :show="Boolean(phonePurgeConfirmTargets?.length)"
        title="Hapus Nomor WA Tidak Terhubung?"
        :message="phonePurgeConfirmTargets?.length ? `Yakin ingin menghapus ${phonePurgeConfirmTargets.length === 1 ? 'nomor ' + phonePurgeConfirmTargets[0] : phonePurgeConfirmTargets.length + ' nomor WA nonaktif'} beserta seluruh baris ID, arsip export, dan database chat nomor tersebut?` : ''"
        confirm-label="Ya, Hapus Permanen"
        tone="danger"
        :busy="phonePurgeBusy"
        @confirm="confirmPurgePhones"
        @cancel="phonePurgeConfirmTargets = null"
    />
</template>

