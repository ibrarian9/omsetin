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

export function formatPv(val: number | string | null | undefined): string {
    const num = Math.round(Number(val ?? 0));
    if (!Number.isFinite(num)) {
        return '0';
    }
    return num.toLocaleString('id-ID');
}

export function roundAmount(val: number): number {
    return Math.round(val * 100) / 100;
}

export function calcRatioPercent(part: number, total: number): number {
    if (!total || total <= 0) return 0;
    return Math.round((part / total) * 1000) / 10;
}

export function calcAvgPerOrder(total: number, orders: number): number {
    if (!orders || orders <= 0) return 0;
    return Math.round(total / orders);
}

export function formatCurrency(val: number | string | null | undefined): string {
    const num = Number(val ?? 0);
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number.isFinite(num) ? num : 0);
}

/**
 * Compute daily ad spend tax, total spend (+PPN), and CPL uniformly across single, batch, and AI modals.
 */
export function computeAdSpendTotals(
    spendBeforeTax: number | string | null | undefined,
    taxPercent: number | string | null | undefined,
    totalChats: number | string | null | undefined
): { taxAmount: number; totalSpend: number; cpl: number } {
    const base = Number(spendBeforeTax || 0);
    const taxRate = Number(taxPercent || 0);
    const chats = Number(totalChats || 0);
    const taxAmount = roundAmount(base * (taxRate / 100));
    const totalSpend = roundAmount(base + taxAmount);
    const cpl = chats > 0 ? roundAmount(totalSpend / chats) : 0;

    return { taxAmount, totalSpend, cpl };
}
