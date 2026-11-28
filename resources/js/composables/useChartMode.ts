import { ref } from 'vue';

export type ChartDimensionMode = '2d' | '3d';

const STORAGE_KEY = 'omsetin_chart_dimension_mode';

function resolveInitialMode(): ChartDimensionMode {
    if (typeof window === 'undefined') return '2d';
    try {
        const saved = window.localStorage.getItem(STORAGE_KEY);
        if (saved === '3d' || saved === '2d') return saved;
    } catch {
        // Ignore storage restrictions
    }
    return '2d';
}

export const chartDimensionMode = ref<ChartDimensionMode>(resolveInitialMode());

export function setChartDimensionMode(next: ChartDimensionMode) {
    if (chartDimensionMode.value === next) return;
    chartDimensionMode.value = next;
    if (typeof window !== 'undefined') {
        try {
            window.localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // Ignore storage restrictions
        }
    }
}

