import type { ChartOptions } from 'chart.js';

export function formatFullCurrency(value: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value || 0);
}

export function formatCompactCurrency(value: number): string {
    const abs = Math.abs(value);
    const sign = value < 0 ? '-' : '';

    if (abs >= 1_000_000_000) {
        const num = (abs / 1_000_000_000).toFixed(1).replace(/\.0$/, '').replace('.', ',');
        return `${sign}Rp ${num} M`;
    }
    if (abs >= 1_000_000) {
        const num = (abs / 1_000_000).toFixed(1).replace(/\.0$/, '').replace('.', ',');
        return `${sign}Rp ${num} Jt`;
    }
    if (abs >= 1_000) {
        return `${sign}Rp ${Math.round(abs / 1_000)} rb`;
    }
    return `${sign}Rp ${Math.round(abs)}`;
}

const SHORT_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

export function formatShortChartDate(dateStr: string): string {
    if (!dateStr) return '-';
    const clean = dateStr.split('T')[0];
    const parts = clean.split('-');
    if (parts.length !== 3) return dateStr;
    const monthIdx = parseInt(parts[1], 10) - 1;
    const day = parseInt(parts[2], 10);
    if (Number.isNaN(day) || monthIdx < 0 || monthIdx > 11) return dateStr;
    return `${day} ${SHORT_MONTHS[monthIdx]}`;
}

export function chartLegendOptions(position: 'top' | 'bottom' = 'top') {
    return {
        position,
        align: position === 'top' ? ('start' as const) : ('center' as const),
        labels: {
            usePointStyle: true,
            pointStyle: 'circle',
            boxWidth: 8,
            boxHeight: 8,
            padding: 16,
            color: '#334155',
            font: {
                size: 12,
                weight: 'bold' as const,
            },
        },
    };
}

export function chartTooltipOptions(labelCallback?: (ctx: any) => string) {
    return {
        backgroundColor: 'rgba(15, 23, 42, 0.94)',
        titleColor: '#f8fafc',
        bodyColor: '#e2e8f0',
        borderColor: 'rgba(148, 163, 184, 0.25)',
        borderWidth: 1,
        padding: 12,
        cornerRadius: 10,
        boxPadding: 5,
        usePointStyle: true,
        titleFont: { size: 12, weight: 'bold' as const },
        bodyFont: { size: 12 },
        callbacks: {
            label: labelCallback || ((ctx: any) => ` ${ctx.dataset.label}: ${formatFullCurrency(Number(ctx.raw))}`),
        },
    };
}

export function currencyYAxisOptions(position: 'left' | 'right' = 'left', extra: Record<string, any> = {}) {
    return {
        type: 'linear' as const,
        position,
        border: { display: false },
        grid: {
            display: position === 'left',
            color: (ctx: any) => (ctx.tick?.value === 0 ? '#94a3b8' : 'rgba(226, 232, 240, 0.7)'),
        },
        ticks: {
            maxTicksLimit: 6,
            color: '#475569',
            padding: 8,
            font: { size: 11, weight: 500 },
            callback: (v: string | number) => formatCompactCurrency(Number(v)),
        },
        ...extra,
    };
}

export function countYAxisOptions(position: 'left' | 'right' = 'right', suffix = '', extra: Record<string, any> = {}) {
    return {
        type: 'linear' as const,
        position,
        beginAtZero: true,
        border: { display: false },
        grid: {
            display: position === 'left',
            color: 'rgba(226, 232, 240, 0.7)',
        },
        ticks: {
            maxTicksLimit: 6,
            precision: 0,
            color: '#475569',
            padding: 8,
            font: { size: 11, weight: 500 },
            callback: (v: string | number) => `${v}${suffix}`,
        },
        ...extra,
    };
}

export function categoryXAxisOptions(extra: Record<string, any> = {}) {
    return {
        border: { display: false },
        grid: { display: false },
        ticks: {
            color: '#334155',
            padding: 6,
            maxRotation: 0,
            autoSkipPadding: 14,
            font: { size: 11, weight: 600 },
        },
        ...extra,
    };
}

export function baseChartLayoutPadding(): ChartOptions['layout'] {
    return {
        padding: { top: 10, right: 12, bottom: 10, left: 4 },
    };
}
