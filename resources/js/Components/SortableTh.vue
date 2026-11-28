<script setup lang="ts">
import { computed } from 'vue';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-vue-next';

const props = withDefaults(defineProps<{
    label: string;
    column: string;
    sortBy?: string;
    sortDir?: 'asc' | 'desc';
    align?: 'left' | 'center' | 'right';
}>(), {
    sortBy: '',
    sortDir: 'desc',
    align: 'left',
});

const emit = defineEmits<{
    (e: 'sort', column: string): void;
}>();

const isActive = computed(() => props.sortBy === props.column);

const ariaSort = computed(() => {
    if (!isActive.value) return 'none';
    return props.sortDir === 'asc' ? 'ascending' : 'descending';
});
</script>

<template>
    <th
        class="px-4 py-3.5"
        :aria-sort="ariaSort"
        :class="{
            'text-center': align === 'center',
            'text-right': align === 'right',
        }"
    >
        <button
            type="button"
            @click="emit('sort', column)"
            :title="`Urutkan berdasarkan ${label}`"
            class="inline-flex items-center gap-1.5 font-bold uppercase tracking-wider hover:text-indigo-700 transition cursor-pointer select-none"
            :class="[
                isActive ? 'text-indigo-700' : 'text-slate-700',
                align === 'right' ? 'justify-end ml-auto' : align === 'center' ? 'justify-center mx-auto' : 'justify-start',
            ]"
        >
            <span>{{ label }}</span>
            <ArrowUp v-if="isActive && sortDir === 'asc'" class="w-3.5 h-3.5 shrink-0 text-indigo-600" aria-hidden="true" />
            <ArrowDown v-else-if="isActive && sortDir === 'desc'" class="w-3.5 h-3.5 shrink-0 text-indigo-600" aria-hidden="true" />
            <ArrowUpDown v-else class="w-3.5 h-3.5 shrink-0 text-slate-400" aria-hidden="true" />
        </button>
    </th>
</template>

