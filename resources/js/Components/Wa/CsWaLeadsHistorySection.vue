<script setup lang="ts">
import { ref } from 'vue';
import { Deferred, router } from '@inertiajs/vue3';
import TablePaginationBar from '@/Components/TablePaginationBar.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import { formatDate } from '@/utils/date';
import {
    notifyError,
    notifyWarning,
    toFriendlyErrorMessage,
} from '@/utils/notifications';
import {
    Check,
    Copy,
    Download,
    FileSpreadsheet,
    FileText,
    Loader2,
    Search,
    Send,
    Trash2,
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
    filters: {
        start_date: string;
        end_date: string;
        cs_id: string;
    };
    waSearch: string;
    waIdStatus: string;
    waCsPhone: string;
    waCsPhones?: Array<{ cs_phone: string; cs_name: string | null; label: string }>;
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
    (e: 'update:syncCountMode', val: 'matched_only' | 'all_chats'): void;
    (e: 'filter'): void;
    (e: 'sync'): void;
}>();

const copiedKey = ref<string | null>(null);
const deletingLead = ref<any>(null);
const deletingBusy = ref<boolean>(false);

function buildSpreadsheetUrl(format: 'xlsx' | 'csv' | 'txt'): string {
    return route('cs-activity.wa.leads.export', {
        start_date: props.filters.start_date,
        end_date: props.filters.end_date,
        cs_id: props.filters.cs_id,
        wa_cs_phone: props.waCsPhone && props.waCsPhone !== 'all' ? props.waCsPhone : undefined,
        wa_id_status: props.waIdStatus,
        wa_search: props.waSearch.trim() || undefined,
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
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                            Hasil Koleksi ID Chat Valid ({{ waLeads?.total || 0 }} Baris)
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Setiap customer per hari menyimpan 1 ID paling terbaru (jika ada 2&ndash;3+ ID di hari sama) dalam format id,no_hp_customer,no_hp_cs.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            @click="copyAllVisibleList"
                            :disabled="!(waLeads?.data?.length)"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border-2 border-slate-300 hover:bg-slate-100 disabled:opacity-40 text-slate-700 text-xs font-bold shadow-xs transition cursor-pointer"
                        >
                            <Check v-if="copiedKey === 'bulk-list'" class="w-3.5 h-3.5 text-emerald-600" />
                            <Copy v-else class="w-3.5 h-3.5" />
                            {{ copiedKey === 'bulk-list' ? 'Tersalin!' : 'Salin Tabel' }}
                        </button>

                        <a
                            v-if="waLeads?.data?.length"
                            :href="buildSpreadsheetUrl('txt')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition"
                            title="Unduh hasil olahan ID dalam format id,no_hp_customer,no_hp_cs"
                        >
                            <FileText class="w-3.5 h-3.5" /> Download Hasil ID (.txt)
                        </a>
                        <button
                            v-else
                            type="button"
                            @click="notifyWarning('Belum ada ID chat tersimpan di periode ini. Jalankan Ambil & Analisis ID Chat terlebih dahulu.', 'Data Masih Kosong')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-600/50 text-white text-xs font-bold shadow-xs cursor-not-allowed"
                        >
                            <FileText class="w-3.5 h-3.5" /> Download Hasil ID (.txt)
                        </button>

                        <a
                            :href="buildSpreadsheetUrl('xlsx')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border-2 border-emerald-300 hover:bg-emerald-50 text-emerald-800 text-xs font-bold shadow-2xs transition"
                        >
                            <FileSpreadsheet class="w-3.5 h-3.5" /> Excel
                        </a>

                        <a
                            :href="buildSpreadsheetUrl('csv')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border-2 border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-bold shadow-2xs transition"
                        >
                            <Download class="w-3.5 h-3.5" /> CSV
                        </a>
                    </div>
                </div>

                <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <div class="relative">
                            <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                :value="waSearch"
                                @input="emit('update:waSearch', ($event.target as HTMLInputElement).value)"
                                type="text"
                                placeholder="Cari ID 8900, No HP, atau nama..."
                                class="pl-8 pr-3 py-1.5 text-xs rounded-xl border-slate-300 w-56 bg-white"
                            />
                        </div>

                        <select
                            :value="waCsPhone"
                            @change="emit('update:waCsPhone', ($event.target as HTMLSelectElement).value); emit('filter')"
                            class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-semibold text-slate-700 bg-white"
                            title="Filter & export khusus untuk satu Nomor WA CS"
                        >
                            <option value="all">Semua Nomor WA CS</option>
                            <option v-for="p in (waCsPhones || [])" :key="p.cs_phone" :value="p.cs_phone">
                                {{ p.label }}
                            </option>
                        </select>

                        <select
                            :value="waIdStatus"
                            @change="emit('update:waIdStatus', ($event.target as HTMLSelectElement).value); emit('filter')"
                            class="text-xs rounded-xl border-slate-300 py-1.5 px-3 font-semibold text-slate-700 bg-white"
                        >
                            <option value="all">Semua Chat Ber-ID (Terbaru)</option>
                            <option value="with_id">Hanya Chat Ber-ID</option>
                            <option value="without_id">Arsip Tanpa ID (Legacy)</option>
                        </select>
                    </div>

                    <div v-if="canManageWa && canSyncReport !== false" class="flex flex-wrap items-center gap-2">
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

                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3.5">Tanggal &amp; Jam</th>
                                <th class="px-4 py-3.5 text-center">ID Chat</th>
                                <th class="px-4 py-3.5">No HP Customer</th>
                                <th class="px-4 py-3.5">No HP CS</th>
                                <th class="px-4 py-3.5">CS &amp; Tim</th>
                                <th class="px-4 py-3.5">Cuplikan Chat</th>
                                <th class="px-4 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in (waLeads?.data || [])" :key="row.id">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="font-bold text-slate-900">{{ formatDate(row.export_date) }}</div>
                                    <div class="text-[11px] font-mono text-slate-500">{{ row.first_message_time || '-' }}</div>
                                </td>

                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <span
                                        v-if="row.has_lead_code && row.lead_code"
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-slate-100 border border-dashed border-indigo-300 text-indigo-800 font-mono text-xs font-black select-all cursor-default"
                                        title="Label ID Chat (bukan tombol)"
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

                            <tr v-if="!(waLeads?.data?.length)">
                                <td colspan="7" class="text-center py-10 text-xs text-slate-400">
                                    Belum ada data ID chat WA valid pada periode ini. Mulai dari Langkah 1 &amp; Langkah 2 di atas.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <TablePaginationBar
                    v-if="waLeads"
                    mode="server"
                    :from="waLeads.from"
                    :to="waLeads.to"
                    :total="waLeads.total"
                    :per-page="waLeads.per_page"
                    :per-page-options="[25]"
                    :links="waLeads.links"
                    item-label="ID chat WA"
                />
            </div>

            <div class="om-panel">
                <div class="om-panel-header border-l-4 border-l-slate-600">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                            <FileText class="w-4 h-4 text-slate-700" />
                            Riwayat File Export Hasil Olahan .txt (ID, No HP Customer, No HP WA)
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Unduh kembali file .txt berisi ID, No HP Customer, dan No HP WA CS kapan saja.
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="om-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">CS &amp; No HP CS</th>
                                <th class="px-4 py-3">Sumber</th>
                                <th class="px-4 py-3 text-center">Total / ID Valid / Diabaikan</th>
                                <th class="px-4 py-3">Engine</th>
                                <th class="px-4 py-3 text-center">Unduh</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="exp in (waExports || [])" :key="exp.id">
                                <td class="px-4 py-2.5 whitespace-nowrap font-bold text-slate-900">
                                    {{ formatDate(exp.export_date) }}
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
                                    <strong>{{ exp.total_chats_in_txt }}</strong> /
                                    <span class="text-indigo-700 font-bold">{{ exp.matched_id_count }}</span> /
                                    <span class="text-amber-700 font-bold">{{ exp.unmatched_count }}</span>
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
</template>

