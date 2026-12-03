<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Calendar, Layers, Loader2, Plus, Trash2, X } from 'lucide-vue-next';
import { computeAdSpendTotals, formatCurrency, roundAmount } from '@/utils/number';
import { useEscapeKey } from '@/composables/useEscapeKey';

interface BatchRow {
    team_id: number;
    advertiser_user_id: any;
    metric_date: string;
    ad_platform_id: any;
    spend_before_tax: number;
    tax_percent: number;
    total_chats: number;
}

const props = defineProps<{
    show: boolean;
    teams: any[];
    selectableAdvertisers: any[];
    platforms: any[];
    lockAdvToSelf: boolean;
    defaultTeamId: any;
    defaultAdvertiserId: any;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const batchRows = ref<BatchRow[]>([]);
const batchSubmitting = ref(false);

function buildDefaultRows(days: number) {
    const teamId = props.defaultTeamId || props.teams[0]?.id;
    const advId = props.defaultAdvertiserId || null;
    const platformId = props.platforms[0]?.id || null;
    const today = new Date();
    const list: BatchRow[] = [];

    for (let i = 0; i < days; i++) {
        const d = new Date(today);
        d.setDate(d.getDate() - i);
        list.push({
            team_id: teamId,
            advertiser_user_id: advId,
            metric_date: d.toISOString().split('T')[0],
            ad_platform_id: platformId,
            spend_before_tax: 0,
            tax_percent: 1,
            total_chats: 0,
        });
    }
    return list;
}

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen && (batchRows.value.length === 0 || props.lockAdvToSelf)) {
            batchRows.value = buildDefaultRows(3);
        }
    }
);

function generateLastDays(days: number) {
    batchRows.value = buildDefaultRows(days);
}

function addBatchRow() {
    const teamId = props.defaultTeamId || props.teams[0]?.id;
    const advId = props.defaultAdvertiserId || null;
    const platformId = props.platforms[0]?.id || null;
    const lastDate = batchRows.value.length > 0
        ? new Date(batchRows.value[batchRows.value.length - 1].metric_date)
        : new Date();
    lastDate.setDate(lastDate.getDate() - 1);

    batchRows.value.push({
        team_id: teamId,
        advertiser_user_id: advId,
        metric_date: lastDate.toISOString().split('T')[0],
        ad_platform_id: platformId,
        spend_before_tax: 0,
        tax_percent: 1,
        total_chats: 0,
    });
}

function removeBatchRow(index: number) {
    batchRows.value.splice(index, 1);
}

const batchSummary = computed(() => {
    let totalBeforeTax = 0;
    let totalSpend = 0;
    let totalChats = 0;
    for (const r of batchRows.value) {
        const calc = computeAdSpendTotals(r.spend_before_tax, r.tax_percent, r.total_chats);
        totalBeforeTax += Number(r.spend_before_tax || 0);
        totalSpend += calc.totalSpend;
        totalChats += Number(r.total_chats || 0);
    }
    return {
        totalBeforeTax: roundAmount(totalBeforeTax),
        totalSpend: roundAmount(totalSpend),
        totalChats,
        avgCpl: totalChats > 0 ? roundAmount(totalSpend / totalChats) : 0,
    };
});

function submitBatch() {
    if (batchRows.value.length === 0 || batchSubmitting.value) return;
    batchSubmitting.value = true;
    router.post(
        route('ads.daily-analysis.batch-store'),
        { entries: batchRows.value },
        {
            onSuccess: () => emit('close'),
            onFinish: () => {
                batchSubmitting.value = false;
            },
        }
    );
}

useEscapeKey(() => {
    if (props.show && !batchSubmitting.value) emit('close');
});
</script>

