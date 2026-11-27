export function formatBox(val: number | string | null | undefined): string {
    const num = Number(val ?? 0);
    if (!Number.isFinite(num)) {
        return '0';
    }
    const rounded = Math.round((num + Number.EPSILON) * 100) / 100;
    return rounded.toLocaleString('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    });
}

