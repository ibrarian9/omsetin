<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { AlertTriangle, CheckCircle2, ClipboardPaste, FileText, Loader2, Trash2, X, Zap } from 'lucide-vue-next';
import { computeAdSpendTotals, formatCurrency, roundAmount } from '@/utils/number';
import { useEscapeKey } from '@/composables/useEscapeKey';

const props = defineProps<{
    show: boolean;
    teams: any[];
    selectableAdvertisers: any[];
    platforms: any[];
    lockAdvToSelf: boolean;
    defaultTeamId: any;
    defaultAdvertiserId: any;
    aiConfig?: {
        default_model: string;
        curated_models: Array<{ id: string; label: string }>;
    };
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const aiRawText = ref('');
const aiParsing = ref(false);
const aiSaving = ref(false);
const aiTeamId = ref<any>(props.defaultTeamId || props.teams[0]?.id || '');
const aiDefaultAdvId = ref<any>(props.defaultAdvertiserId || '');
const aiDefaultPlatformId = ref<any>(props.platforms[0]?.id || '');
const aiDefaultTaxPercent = ref<number>(1);
const aiSelectedModel = ref<string>(props.aiConfig?.default_model || 'ag/gemini-2.5-flash');
const aiEntries = ref<any[]>([]);
const aiParseStatus = ref<{
    ok: boolean;
    source: string;
    used_fallback: boolean;
    model_used: string;
    ai_error?: string | null;
} | null>(null);

const sampleSpendChat = `Report iklan dan chat Aziz 

Tanggal : 1November 2026
Total spend iklan  :  1.477.480
Total chat : 15

Tanggal : 2 November 2026
Total spend iklan  :  2.341.189
Total chat : 21`;

watch(
    () => props.show,
    (isOpen) => {
        if (!isOpen) return;
        aiTeamId.value = props.defaultTeamId || props.teams[0]?.id || '';
        aiDefaultAdvId.value = props.defaultAdvertiserId || '';
        aiDefaultPlatformId.value = props.platforms[0]?.id || '';
        aiParseStatus.value = null;
    }
);

function loadSampleSpendChat() {
    aiRawText.value = sampleSpendChat;
}

async function runAiSpendParse(mode: 'local' | 'ai') {
    if (!aiRawText.value.trim() || aiParsing.value) return;
    aiParsing.value = true;
    aiParseStatus.value = null;
    try {
        const res = await axios.post(route('ads.daily-analysis.parse'), {
            raw_text: aiRawText.value,
            mode,
            model: aiSelectedModel.value,
            team_id: aiTeamId.value || undefined,
            default_advertiser_user_id: aiDefaultAdvId.value || undefined,
            default_ad_platform_id: aiDefaultPlatformId.value || undefined,
            default_tax_percent: aiDefaultTaxPercent.value,
        });
        aiEntries.value = res.data?.entries || [];
        aiParseStatus.value = {
            ok: Boolean(res.data?.ok),
            source: res.data?.source || mode,
            used_fallback: Boolean(res.data?.used_fallback),
            model_used: res.data?.model_used || aiSelectedModel.value,
            ai_error: res.data?.ai_error || null,
        };
    } catch (err: any) {
        aiParseStatus.value = {
            ok: false,
            source: 'error',
            used_fallback: false,
            model_used: aiSelectedModel.value,
            ai_error: err?.response?.data?.message || err?.message || 'Gagal membaca teks spend iklan.',
        };
    } finally {
        aiParsing.value = false;
    }
}

function removeAiEntry(idx: number) {
    aiEntries.value.splice(idx, 1);
}

const aiEntriesSummary = computed(() => {
    let totalBeforeTax = 0;
    let totalSpend = 0;
    let totalChats = 0;
    let conflictCount = 0;
    for (const r of aiEntries.value) {
        const calc = computeAdSpendTotals(r.spend_before_tax, r.tax_percent, r.total_chats);
        totalBeforeTax += Number(r.spend_before_tax || 0);
        totalSpend += calc.totalSpend;
        totalChats += Number(r.total_chats || 0);
        if (r.already_exists) conflictCount++;
    }
    return {
        totalBeforeTax: roundAmount(totalBeforeTax),
        totalSpend: roundAmount(totalSpend),
        totalChats,
        avgCpl: totalChats > 0 ? roundAmount(totalSpend / totalChats) : 0,
        conflictCount,
    };
});

function saveAiEntriesBatch() {
    if (aiEntries.value.length === 0 || aiSaving.value) return;
    aiSaving.value = true;
    router.post(
        route('ads.daily-analysis.batch-store'),
        { entries: aiEntries.value },
        {
            onSuccess: () => {
                aiEntries.value = [];
                aiRawText.value = '';
                aiParseStatus.value = null;
                emit('close');
            },
            onFinish: () => {
                aiSaving.value = false;
            },
        }
    );
}

useEscapeKey(() => {
    if (props.show && !aiParsing.value && !aiSaving.value) emit('close');
});
</script>

<template>
    <div
        v-if="show"
        @click.self="!aiParsing && !aiSaving && emit('close')"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/65 backdrop-blur-sm p-4"
    >
        <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-6xl max-h-[92vh] flex flex-col overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-50 gap-3">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                        <FileText class="w-4 h-4 text-indigo-600" aria-hidden="true" />
                        <span>Input Spend Iklan Massal (Paste Chat WA &amp; AI)</span>
                    </h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Tempel laporan chat WA multi-hari sekaligus (contoh: Report iklan dan chat Aziz), klik Ekstrak Otomatis atau Analisa AI, lalu simpan batch.
                    </p>
                </div>
                <button type="button" @click="emit('close')" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition cursor-pointer">
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="flex-1 overflow-auto p-5 space-y-5">
                <div class="bg-slate-50/70 border border-slate-200 rounded-2xl p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <select v-if="teams.length > 1" v-model="aiTeamId" class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold">
                                <option v-for="t in teams" :key="t.id" :value="t.id">Tim: {{ t.name }}</option>
                            </select>

                            <select
                                v-model="aiDefaultAdvId"
                                :disabled="lockAdvToSelf"
                                class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold disabled:bg-slate-100 disabled:text-slate-700"
                            >
                                <option v-if="!lockAdvToSelf" value="">Adv Default: Deteksi Otomatis</option>
                                <option v-for="adv in selectableAdvertisers" :key="adv.id" :value="adv.id">
                                    Adv: {{ adv.name }}
                                </option>
                            </select>

                            <select v-model="aiDefaultPlatformId" class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold">
                                <option v-for="p in platforms" :key="p.id" :value="p.id">Platform: {{ p.name }}</option>
                            </select>

                            <div class="inline-flex items-center gap-1 bg-white border border-slate-300 rounded-xl px-2.5 py-1">
                                <span class="text-[11px] text-slate-500 font-semibold">PPN Default:</span>
                                <input type="number" step="0.1" min="0" max="100" v-model.number="aiDefaultTaxPercent" class="w-12 text-xs text-center font-mono font-bold border-0 p-0 focus:ring-0" />
                                <span class="text-[11px] font-bold text-slate-600">%</span>
                            </div>

                            <select v-model="aiSelectedModel" class="text-xs rounded-xl border-slate-300 py-1.5 px-2.5 bg-white font-semibold max-w-[230px]">
                                <option v-for="m in (aiConfig?.curated_models || [])" :key="m.id" :value="m.id">
                                    AI: {{ m.id }}
                                </option>
                            </select>
                        </div>

                        <button
                            type="button"
                            @click="loadSampleSpendChat"
                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-xs font-semibold text-slate-700 cursor-pointer"
                        >
                            <ClipboardPaste class="w-3.5 h-3.5 text-indigo-600" />
                            <span>Isi Contoh Chat</span>
                        </button>
                    </div>

                    <textarea
                        v-model="aiRawText"
                        rows="6"
                        placeholder="Tempel laporan spend iklan &amp; chat WA di sini (bisa banyak tanggal dan beberapa advertiser sekaligus)..."
                        class="w-full text-xs font-mono rounded-xl border-slate-300 bg-white focus:border-indigo-500 focus:ring-indigo-500 p-3 leading-relaxed"
                    ></textarea>

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[11px] text-slate-500">
                            <strong>Tips:</strong> Format rapi seperti <em>Report iklan dan chat Aziz</em> cukup pakai <strong>Ekstrak Otomatis</strong> (instan &amp; gratis). Format bebas/acak pakai <strong>Analisa dengan AI</strong>.
                        </span>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="runAiSpendParse('local')"
                                :disabled="aiParsing || !aiRawText.trim()"
                                class="px-4 py-2 text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                            >
                                <Zap class="w-3.5 h-3.5" />
                                <span>Ekstrak Otomatis</span>
                            </button>
                            <button
                                type="button"
                                @click="runAiSpendParse('ai')"
                                :disabled="aiParsing || !aiRawText.trim()"
                                class="min-h-[42px] md:min-h-0 px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="aiParsing" class="w-4 h-4 animate-spin" aria-hidden="true" />
                                <FileText v-else class="w-4 h-4" aria-hidden="true" />
                                <span>{{ aiParsing ? 'Membaca Laporan...' : 'Analisa dengan AI' }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div
                    v-if="aiParseStatus"
                    class="p-3 rounded-xl border text-xs font-medium flex items-center gap-2"
                    :class="aiParseStatus.used_fallback || !aiParseStatus.ok
                        ? 'bg-amber-50 border-amber-200 text-amber-800'
                        : 'bg-emerald-50 border-emerald-200 text-emerald-800'"
                >
                    <AlertTriangle v-if="aiParseStatus.used_fallback || !aiParseStatus.ok" class="w-4 h-4 text-amber-600 shrink-0" />
                    <CheckCircle2 v-else class="w-4 h-4 text-emerald-600 shrink-0" />
                    <div>
                        <span v-if="aiParseStatus.used_fallback">
                            Mode AI fallback ke Parser Lokal ({{ aiParseStatus.ai_error }}). Berhasil mengekstrak <strong>{{ aiEntries.length }}</strong> entri tanggal.
                        </span>
                        <span v-else-if="aiParseStatus.ok">
                            Berhasil mengekstrak <strong>{{ aiEntries.length }}</strong> entri spend iklan menggunakan <strong>{{ aiParseStatus.model_used }}</strong>. Periksa &amp; edit jika perlu sebelum disimpan.
                        </span>
                        <span v-else>
                            {{ aiParseStatus.ai_error }}
                        </span>
                    </div>
                </div>

                <div v-if="aiEntries.length > 0" class="border border-slate-200 rounded-2xl overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs text-slate-600 border-collapse">
                            <thead class="bg-slate-100 text-[11px] font-semibold uppercase text-slate-600">
                                <tr>
                                    <th class="p-2.5 text-center w-10">#</th>
                                    <th class="p-2.5 min-w-[150px]">Advertiser</th>
                                    <th class="p-2.5 min-w-[135px]">Tanggal</th>
                                    <th class="p-2.5 min-w-[130px]">Platform</th>
                                    <th class="p-2.5 min-w-[140px] text-right">Spend (Sblm PPN)</th>
                                    <th class="p-2.5 w-20 text-center">PPN %</th>
                                    <th class="p-2.5 min-w-[130px] text-right">Total (+PPN)</th>
                                    <th class="p-2.5 w-24 text-center">Total Chat</th>
                                    <th class="p-2.5 min-w-[100px] text-right">CPL</th>
                                    <th class="p-2.5 text-center w-12">Hapus</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                <tr v-for="(row, idx) in aiEntries" :key="idx" class="hover:bg-slate-50">
                                    <td class="p-2 text-center font-mono text-slate-400">{{ idx + 1 }}</td>
                                    <td class="p-2">
                                        <select
                                            v-model="row.advertiser_user_id"
                                            :disabled="lockAdvToSelf"
                                            class="w-full text-xs rounded-lg border-slate-300 py-1 px-2 disabled:bg-slate-100"
                                        >
                                            <option v-if="!lockAdvToSelf" :value="null">Umum / Tim</option>
                                            <option v-for="adv in selectableAdvertisers" :key="adv.id" :value="adv.id">{{ adv.name }}</option>
                                        </select>
                                        <div v-if="row.already_exists" class="text-[10px] font-bold text-amber-700 mt-0.5">
                                            {{ lockAdvToSelf ? 'Tanggal sudah ada (terkunci Adv)' : 'Sudah ada -> akan update' }}
                                        </div>
                                    </td>
                                    <td class="p-2">
                                        <input type="date" v-model="row.metric_date" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2" />
                                    </td>
                                    <td class="p-2">
                                        <select v-model="row.ad_platform_id" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2">
                                            <option v-for="p in platforms" :key="p.id" :value="p.id">{{ p.name }}</option>
                                        </select>
                                    </td>
                                    <td class="p-2">
                                        <input type="number" min="0" step="1000" v-model.number="row.spend_before_tax" class="w-full text-xs text-right rounded-lg border-slate-300 py-1 px-2 font-mono font-bold" />
                                    </td>
                                    <td class="p-2">
                                        <input type="number" min="0" step="0.1" v-model.number="row.tax_percent" class="w-full text-xs text-center rounded-lg border-slate-300 py-1 px-1 font-mono" />
                                    </td>
                                    <td class="p-2 text-right font-mono font-bold text-emerald-700">
                                        {{ formatCurrency(computeAdSpendTotals(row.spend_before_tax, row.tax_percent, row.total_chats).totalSpend) }}
                                    </td>
                                    <td class="p-2">
                                        <input type="number" min="0" v-model.number="row.total_chats" class="w-full text-xs text-center rounded-lg border-slate-300 py-1 px-1 font-mono font-bold text-indigo-700" />
                                    </td>
                                    <td class="p-2 text-right font-mono font-semibold text-slate-700">
                                        {{ formatCurrency(computeAdSpendTotals(row.spend_before_tax, row.tax_percent, row.total_chats).cpl) }}
                                    </td>
                                    <td class="p-2 text-center">
                                        <button type="button" @click="removeAiEntry(idx)" class="p-1 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer">
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="p-4 border-t border-slate-200 bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3 text-xs">
                    <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200">
                        <span class="text-slate-400 mr-1">Total Baris:</span>
                        <strong class="text-slate-800">{{ aiEntries.length }} Hari</strong>
                    </div>
                    <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200">
                        <span class="text-slate-400 mr-1">Spend (+PPN):</span>
                        <strong class="font-mono text-emerald-700">{{ formatCurrency(aiEntriesSummary.totalSpend) }}</strong>
                    </div>
                    <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200">
                        <span class="text-slate-400 mr-1">Total Chat:</span>
                        <strong class="font-mono text-indigo-700">{{ aiEntriesSummary.totalChats }}</strong>
                    </div>
                    <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200">
                        <span class="text-slate-400 mr-1">Rata-rata CPL:</span>
                        <strong class="font-mono text-slate-800">{{ formatCurrency(aiEntriesSummary.avgCpl) }}</strong>
                    </div>
                </div>

                <div class="flex items-center gap-2 self-end sm:self-auto">
                    <button type="button" @click="emit('close')" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-200 rounded-xl transition cursor-pointer">
                        Tutup
                    </button>
                    <button
                        type="button"
                        @click="saveAiEntriesBatch"
                        :disabled="aiSaving || aiEntries.length === 0"
                        class="px-5 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-xl shadow transition flex items-center gap-2 cursor-pointer"
                    >
                        <Loader2 v-if="aiSaving" class="w-4 h-4 animate-spin" />
                        <span>Simpan Semua ke Spend Iklan ({{ aiEntries.length }} Data)</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

