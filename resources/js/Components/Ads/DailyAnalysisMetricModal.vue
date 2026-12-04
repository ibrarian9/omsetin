<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import { computeAdSpendTotals, formatCurrency } from '@/utils/number';
import { todayJakartaYmd } from '@/utils/date';
import { useEscapeKey } from '@/composables/useEscapeKey';

const props = defineProps<{
    show: boolean;
    teams: any[];
    selectableAdvertisers: any[];
    platforms: any[];
    lockAdvToSelf: boolean;
    initialPayload: {
        team_id: any;
        advertiser_user_id: any;
        metric_date: string;
        ad_platform_id: any;
        spend_before_tax: number;
        tax_percent: number;
        total_chats: number;
    } | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const form = useForm({
    team_id: props.teams[0]?.id || '',
    advertiser_user_id: '' as any,
    metric_date: todayJakartaYmd(),
    ad_platform_id: props.platforms[0]?.id || '',
    spend_before_tax: 0,
    tax_percent: 1,
    total_chats: 0,
});

watch(
    () => [props.show, props.initialPayload] as const,
    ([isOpen, payload]) => {
        if (!isOpen || !payload) return;
        form.team_id = payload.team_id;
        form.advertiser_user_id = payload.advertiser_user_id;
        form.metric_date = payload.metric_date;
        form.ad_platform_id = payload.ad_platform_id;
        form.spend_before_tax = payload.spend_before_tax;
        form.tax_percent = payload.tax_percent;
        form.total_chats = payload.total_chats;
    },
    { immediate: true }
);

const preview = computed(() =>
    computeAdSpendTotals(form.spend_before_tax, form.tax_percent, form.total_chats)
);

function submitMetric() {
    form.post(route('ads.daily-analysis.store'), {
        onSuccess: () => emit('close'),
    });
}

useEscapeKey(() => {
    if (props.show && !form.processing) emit('close');
});
</script>

<template>
    <div
        v-if="show"
        @click.self="!form.processing && emit('close')"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
    >
        <div class="bg-white w-full max-w-lg rounded-2xl p-6 shadow-2xl space-y-4">
            <div class="flex justify-between items-center border-b pb-3">
                <h3 class="text-base font-bold text-slate-900">Input / Edit Iklan &amp; Chat Harian</h3>
                <button type="button" @click="emit('close')" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition cursor-pointer">
                    <X class="w-5 h-5" />
                </button>
            </div>

            <form @submit.prevent="submitMetric" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Tim *</label>
                        <select v-model="form.team_id" class="w-full text-xs rounded-lg border-slate-300 py-2">
                            <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            Advertiser *
                            <span v-if="lockAdvToSelf" class="text-[10px] text-indigo-600 font-bold ml-1">(Akun Anda)</span>
                        </label>
                        <select
                            v-model="form.advertiser_user_id"
                            :disabled="lockAdvToSelf"
                            class="w-full text-xs rounded-lg border-slate-300 py-2 disabled:bg-slate-100 disabled:text-slate-700"
                        >
                            <option v-if="!lockAdvToSelf" value="">Umum / Tim</option>
                            <option v-for="adv in selectableAdvertisers" :key="adv.id" :value="adv.id">{{ adv.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal *</label>
                        <input type="date" v-model="form.metric_date" class="w-full text-xs rounded-lg border-slate-300 py-2" required />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Spend Harian &bull; Rp *</label>
                        <input type="number" v-model="form.spend_before_tax" min="0" class="w-full text-xs rounded-lg border-slate-300 py-2 font-mono" required />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">PPN Iklan &bull; % *</label>
                        <input type="number" step="0.01" min="0" v-model="form.tax_percent" class="w-full text-xs rounded-lg border-slate-300 py-2 font-mono" required />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Total Chat Leads Masuk *</label>
                        <input type="number" min="0" v-model="form.total_chats" class="w-full text-xs rounded-lg border-slate-300 py-2 font-mono" required />
                    </div>
                </div>

                <div class="bg-slate-50 p-3 rounded-xl border border-slate-200 text-xs space-y-1">
                    <div class="flex justify-between text-slate-600">
                        <span>PPN Iklan &bull; {{ form.tax_percent }}%:</span>
                        <span class="font-semibold">{{ formatCurrency(preview.taxAmount) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-900 font-bold">
                        <span>Total Spend Iklan + PPN:</span>
                        <span>{{ formatCurrency(preview.totalSpend) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-600">
                        <span>Biaya per Chat (CPL):</span>
                        <span class="font-semibold">{{ formatCurrency(preview.cpl) }}</span>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="emit('close')" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-lg cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" :disabled="form.processing" class="px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg shadow cursor-pointer">
                        Simpan Data
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

