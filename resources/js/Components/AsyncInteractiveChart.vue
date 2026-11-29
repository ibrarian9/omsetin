<script setup lang="ts">
import { defineAsyncComponent, h } from 'vue';
import type { VectorChartDataset } from '@/Components/HairlineVectorChart.vue';

withDefaults(
    defineProps<{
        type: 'bar' | 'line' | 'doughnut';
        data: {
            labels: string[];
            datasets: VectorChartDataset[];
        };
        options?: Record<string, any>;
    }>(),
    {
        options: () => ({}),
    }
);

const ChartLoadingFallback = {
    render: () =>
        h(
            'div',
            {
                class: 'h-full w-full flex items-center justify-center rounded-xl bg-slate-50/70 border border-slate-200/70 text-xs font-medium text-slate-400 animate-pulse',
            },
            'Memuat visualisasi grafik...'
        ),
};

const LazyInteractiveChart = defineAsyncComponent({
    loader: () => import('@/Components/InteractiveChart.vue'),
    loadingComponent: ChartLoadingFallback,
    delay: 80,
});
</script>

<template>
    <LazyInteractiveChart :type="type" :data="data" :options="options" />
</template>

