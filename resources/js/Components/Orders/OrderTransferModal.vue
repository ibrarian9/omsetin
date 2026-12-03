<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import { formatFullCurrency } from '@/utils/chart';
import { useEscapeKey } from '@/composables/useEscapeKey';

const props = defineProps<{
    show: boolean;
    targetOrders: any[];
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'success'): void;
    (e: 'processing-change', busy: boolean): void;
}>();

const form = useForm({
    order_ids: [] as number[],
    transfer_reference: '',
    notes: '',
});

const targetLabel = computed(() => {
    const orders = props.targetOrders || [];
    if (orders.length === 0) return '';
    const advNames = Array.from(new Set(orders.map((o) => o.advertiser?.name || 'JD')));
    return `${orders.length} paket (${advNames.join(', ')})`;
});

const targetAmount = computed(() =>
    (props.targetOrders || []).reduce((sum, o) => sum + Number(o.gross_profit || 0), 0)
);

watch(
    () => [props.show, props.targetOrders] as const,
    ([isOpen, orders]) => {
        if (!isOpen) return;
        form.clearErrors();
        form.order_ids = (orders || []).map((o) => Number(o.id));
        form.transfer_reference = '';
        form.notes = '';
    }
);

watch(
    () => form.processing,
    (busy) => emit('processing-change', busy)
);

useEscapeKey(() => {
    if (props.show && !form.processing) {
        emit('close');
    }
});

function submit() {
    if (form.order_ids.length === 0 || form.processing) return;
    form.post(route('orders.mark-transferred'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            emit('success');
            emit('close');
        },
    });
}
</script>

<template>
    <div
        v-if="show"
        @click.self="!form.processing && emit('close')"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
    >
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-emerald-50">
                <h3 class="text-sm font-bold text-emerald-900">Catat Pencairan Dana JD (Tandai Cair)</h3>
                <button type="button" @click="emit('close')" :disabled="form.processing" class="p-1 text-slate-400 hover:text-slate-700 rounded-lg cursor-pointer">
                    <X class="w-4 h-4" />
                </button>
            </div>

            <form @submit.prevent="submit" class="p-5 space-y-4 text-xs">
                <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 text-emerald-900 space-y-1">
                    <div>Target: <strong>{{ targetLabel }}</strong></div>
                    <div>Nominal Profit: <strong class="font-mono text-sm">{{ formatFullCurrency(targetAmount) }}</strong></div>
                </div>

                <div v-if="form.errors.order_ids" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-semibold">
                    {{ form.errors.order_ids }}
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nomor Referensi / Bukti Transfer (Opsional)</label>
                    <input
                        type="text"
                        v-model="form.transfer_reference"
                        placeholder="cth: TRF-BCA-2611-001"
                        class="w-full text-xs rounded-xl border-slate-300 py-2 px-3 font-mono"
                    />
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Catatan (Opsional)</label>
                    <input
                        type="text"
                        v-model="form.notes"
                        placeholder="cth: Konfirmasi pencairan via WhatsApp"
                        class="w-full text-xs rounded-xl border-slate-300 py-2 px-3"
                    />
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="emit('close')" :disabled="form.processing" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold cursor-pointer">
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-xs cursor-pointer disabled:opacity-50"
                    >
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Tandai Cair' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