<template>
    <div
        v-if="show"
        @click.self="!batchSubmitting && emit('close')"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4"
    >
        <div class="bg-white w-full max-w-6xl max-h-[90vh] flex flex-col rounded-2xl shadow-2xl overflow-hidden animate-fadeIn">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-slate-50/70">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 ring-1 ring-inset ring-emerald-600/20 uppercase tracking-wide">
                            <Layers class="w-3 h-3 text-emerald-600" />
                            <span>Batch Mode</span>
                        </span>
                        <h3 class="text-base font-bold text-slate-900">Input Batch Spend Iklan &amp; Metrik Chat</h3>
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Input cepat banyak tanggal sekaligus untuk analisa performa harian &amp; sinkronisasi snapshot finansial
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        @click="generateLastDays(7)"
                        type="button"
                        class="px-2.5 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg shadow-xs transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <Calendar class="w-3.5 h-3.5 text-slate-500" />
                        <span>7 Hari Terakhir</span>
                    </button>
                    <button
                        @click="generateLastDays(14)"
                        type="button"
                        class="px-2.5 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-lg shadow-xs transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <Calendar class="w-3.5 h-3.5 text-slate-500" />
                        <span>14 Hari Terakhir</span>
                    </button>
                    <button
                        @click="addBatchRow"
                        type="button"
                        class="px-3 py-1.5 text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 rounded-lg transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <Plus class="w-3.5 h-3.5 text-indigo-600" />
                        <span>Tambah Baris</span>
                    </button>
                    <button type="button" @click="emit('close')" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition ml-2 cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>
            </div>

            <div class="flex-1 overflow-auto p-4">
                <table class="w-full text-left text-xs text-slate-600 border-collapse">
                    <thead class="bg-slate-100 text-[11px] font-semibold uppercase text-slate-600 sticky top-0 z-10 shadow-sm">
                        <tr>
                            <th class="p-2 text-center w-10">#</th>
                            <th class="p-2 min-w-[140px]">Advertiser</th>
                            <th class="p-2 min-w-[130px]">Tanggal</th>
                            <th class="p-2 min-w-[120px]">Platform</th>
                            <th class="p-2 min-w-[150px] text-right">Spend Harian &bull; Rp</th>
                            <th class="p-2 w-24 text-center">PPN (%)</th>
                            <th class="p-2 min-w-[130px] text-right">Total (+PPN)</th>
                            <th class="p-2 w-24 text-center">Chat Leads</th>
                            <th class="p-2 min-w-[100px] text-right">Biaya/Chat</th>
                            <th class="p-2 text-center w-12">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="(row, idx) in batchRows" :key="idx" class="hover:bg-slate-50 transition">
                            <td class="p-2 text-center text-slate-400 font-mono">{{ idx + 1 }}</td>
                            <td class="p-2">
                                <select
                                    v-model="row.advertiser_user_id"
                                    :disabled="lockAdvToSelf"
                                    class="w-full text-xs rounded-lg border-slate-300 py-1 px-2 disabled:bg-slate-100 disabled:text-slate-700"
                                >
                                    <option v-if="!lockAdvToSelf" :value="null">Umum / Tim</option>
                                    <option v-for="adv in selectableAdvertisers" :key="adv.id" :value="adv.id">{{ adv.name }}</option>
                                </select>
                            </td>
                            <td class="p-2">
                                <input type="date" v-model="row.metric_date" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2" required />
                            </td>
                            <td class="p-2">
                                <select v-model="row.ad_platform_id" class="w-full text-xs rounded-lg border-slate-300 py-1 px-2">
                                    <option :value="null">Default / Meta</option>
                                    <option v-for="p in platforms" :key="p.id" :value="p.id">{{ p.name }}</option>
                                </select>
                            </td>
                            <td class="p-2">
                                <input type="number" v-model.number="row.spend_before_tax" step="1000" min="0" class="w-full text-xs text-right rounded-lg border-slate-300 py-1 px-2 font-mono" />
                            </td>
                            <td class="p-2">
                                <input type="number" v-model.number="row.tax_percent" step="0.1" min="0" class="w-full text-xs text-center rounded-lg border-slate-300 py-1 px-1 font-mono" />
                            </td>
                            <td class="p-2 text-right font-bold text-slate-900 font-mono">
                                {{ formatCurrency(computeAdSpendTotals(row.spend_before_tax, row.tax_percent, row.total_chats).totalSpend) }}
                            </td>
                            <td class="p-2">
                                <input type="number" v-model.number="row.total_chats" min="0" class="w-full text-xs text-center rounded-lg border-slate-300 py-1 px-1 font-mono font-bold text-indigo-600" />
                            </td>
                            <td class="p-2 text-right font-semibold text-slate-700 font-mono">
                                {{ formatCurrency(computeAdSpendTotals(row.spend_before_tax, row.tax_percent, row.total_chats).cpl) }}
                            </td>
                            <td class="p-2 text-center">
                                <button
                                    @click="removeBatchRow(idx)"
                                    type="button"
                                    title="Hapus baris"
                                    class="p-1 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition inline-flex items-center justify-center cursor-pointer"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="batchRows.length === 0">
                            <td colspan="10" class="text-center py-8 text-slate-400">
                                Tidak ada baris. Klik tombol Tambah Baris atau 7 Hari Terakhir di atas.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-200 bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="flex flex-wrap items-center gap-4 text-xs">
                    <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                        <span class="text-slate-400 mr-1.5">Total Baris:</span>
                        <span class="font-bold text-slate-800">{{ batchRows.length }} Hari</span>
                    </div>
                    <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                        <span class="text-slate-400 mr-1.5">Total Spend Harian:</span>
                        <span class="font-bold text-slate-800 font-mono">{{ formatCurrency(batchSummary.totalBeforeTax) }}</span>
                    </div>
                    <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                        <span class="text-slate-400 mr-1.5">Total (+PPN):</span>
                        <span class="font-bold text-emerald-700 font-mono">{{ formatCurrency(batchSummary.totalSpend) }}</span>
                    </div>
                    <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                        <span class="text-slate-400 mr-1.5">Total Leads Chat:</span>
                        <span class="font-bold text-indigo-700 font-mono">{{ batchSummary.totalChats }}</span>
                    </div>
                    <div class="bg-white px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                        <span class="text-slate-400 mr-1.5">Rata-rata CPL:</span>
                        <span class="font-bold text-slate-800 font-mono">{{ formatCurrency(batchSummary.avgCpl) }}</span>
                    </div>
                </div>

                <div class="flex items-center gap-2 self-end sm:self-auto">
                    <button
                        type="button"
                        @click="emit('close')"
                        class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-200 rounded-xl transition cursor-pointer"
                    >
                        Tutup
                    </button>
                    <button
                        type="button"
                        @click="submitBatch"
                        :disabled="batchSubmitting || batchRows.length === 0"
                        class="px-5 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-xl shadow transition flex items-center gap-2 cursor-pointer"
                    >
                        <Loader2 v-if="batchSubmitting" class="w-4 h-4 animate-spin" />
                        <span>Simpan Semua ({{ batchRows.length }} Data)</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

