<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import {
    AlertTriangle,
    CheckCircle2,
    ClipboardPaste,
    FileSpreadsheet,
    Link2,
    Loader2,
    FileText,
    Trash2,
    Upload,
    X,
    Zap,
} from 'lucide-vue-next';
import { formatBox } from '@/utils/number';
import { formatFullCurrency } from '@/utils/chart';
import { useEscapeKey } from '@/composables/useEscapeKey';

const props = defineProps<{
    show: boolean;
    teams: Array<{ id: number; code: string; name: string }>;
    defaultTeamId: number | null;
    options: {
        statuses: Array<{ key: string; label: string }>;
        reasons: string[];
        divisions: string[];
        products: string[];
    };
    aiConfig?: {
        default_model: string;
        curated_models: Array<{ id: string; label: string }>;
    };
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const selectedTeamId = ref<any>(props.defaultTeamId ?? props.teams[0]?.id ?? '');
const selectedModel = ref<string>(props.aiConfig?.default_model || 'ag/gemini-2.5-flash');
const rawText = ref('');
const selectedFile = ref<File | null>(null);
const fileInputRef = ref<HTMLInputElement | null>(null);
const parsing = ref(false);
const saving = ref(false);
const skipExisting = ref(true);
const entries = ref<any[]>([]);
const parseStatus = ref<{
    ok: boolean;
    source: string;
    used_fallback: boolean;
    model_used: string;
    ai_error?: string | null;
    sheet_name?: string | null;
} | null>(null);

const sampleReturnChat = `Resi: JNE99887766
Order ID: TRD20261215001
Tgl Order: 10 Desember 2026
Tgl Return: 15 Desember 2026
Customer: Ibu Rina Marlina
Produk: Coffiy 1 Box 5 sachet
PIC: Viona
Divisi: Customer Service
Ongkir: 45000
Ongkir Balik: 45000
Alasan: COD ditolak
Status: Proses dikembalikan`;

watch(
    () => props.show,
    (isOpen) => {
        if (!isOpen) return;
        selectedTeamId.value = props.defaultTeamId ?? props.teams[0]?.id ?? '';
        selectedModel.value = props.aiConfig?.default_model || 'ag/gemini-2.5-flash';
        parseStatus.value = null;
    }
);

useEscapeKey(() => {
    if (props.show && !parsing.value && !saving.value) {
        emit('close');
    }
});

function handleFileSelect(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] || null;
    selectedFile.value = file;
}

