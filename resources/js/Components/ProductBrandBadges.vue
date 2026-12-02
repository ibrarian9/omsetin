<script setup lang="ts">
import { computed } from 'vue';
import { resolveProductBrands } from '@/utils/badges';

const props = withDefaults(
    defineProps<{
        label?: string | null;
        code?: string | null;
        size?: 'xs' | 'sm';
        display?: 'chips' | 'full';
    }>(),
    {
        label: '',
        code: '',
        size: 'xs',
        display: 'chips',
    }
);

const brands = computed(() =>
    resolveProductBrands([props.label, props.code].filter(Boolean).join(' '))
);

const displayLabel = computed(() => (props.label || '').trim() || brands.value.map((b) => b.label).join(' + '));
</script>

<template>
    <span
        v-if="display === 'full'"
        :title="displayLabel"
        class="inline-flex items-center gap-1.5 font-bold rounded-lg ring-1 ring-inset max-w-full"
        :class="[
            brands.length === 1
                ? brands[0].badgeClass
                : 'bg-slate-50 text-slate-900 ring-slate-300',
            size === 'sm' ? 'px-2.5 py-0.5 text-xs' : 'px-2 py-0.5 text-[11px]',
        ]"
    >
        <span class="inline-flex items-center gap-0.5 shrink-0" aria-hidden="true">
            <span
                v-for="brand in brands"
                :key="brand.key"
                class="w-1.5 h-1.5 rounded-full"
                :class="brand.dotClass"
            ></span>
        </span>
        <span class="truncate">{{ displayLabel }}</span>
    </span>
    <span v-else class="inline-flex flex-wrap items-center gap-1">
        <span
            v-for="brand in brands"
            :key="brand.key"
            class="inline-flex items-center gap-1 font-extrabold rounded-md ring-1 ring-inset whitespace-nowrap"
            :class="[
                brand.badgeClass,
                size === 'sm' ? 'px-2 py-0.5 text-[11px]' : 'px-1.5 py-0.5 text-[10px]',
            ]"
        >
            <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="brand.dotClass" aria-hidden="true"></span>
            <span>{{ brand.label }}</span>
        </span>
    </span>
</template>
