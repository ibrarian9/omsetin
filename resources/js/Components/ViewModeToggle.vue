<script setup lang="ts">
import { LayoutGrid, Table2 } from 'lucide-vue-next';

defineProps<{
    modelValue: 'card' | 'table';
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', value: 'card' | 'table'): void;
}>();
</script>

<template>
    <div
        class="inline-flex items-center rounded-xl bg-slate-100 p-1 border border-slate-200"
        role="group"
        aria-label="Mode tampilan"
    >
        <button
            type="button"
            @click="emit('update:modelValue', 'card')"
            class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-[11px] font-bold transition cursor-pointer"
            :class="modelValue === 'card'
                ? 'bg-white text-indigo-700 shadow-xs ring-1 ring-slate-200/80'
                : 'text-slate-500 hover:text-slate-800'"
        >
            <LayoutGrid class="w-3.5 h-3.5 shrink-0" />
            <span>Kartu</span>
        </button>
        <button
            type="button"
            @click="emit('update:modelValue', 'table')"
            class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-[11px] font-bold transition cursor-pointer"
            :class="modelValue === 'table'
                ? 'bg-white text-indigo-700 shadow-xs ring-1 ring-slate-200/80'
                : 'text-slate-500 hover:text-slate-800'"
        >
            <Table2 class="w-3.5 h-3.5 shrink-0" />
            <span>Tabel</span>
        </button>
    </div>
</template>

