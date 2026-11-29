<script setup lang="ts">
import { computed } from 'vue';
import { resolveProductBrands } from '@/utils/badges';

const props = withDefaults(
    defineProps<{
        label?: string | null;
        code?: string | null;
        size?: 'xs' | 'sm';
    }>(),
    {
        label: '',
        code: '',
        size: 'xs',
    }
);

const brands = computed(() =>
    resolveProductBrands([props.label, props.code].filter(Boolean).join(' '))
);
</script>

<template>
    <span class="inline-flex flex-wrap items-center gap-1">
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

