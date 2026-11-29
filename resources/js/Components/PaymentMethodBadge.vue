<script setup lang="ts">
import { computed } from 'vue';
import { paymentMethodMeta } from '@/utils/badges';

const props = withDefaults(
    defineProps<{
        code?: string | null;
        name?: string | null;
        size?: 'xs' | 'sm';
    }>(),
    {
        code: '',
        name: '',
        size: 'sm',
    }
);

const meta = computed(() => paymentMethodMeta(props.code));
</script>

<template>
    <span
        :title="props.name || meta.label"
        class="inline-flex items-center gap-1.5 uppercase font-extrabold rounded-full ring-1 ring-inset whitespace-nowrap"
        :class="[
            meta.badgeClass,
            size === 'xs' ? 'text-[10px] px-2 py-0.5' : 'text-[11px] px-2.5 py-0.5',
        ]"
    >
        <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="meta.dotClass" aria-hidden="true"></span>
        <span>{{ meta.shortLabel }}</span>
    </span>
</template>

