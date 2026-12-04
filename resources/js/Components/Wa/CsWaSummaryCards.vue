<script setup lang="ts">
import { formatDate } from '@/utils/date';

defineProps<{
    sessionStatusMeta: { label: string; badgeClass: string };
    statusHintDotClass: string;
    csPhone: string | null;
    waSummary: {
        withIdCount: number;
        withoutIdCount: number;
        uniqueIdCount: number;
    };
    filters: {
        start_date: string;
        end_date: string;
    };
    effectiveStartDate?: string;
    effectiveEndDate?: string;
}>();
</script>

<template>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-2xl border border-slate-300/90 border-t-4 border-t-emerald-500 bg-white p-4 cursor-default select-none">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Status WA CS</div>
            <div class="mt-2">
                <span
                    class="inline-flex items-center gap-2 px-2.5 py-1 rounded-lg border border-dashed text-xs font-bold"
                    :class="sessionStatusMeta.badgeClass"
                >
                    <span class="w-2 h-2 rounded-full" :class="statusHintDotClass"></span>
                    {{ sessionStatusMeta.label }}
                </span>
            </div>
            <div class="text-xs font-mono text-slate-600 mt-2">
                No HP: <strong>{{ csPhone || '-' }}</strong>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-300/90 border-t-4 border-t-indigo-600 bg-white p-4 cursor-default select-none">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">ID Valid (Terbaru/Hari)</div>
            <div class="text-2xl font-black font-mono text-indigo-700 mt-1">
                {{ (waSummary?.withIdCount || 0).toLocaleString('id-ID') }}
            </div>
            <div class="text-[11px] text-slate-500 mt-1">
                <strong>{{ (waSummary?.uniqueIdCount || 0).toLocaleString('id-ID') }}</strong> ID unik ({{ formatDate(effectiveStartDate || filters.start_date) }} &ndash; {{ formatDate(effectiveEndDate || filters.end_date) }})
            </div>
        </div>

        <div class="rounded-2xl border border-slate-300/90 border-t-4 border-t-amber-500 bg-white p-4 cursor-default select-none">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Chat Diabaikan</div>
            <div class="text-2xl font-black font-mono text-amber-700 mt-1">
                {{ (waSummary?.withoutIdCount || 0).toLocaleString('id-ID') }}
            </div>
            <div class="text-[11px] text-slate-500 mt-1">
                Tanpa ID / Nomor HP / bukan ID valid
            </div>
        </div>
    </div>
</template>

