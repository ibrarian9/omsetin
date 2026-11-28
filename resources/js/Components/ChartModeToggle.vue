<script setup lang="ts">
import { Box, Layers2 } from 'lucide-vue-next';
import { chartDimensionMode, setChartDimensionMode } from '@/composables/useChartMode';
</script>

<template>
    <div
        role="group"
        aria-label="Mode tampilan grafik 2D atau 3D linear vektor"
        class="inline-flex items-center rounded-xl bg-slate-100 p-0.5 border border-slate-200/90 shrink-0"
    >
        <button
            type="button"
            @click="setChartDimensionMode('2d')"
            :aria-pressed="chartDimensionMode === '2d'"
            title="Tampilan grafik 2D standar"
            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold transition-all cursor-pointer"
            :class="chartDimensionMode === '2d'
                ? 'bg-white text-indigo-700 shadow-2xs ring-1 ring-slate-200/80'
                : 'text-slate-600 hover:text-slate-900'"
        >
            <Layers2 class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
            <span>2D</span>
        </button>
        <button
            type="button"
            @click="setChartDimensionMode('3d')"
            :aria-pressed="chartDimensionMode === '3d'"
            title="Tampilan 3D linear vektor interaktif (isometrik)"
            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold transition-all cursor-pointer"
            :class="chartDimensionMode === '3d'
                ? 'bg-slate-900 text-white shadow-2xs'
                : 'text-slate-600 hover:text-slate-900'"
        >
            <Box class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
            <span>3D Vektor</span>
        </button>
    </div>
</template>
