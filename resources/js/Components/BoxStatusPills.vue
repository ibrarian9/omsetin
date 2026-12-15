<script setup lang="ts">
import { formatBox } from '@/utils/number';

withDefaults(
    defineProps<{
        delivered?: number | null;
        inProcess?: number | null;
        returned?: number | null;
        compact?: boolean;
        align?: 'left' | 'center' | 'right';
    }>(),
    {
        delivered: 0,
        inProcess: 0,
        returned: 0,
        compact: false,
        align: 'left',
    }
);
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-1"
        :class="align === 'center' ? 'justify-center' : align === 'right' ? 'justify-end' : 'justify-start'"
    >
        <span
            class="inline-flex items-center gap-1 rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 font-bold whitespace-nowrap"
            :class="compact ? 'px-1.5 py-0.5 text-[10px]' : 'px-2 py-0.5 text-[11px]'"
            title="Box berhasil terkirim"
        >
            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
            <span>{{ compact ? 'Kirim' : 'Terkirim' }}: {{ formatBox(delivered || 0) }}</span>
        </span>
        <span
            class="inline-flex items-center gap-1 rounded-full bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20 font-bold whitespace-nowrap"
            :class="compact ? 'px-1.5 py-0.5 text-[10px]' : 'px-2 py-0.5 text-[11px]'"
            title="Box masih dalam proses (dalam proses, proses cair, bermasalah)"
        >
            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
            <span>Proses: {{ formatBox(inProcess || 0) }}</span>
        </span>
        <span
            class="inline-flex items-center gap-1 rounded-full bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20 font-bold whitespace-nowrap"
            :class="compact ? 'px-1.5 py-0.5 text-[10px]' : 'px-2 py-0.5 text-[11px]'"
            title="Box return"
        >
            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
            <span>Return: {{ formatBox(returned || 0) }}</span>
        </span>
    </div>
</template>