function clearFile() {
    selectedFile.value = null;
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

function loadSample() {
    rawText.value = sampleReturnChat;
}

function rowBox(row: any): number {
    return Number((Math.max(0, Number(row.whole_boxes || 0)) + Math.max(0, Number(row.sachets || 0)) / 10).toFixed(2));
}

function rowLoss(row: any): number {
    return Math.max(0, Number(row.shipping_cost || 0)) + Math.max(0, Number(row.return_shipping_cost || 0));
}

function removeEntry(idx: number) {
    entries.value.splice(idx, 1);
}

const previewSummary = computed(() => {
    let totalBox = 0;
    let totalLoss = 0;
    let duplicateCount = 0;
    let linkedCount = 0;

    for (const row of entries.value) {
        totalBox += rowBox(row);
        totalLoss += rowLoss(row);
        if (row.already_exists) duplicateCount++;
        if (row.order_id) linkedCount++;
    }

    return {
        totalRows: entries.value.length,
        totalBox: Number(totalBox.toFixed(2)),
        totalLoss,
        duplicateCount,
        linkedCount,
    };
});

async function runParse(mode: 'local' | 'ai') {
    if ((!rawText.value.trim() && !selectedFile.value) || parsing.value) return;

    parsing.value = true;
    parseStatus.value = null;

    try {
        const fd = new FormData();
        fd.append('mode', mode);
        if (selectedModel.value) fd.append('model', selectedModel.value);
        if (selectedTeamId.value) fd.append('team_id', String(selectedTeamId.value));
        if (rawText.value.trim()) fd.append('raw_text', rawText.value);
        if (selectedFile.value) fd.append('file', selectedFile.value);

        const res = await axios.post(route('returns.ai-parse'), fd, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        entries.value = (res.data?.entries || []).map((row: any) => ({
            ...row,
            team_id: row.team_id || selectedTeamId.value || undefined,
        }));

        parseStatus.value = {
            ok: Boolean(res.data?.ok),
            source: res.data?.source || mode,
            used_fallback: Boolean(res.data?.used_fallback),
            model_used: res.data?.model_used || selectedModel.value,
            ai_error: res.data?.ai_error || null,
            sheet_name: res.data?.sheet_name || null,
        };
    } catch (err: any) {
        parseStatus.value = {
            ok: false,
            source: 'error',
            used_fallback: false,
            model_used: selectedModel.value,
            ai_error: err?.response?.data?.message || err?.message || 'Gagal membaca data return.',
        };
    } finally {
        parsing.value = false;
    }
}

function submitBatch() {
    if (entries.value.length === 0 || saving.value) return;

    saving.value = true;
    router.post(
        route('returns.batch-store'),
        {
            skip_existing: skipExisting.value,
            entries: entries.value.map((row) => ({
                ...row,
                team_id: row.team_id || selectedTeamId.value || undefined,
            })),
        },
        {
            onSuccess: () => {
                entries.value = [];
                rawText.value = '';
                clearFile();
                parseStatus.value = null;
                emit('close');
            },
            onFinish: () => {
                saving.value = false;
            },
        }
    );
}
</script>

<template>
    <div
        v-if="show"
        @click.self="!parsing && !saving && emit('close')"
        role="dialog"
        aria-modal="true"
        aria-labelledby="return-ai-modal-title"
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/65 backdrop-blur-sm sm:p-4"
    >
        <div class="bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl border border-slate-200 w-full max-w-6xl max-h-[92vh] flex flex-col overflow-hidden">
            <!-- Header -->
            <div class="px-4 sm:px-5 py-3.5 sm:py-4 border-b border-slate-200 flex items-start justify-between bg-slate-50 gap-3">
                <div class="min-w-0">
                    <h3 id="return-ai-modal-title" class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                        <FileText class="w-4 h-4 text-indigo-600 shrink-0" aria-hidden="true" />
                        <span>Upload File / AI Tracker Return</span>
                    </h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Unggah file Excel (.xlsx), CSV, atau tempel chat laporan return. Sistem otomatis mencocokkan resi order dan mencegah duplikat.
                    </p>
                </div>
                <button
                    type="button"
                    @click="emit('close')"
                    aria-label="Tutup modal upload return"
                    class="min-h-[40px] min-w-[40px] inline-flex items-center justify-center rounded-xl text-slate-500 hover:text-slate-800 hover:bg-slate-200/70 transition cursor-pointer shrink-0"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <!-- Scrollable Body -->
            <div class="flex-1 overflow-auto p-4 sm:p-5 space-y-4">
                <div class="bg-slate-50/80 border border-slate-200 rounded-2xl p-3.5 sm:p-4 space-y-3">
                    <!-- Team & Sample Row -->
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                            <select
                                v-if="teams.length > 1"
                                v-model="selectedTeamId"
                                class="min-h-[42px] text-xs rounded-xl border-slate-300 py-1.5 px-3 bg-white font-semibold"
                            >
                                <option v-for="t in teams" :key="t.id" :value="t.id">Tim: {{ t.name }}</option>
                            </select>
                            <select
                                v-if="aiConfig?.curated_models?.length"
                                v-model="selectedModel"
                                aria-label="Pilih model AI"
                                class="min-h-[42px] text-xs rounded-xl border-slate-300 py-1.5 px-3 bg-white font-semibold max-w-full sm:max-w-[230px]"
                            >
                                <option v-for="m in aiConfig.curated_models" :key="m.id" :value="m.id">{{ m.label }}</option>
                            </select>
                        </div>

                        <button
                            type="button"
                            @click="loadSample"
                            class="min-h-[40px] inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-xs font-bold text-slate-700 transition cursor-pointer"
                        >
                            <ClipboardPaste class="w-3.5 h-3.5 text-indigo-600" />
                            <span>Muat Contoh Chat</span>
                        </button>
                    </div>

                    <!-- File Upload + Paste Input -->
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                        <div class="rounded-xl border border-dashed border-indigo-300 bg-white p-3.5 flex flex-col justify-between gap-2">
                            <div>
                                <div class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                    <FileSpreadsheet class="w-4 h-4 text-emerald-600" />
                                    <span>Unggah Excel / CSV / TXT</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-1">
                                    Format siap pakai: .xlsx (Tracker Return), .csv, .tsv, atau .txt (maks 10 MB).
                                </p>
                            </div>

                            <input
                                ref="fileInputRef"
                                type="file"
                                accept=".xlsx,.csv,.txt,.tsv"
                                class="hidden"
                                @change="handleFileSelect"
                            />

                            <div v-if="selectedFile" class="flex items-center justify-between gap-2 rounded-lg bg-emerald-50 border border-emerald-200 px-2.5 py-2 text-xs">
                                <span class="font-semibold text-emerald-900 truncate">{{ selectedFile.name }}</span>
                                <button
                                    type="button"
                                    @click="clearFile"
                                    class="text-rose-600 hover:text-rose-800 font-bold shrink-0 cursor-pointer"
                                    title="Hapus file"
                                >
                                    <X class="w-4 h-4" />
                                </button>
                            </div>

                            <button
                                type="button"
                                @click="fileInputRef?.click()"
                                class="min-h-[44px] w-full inline-flex items-center justify-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50/80 hover:bg-indigo-100 text-indigo-800 px-3 py-2 text-xs font-bold transition cursor-pointer"
                            >
                                <Upload class="w-4 h-4" />
                                <span>{{ selectedFile ? 'Ganti File' : 'Pilih File (.xlsx / .csv)' }}</span>
                            </button>
                        </div>

                        <div class="lg:col-span-2">
                            <textarea
                                v-model="rawText"
                                rows="5"
                                placeholder="Atau tempel chat WA / daftar paket return di sini (bisa multi-baris, tabel Excel yang di-copy, atau laporan bebas untuk AI)..."
                                class="w-full h-full min-h-[128px] text-xs rounded-xl border-slate-300 bg-white font-mono focus:border-indigo-500 focus:ring-indigo-500"
                            ></textarea>
                        </div>
                    </div>

                    <!-- Parse Triggers -->
                    <div class="flex flex-wrap items-center justify-between gap-2.5 pt-1">
                        <span class="text-[11px] text-slate-500">
                            Tip: File .xlsx Tracker Return otomatis terbaca dengan <strong>Ekstrak Otomatis / Baca File</strong>. Gunakan <strong>Analisa AI</strong> untuk chat WA acak.
                        </span>
                        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                            <button
                                type="button"
                                @click="runParse('local')"
                                :disabled="parsing || (!rawText.trim() && !selectedFile)"
                                class="flex-1 sm:flex-initial min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white px-4 py-2 text-xs font-bold transition cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="parsing" class="w-4 h-4 animate-spin" />
                                <Zap v-else class="w-4 h-4 text-amber-300" />
                                <span>Ekstrak Otomatis / Baca File</span>
                            </button>
                            <button
                                type="button"
                                @click="runParse('ai')"
                                :disabled="parsing || (!rawText.trim() && !selectedFile)"
                                class="flex-1 sm:flex-initial min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 text-xs font-bold shadow-xs transition cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="parsing" class="w-4 h-4 animate-spin" aria-hidden="true" />
                                <FileText v-else class="w-4 h-4" aria-hidden="true" />
                                <span>Analisa AI</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Parse Status Alert -->
                <div
                    v-if="parseStatus"
                    class="rounded-xl px-4 py-3 text-xs border flex items-start gap-2.5"
                    :class="parseStatus.ok ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-amber-50 border-amber-200 text-amber-900'"
                >
                    <CheckCircle2 v-if="parseStatus.ok" class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
                    <AlertTriangle v-else class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                    <div class="space-y-0.5">
                        <div class="font-bold">
                            Sumber: {{ parseStatus.model_used }}
                            <span v-if="parseStatus.sheet_name" class="font-mono">({{ parseStatus.sheet_name }})</span>
                            • {{ entries.length }} baris terdeteksi
                        </div>
                        <p v-if="parseStatus.ai_error" class="text-[11px] opacity-90">{{ parseStatus.ai_error }}</p>
                    </div>
                </div>

                <!-- Preview Section -->
                <div v-if="entries.length > 0" class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="px-2.5 py-1 rounded-lg bg-slate-100 font-bold text-slate-800">
                                {{ previewSummary.totalRows }} Paket
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-indigo-50 font-bold text-indigo-800">
                                {{ formatBox(previewSummary.totalBox) }} Box
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-rose-50 font-bold text-rose-700 font-mono">
                                Rugi {{ formatFullCurrency(previewSummary.totalLoss) }}
                            </span>
                            <span v-if="previewSummary.linkedCount > 0" class="px-2.5 py-1 rounded-lg bg-emerald-50 font-bold text-emerald-700">
                                {{ previewSummary.linkedCount }} Terhubung Order
                            </span>
                            <span v-if="previewSummary.duplicateCount > 0" class="px-2.5 py-1 rounded-lg bg-amber-100 font-bold text-amber-800">
                                {{ previewSummary.duplicateCount }} Sudah Ada
                            </span>
                        </div>

                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer min-h-[36px]">
                            <input type="checkbox" v-model="skipExisting" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                            <span>Lewati data duplikat otomatis</span>
                        </label>
                    </div>

                    <!-- Desktop Table Preview -->
                    <div class="hidden md:block overflow-x-auto border border-slate-200 rounded-xl">
                        <table class="min-w-full divide-y divide-slate-200 text-xs">
                            <thead class="bg-slate-50 text-[11px] font-bold uppercase text-slate-600">
                                <tr>
                                    <th class="px-2.5 py-2.5 text-left">Customer &amp; Resi</th>
                                    <th class="px-2.5 py-2.5 text-left">Tgl Return</th>
                                    <th class="px-2.5 py-2.5 text-left">Produk &amp; Box</th>
                                    <th class="px-2.5 py-2.5 text-left">PIC &amp; Divisi</th>
                                    <th class="px-2.5 py-2.5 text-right">Ongkir + Balik</th>
                                    <th class="px-2.5 py-2.5 text-left">Alasan &amp; Posisi</th>
                                    <th class="px-2.5 py-2.5 text-center w-12">Hapus</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                <tr
                                    v-for="(row, idx) in entries"
                                    :key="idx"
                                    :class="row.already_exists ? 'bg-amber-50/50' : ''"
                                >
                                    <td class="p-2.5 space-y-1 min-w-[180px]">
                                        <input v-model="row.customer_name" type="text" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2 font-semibold" />
                                        <div class="flex items-center gap-1">
                                            <input v-model="row.tracking_number" type="text" placeholder="Resi..." class="w-full text-[11px] font-mono rounded-lg border-slate-300 py-1 px-2" />
                                        </div>
                                        <div class="flex flex-wrap items-center gap-1 text-[10px]">
                                            <span v-if="row.order_id" class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">
                                                <Link2 class="w-3 h-3" /> Linked Order
                                            </span>
                                            <span v-if="row.already_exists" class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">
                                                Sudah Ada
                                            </span>
                                        </div>
                                    </td>
                                    <td class="p-2.5 space-y-1">
                                        <input v-model="row.return_reported_date" type="date" class="text-[11px] rounded-lg border-slate-300 py-1 px-1.5" />
                                        <input v-model="row.order_date" type="date" class="text-[11px] rounded-lg border-slate-300 py-1 px-1.5 text-slate-500" title="Tgl Order" />
                                    </td>
                                    <td class="p-2.5 space-y-1 min-w-[140px]">
                                        <input v-model="row.product_label" type="text" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2 font-semibold" />
                                        <div class="grid grid-cols-2 gap-1">
                                            <input v-model.number="row.whole_boxes" type="number" step="0.5" min="0" class="text-[11px] font-mono rounded-lg border-slate-300 py-1 px-1.5" title="Box Utuh" />
                                            <input v-model.number="row.sachets" type="number" min="0" class="text-[11px] font-mono rounded-lg border-slate-300 py-1 px-1.5" title="Sachet" />
                                        </div>
                                    </td>
                                    <td class="p-2.5 space-y-1 min-w-[130px]">
                                        <input v-model="row.pic_name" type="text" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2 font-semibold" />
                                        <select v-model="row.division" class="w-full text-[11px] rounded-lg border-slate-300 py-1 px-1.5">
                                            <option v-for="d in options.divisions" :key="d" :value="d">{{ d }}</option>
                                        </select>
                                    </td>
                                    <td class="p-2.5 space-y-1 min-w-[125px]">
                                        <input v-model.number="row.shipping_cost" type="number" min="0" class="w-full text-[11px] font-mono text-right rounded-lg border-slate-300 py-1 px-1.5" title="Ongkir Kirim" />
                                        <input v-model.number="row.return_shipping_cost" type="number" min="0" class="w-full text-[11px] font-mono text-right rounded-lg border-slate-300 py-1 px-1.5" title="Ongkir Balik" />
                                        <div class="text-[10px] text-right font-mono font-bold text-rose-700">{{ formatFullCurrency(rowLoss(row)) }}</div>
                                    </td>
                                    <td class="p-2.5 space-y-1 min-w-[175px]">
                                        <select v-model="row.return_reason" class="w-full text-[11px] rounded-lg border-slate-300 py-1 px-1.5">
                                            <option v-for="rs in options.reasons" :key="rs" :value="rs">{{ rs }}</option>
                                        </select>
                                        <select v-model="row.return_status" class="w-full text-[11px] rounded-lg border-slate-300 py-1 px-1.5">
                                            <option v-for="st in options.statuses" :key="st.key" :value="st.key">{{ st.label }}</option>
                                        </select>
                                    </td>
                                    <td class="p-2.5 text-center">
                                        <button
                                            type="button"
                                            @click="removeEntry(idx)"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer"
                                            aria-label="Hapus baris return"
                                        >
                                            <Trash2 class="w-4 h-4" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile Card Preview -->
                    <div class="md:hidden space-y-3">
                        <div
                            v-for="(row, idx) in entries"
                            :key="idx"
                            class="rounded-xl border p-3.5 space-y-2.5"
                            :class="row.already_exists ? 'bg-amber-50/50 border-amber-200' : 'bg-white border-slate-200'"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded bg-slate-900 text-white text-[11px] font-bold">#{{ idx + 1 }}</span>
                                    <span v-if="row.order_id" class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">Terhubung Order</span>
                                    <span v-if="row.already_exists" class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">Sudah Ada</span>
                                </div>
                                <button
                                    type="button"
                                    @click="removeEntry(idx)"
                                    class="min-h-[36px] min-w-[36px] inline-flex items-center justify-center rounded-lg text-rose-600 hover:bg-rose-50 cursor-pointer"
                                    aria-label="Hapus baris"
                                >
                                    <Trash2 class="w-4 h-4" />
                                </button>
                            </div>
                            <div class="grid grid-cols-1 gap-2">
                                <input v-model="row.customer_name" type="text" placeholder="Nama Customer" class="w-full text-xs rounded-lg border-slate-300 py-2 font-semibold" />
                                <div class="grid grid-cols-2 gap-2">
                                    <input v-model="row.tracking_number" type="text" placeholder="Resi" class="w-full text-xs font-mono rounded-lg border-slate-300 py-2" />
                                    <input v-model="row.return_reported_date" type="date" class="w-full text-xs rounded-lg border-slate-300 py-2" />
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <input v-model="row.product_label" type="text" placeholder="Produk" class="w-full text-xs rounded-lg border-slate-300 py-2" />
                                    <input v-model="row.pic_name" type="text" placeholder="PIC" class="w-full text-xs rounded-lg border-slate-300 py-2" />
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <input v-model.number="row.shipping_cost" type="number" min="0" placeholder="Ongkir Kirim" class="w-full text-xs font-mono rounded-lg border-slate-300 py-2" />
                                    <input v-model.number="row.return_shipping_cost" type="number" min="0" placeholder="Ongkir Balik" class="w-full text-xs font-mono rounded-lg border-slate-300 py-2" />
                                </div>
                                <select v-model="row.return_status" class="w-full text-xs rounded-lg border-slate-300 py-2">
                                    <option v-for="st in options.statuses" :key="st.key" :value="st.key">{{ st.label }}</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-4 sm:px-5 py-3.5 border-t border-slate-200 bg-slate-50 flex flex-wrap items-center justify-end gap-2">
                <button
                    type="button"
                    @click="emit('close')"
                    :disabled="saving"
                    class="min-h-[44px] px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200/70 transition cursor-pointer"
                >
                    Tutup
                </button>
                <button
                    v-if="entries.length > 0"
                    type="button"
                    @click="submitBatch"
                    :disabled="saving"
                    class="min-h-[44px] inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white px-5 py-2 text-xs font-bold shadow-xs transition cursor-pointer disabled:opacity-50"
                >
                    <Loader2 v-if="saving" class="w-4 h-4 animate-spin" />
                    <span>{{ saving ? 'Menyimpan...' : `Simpan ${previewSummary.totalRows} Data Return` }}</span>
                </button>
            </div>
        </div>
    </div>
</template>

