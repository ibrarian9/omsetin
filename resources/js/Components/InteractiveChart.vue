<script setup lang="ts">
import type { Chart as ChartInstance } from 'chart.js';
import { Maximize2, Minimize2 } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ChartModeToggle from '@/Components/ChartModeToggle.vue';
import HairlineVectorChart, { type VectorChartDataset } from '@/Components/HairlineVectorChart.vue';
import { chartDimensionMode } from '@/composables/useChartMode';
import { useEscapeKey } from '@/composables/useEscapeKey';

let chartCtorPromise: Promise<typeof import('chart.js')['Chart']> | null = null;

function loadChartJs(): Promise<typeof import('chart.js')['Chart']> {
    if (!chartCtorPromise) {
        chartCtorPromise = import('chart.js').then((mod) => {
            mod.Chart.register(
                mod.BarController,
                mod.LineController,
                mod.DoughnutController,
                mod.BarElement,
                mod.LineElement,
                mod.PointElement,
                mod.ArcElement,
                mod.CategoryScale,
                mod.LinearScale,
                mod.Tooltip,
                mod.Legend,
                mod.Filler
            );
            return mod.Chart;
        });
    }
    return chartCtorPromise;
}

const props = withDefaults(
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

const canvasRef = ref<HTMLCanvasElement | null>(null);
const expandedCanvasRef = ref<HTMLCanvasElement | null>(null);
const isExpanded = ref(false);
let chartInstance: ChartInstance | null = null;
let expandedChartInstance: ChartInstance | null = null;
let mainRenderToken = 0;
let expandedRenderToken = 0;

function destroyChart(inst: ChartInstance | null): null {
    if (inst) inst.destroy();
    return null;
}

async function rebuild2dChart() {
    const token = ++mainRenderToken;
    chartInstance = destroyChart(chartInstance);
    if (chartDimensionMode.value !== '2d' || !canvasRef.value) return;
    if (!props.data?.labels?.length && !props.data?.datasets?.length) return;

    const ChartCtor = await loadChartJs();
    if (token !== mainRenderToken || chartDimensionMode.value !== '2d' || !canvasRef.value) return;

    chartInstance = new ChartCtor(canvasRef.value, {
        type: props.type as any,
        data: props.data as any,
        options: props.options as any,
    });
}

async function rebuildExpanded2dChart() {
    const token = ++expandedRenderToken;
    expandedChartInstance = destroyChart(expandedChartInstance);
    if (!isExpanded.value || chartDimensionMode.value !== '2d' || !expandedCanvasRef.value) return;
    if (!props.data?.labels?.length && !props.data?.datasets?.length) return;

    const ChartCtor = await loadChartJs();
    if (token !== expandedRenderToken || !isExpanded.value || chartDimensionMode.value !== '2d' || !expandedCanvasRef.value) return;

    expandedChartInstance = new ChartCtor(expandedCanvasRef.value, {
        type: props.type as any,
        data: props.data as any,
        options: props.options as any,
    });
}

useEscapeKey(() => {
    if (isExpanded.value) {
        isExpanded.value = false;
    }
});

onMounted(() => {
    rebuild2dChart();
});

onBeforeUnmount(() => {
    mainRenderToken++;
    expandedRenderToken++;
    chartInstance = destroyChart(chartInstance);
    expandedChartInstance = destroyChart(expandedChartInstance);
});

watch(canvasRef, (el) => {
    if (el && chartDimensionMode.value === '2d') {
        nextTick(() => rebuild2dChart());
    }
});

watch(expandedCanvasRef, (el) => {
    if (el && isExpanded.value && chartDimensionMode.value === '2d') {
        nextTick(() => rebuildExpanded2dChart());
    }
});

watch(
    () => [props.data, props.options, props.type],
    () => {
        if (chartDimensionMode.value === '2d') {
            rebuild2dChart();
            rebuildExpanded2dChart();
        }
    },
    { deep: true }
);

watch([chartDimensionMode, isExpanded], ([mode, expanded]) => {
    if (mode !== '2d') {
        chartInstance = destroyChart(chartInstance);
        expandedChartInstance = destroyChart(expandedChartInstance);
    } else {
        nextTick(() => {
            rebuild2dChart();
            if (expanded) rebuildExpanded2dChart();
            else expandedChartInstance = destroyChart(expandedChartInstance);
        });
    }
});
</script>

<template>
    <div class="relative w-full h-full">
        <Transition
            mode="out-in"
            enter-active-class="transition-all duration-300 ease-out"
            enter-from-class="opacity-0 scale-[0.985]"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition-all duration-200 ease-in"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-[0.985]"
        >
            <div v-if="chartDimensionMode === '2d'" key="chart-2d" class="relative w-full h-full group">
                <button
                    type="button"
                    @click="isExpanded = true"
                    title="Perbesar tampilan grafik"
                    aria-label="Perbesar tampilan grafik"
                    class="absolute top-1 right-1 z-10 inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-white/90 hover:bg-white border border-slate-200/90 text-[10px] font-semibold text-slate-600 hover:text-indigo-700 shadow-2xs opacity-80 sm:opacity-0 sm:group-hover:opacity-100 focus:opacity-100 transition cursor-pointer"
                >
                    <Maximize2 class="w-3 h-3" />
                    <span>Perbesar</span>
                </button>
                <canvas ref="canvasRef"></canvas>
            </div>
            <div v-else key="chart-3d" class="w-full h-full">
                <HairlineVectorChart
                    :type="type"
                    :data="data"
                    :options="options"
                    :expanded="false"
                    @toggle-expand="isExpanded = true"
                />
            </div>
        </Transition>

        <!-- Enlarged Modal Lightbox for Comfortable Small/Big Screen Inspection -->
        <Teleport to="body">
            <div
                v-if="isExpanded"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 backdrop-blur-xs p-3 sm:p-6"
                @click.self="isExpanded = false"
            >
                <div class="w-full max-w-6xl h-[84vh] min-h-[420px] bg-white rounded-2xl border border-slate-200 shadow-2xl flex flex-col overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-slate-200 bg-slate-50/70 shrink-0">
                        <span class="text-xs font-extrabold text-slate-800 uppercase tracking-wide">
                            Inspeksi Grafik Penuh ({{ chartDimensionMode === '3d' ? '3D Linear Vektor' : '2D Standar' }})
                        </span>
                        <div class="flex items-center gap-2">
                            <ChartModeToggle />
                            <button
                                type="button"
                                @click="isExpanded = false"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-900 text-white hover:bg-slate-800 text-xs font-bold transition cursor-pointer"
                            >
                                <Minimize2 class="w-3.5 h-3.5" />
                                <span>Kecilkan</span>
                            </button>
                        </div>
                    </div>
                    <div class="flex-1 min-h-0 p-3 sm:p-5">
                        <canvas v-if="chartDimensionMode === '2d'" ref="expandedCanvasRef"></canvas>
                        <HairlineVectorChart
                            v-else
                            :type="type"
                            :data="data"
                            :options="options"
                            :expanded="true"
                            @toggle-expand="isExpanded = false"
                        />
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
