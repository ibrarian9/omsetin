export interface PaymentMethodMeta {
    code: string;
    shortLabel: string;
    label: string;
    badgeClass: string;
    selectClass: string;
    dotClass: string;
    hintClass: string;
}

export interface ShippingStatusMeta {
    value: string;
    label: string;
    badgeClass: string;
    selectClass: string;
    dotClass: string;
    rowBorderClass: string;
}

export interface ProductBrandToken {
    key: string;
    label: string;
    badgeClass: string;
    dotClass: string;
    rowBorderClass: string;
    hex: string;
}

export interface PlatformMeta {
    code: string;
    label: string;
    badgeClass: string;
    dotClass: string;
}

export interface CourierMeta {
    code: string;
    label: string;
    badgeClass: string;
    dotClass: string;
}

/**
 * Distinct, WCAG AA accessible badge styles for payment methods across all menus.
 * COD uses warm Amber (pay on delivery / fee risk) while TF uses crisp Sky Blue (settled / zero fee).
 */
export function paymentMethodMeta(code?: string | null): PaymentMethodMeta {
    const norm = String(code || '').trim().toUpperCase();

    if (norm === 'COD') {
        return {
            code: 'COD',
            shortLabel: 'COD',
            label: 'Cash On Delivery (COD)',
            badgeClass: 'bg-amber-50 text-amber-900 ring-amber-600/35',
            selectClass: 'bg-amber-50 text-amber-900 ring-amber-600/35 hover:bg-amber-100',
            dotClass: 'bg-amber-500',
            hintClass: 'bg-amber-50 text-amber-900 border-amber-200',
        };
    }

    if (norm === 'TRANSFER' || norm === 'TF') {
        return {
            code: 'TRANSFER',
            shortLabel: 'TF',
            label: 'Transfer Bank (TF)',
            badgeClass: 'bg-sky-50 text-sky-900 ring-sky-600/35',
            selectClass: 'bg-sky-50 text-sky-900 ring-sky-600/35 hover:bg-sky-100',
            dotClass: 'bg-sky-500',
            hintClass: 'bg-sky-50 text-sky-900 border-sky-200',
        };
    }

    if (norm === 'CC') {
        return {
            code: 'CC',
            shortLabel: 'CC',
            label: 'Kartu Kredit (CC)',
            badgeClass: 'bg-violet-50 text-violet-900 ring-violet-600/35',
            selectClass: 'bg-violet-50 text-violet-900 ring-violet-600/35 hover:bg-violet-100',
            dotClass: 'bg-violet-500',
            hintClass: 'bg-violet-50 text-violet-900 border-violet-200',
        };
    }

    if (norm === 'TIKTOK') {
        return {
            code: 'TIKTOK',
            shortLabel: 'TIKTOK',
            label: 'TikTok Shop Settlement',
            badgeClass: 'bg-cyan-50 text-cyan-900 ring-cyan-600/35',
            selectClass: 'bg-cyan-50 text-cyan-900 ring-cyan-600/35 hover:bg-cyan-100',
            dotClass: 'bg-cyan-600',
            hintClass: 'bg-cyan-50 text-cyan-900 border-cyan-200',
        };
    }

    return {
        code: norm || '-',
        shortLabel: norm || '-',
        label: norm || 'Lainnya',
        badgeClass: 'bg-slate-100 text-slate-800 ring-slate-300',
        selectClass: 'bg-slate-100 text-slate-800 ring-slate-300 hover:bg-slate-200',
        dotClass: 'bg-slate-500',
        hintClass: 'bg-slate-50 text-slate-800 border-slate-200',
    };
}

/**
 * Unified shipping status badge & row indicator styles across Dashboard, Orders, JD Portal, Rekon COD, and Ads Detail.
 */
export function shippingStatusMeta(status?: string | null): ShippingStatusMeta {
    switch (status) {
        case 'terkirim':
            return {
                value: 'terkirim',
                label: 'Terkirim',
                badgeClass: 'bg-emerald-50 text-emerald-800 ring-emerald-600/30',
                selectClass: 'bg-emerald-50 text-emerald-800 ring-emerald-600/30 hover:bg-emerald-100',
                dotClass: 'bg-emerald-500',
                rowBorderClass: 'border-l-emerald-500',
            };
        case 'dalam_proses':
            return {
                value: 'dalam_proses',
                label: 'Dalam Proses',
                badgeClass: 'bg-amber-50 text-amber-800 ring-amber-600/30',
                selectClass: 'bg-amber-50 text-amber-800 ring-amber-600/30 hover:bg-amber-100',
                dotClass: 'bg-amber-500 animate-pulse',
                rowBorderClass: 'border-l-amber-400',
            };
        case 'proses_cair':
            return {
                value: 'proses_cair',
                label: 'Proses Cair',
                badgeClass: 'bg-sky-50 text-sky-800 ring-sky-600/30',
                selectClass: 'bg-sky-50 text-sky-800 ring-sky-600/30 hover:bg-sky-100',
                dotClass: 'bg-sky-500',
                rowBorderClass: 'border-l-sky-500',
            };
        case 'bermasalah':
            return {
                value: 'bermasalah',
                label: 'Bermasalah',
                badgeClass: 'bg-orange-50 text-orange-800 ring-orange-600/30',
                selectClass: 'bg-orange-50 text-orange-800 ring-orange-600/30 hover:bg-orange-100',
                dotClass: 'bg-orange-500',
                rowBorderClass: 'border-l-orange-500',
            };
        case 'return':
            return {
                value: 'return',
                label: 'Return',
                badgeClass: 'bg-rose-50 text-rose-800 ring-rose-600/30',
                selectClass: 'bg-rose-50 text-rose-800 ring-rose-600/30 hover:bg-rose-100',
                dotClass: 'bg-rose-500',
                rowBorderClass: 'border-l-rose-500',
            };
        default:
            return {
                value: String(status || ''),
                label: String(status || '-').replace(/_/g, ' '),
                badgeClass: 'bg-slate-100 text-slate-700 ring-slate-300',
                selectClass: 'bg-slate-100 text-slate-700 ring-slate-300 hover:bg-slate-200',
                dotClass: 'bg-slate-400',
                rowBorderClass: 'border-l-slate-300',
            };
    }
}

/**
 * Distinct badge styling for couriers with subtle brand indicator dots while keeping strong contrast against COD/TF badges.
 */
export function courierBadgeMeta(code?: string | null): CourierMeta {
    const norm = String(code || '').trim().toUpperCase();

    if (norm.includes('JNE')) {
        return { code: norm, label: norm, badgeClass: 'bg-slate-100 text-slate-800 ring-slate-300', dotClass: 'bg-blue-600' };
    }
    if (norm.includes('JNT') || norm.includes('J&T')) {
        return { code: norm, label: norm, badgeClass: 'bg-slate-100 text-slate-800 ring-slate-300', dotClass: 'bg-rose-600' };
    }
    if (norm.includes('SAP')) {
        return { code: norm, label: norm, badgeClass: 'bg-slate-100 text-slate-800 ring-slate-300', dotClass: 'bg-indigo-600' };
    }
    if (norm.includes('NINJA')) {
        return { code: norm, label: norm, badgeClass: 'bg-slate-100 text-slate-800 ring-slate-300', dotClass: 'bg-red-600' };
    }
    if (norm.includes('SICEPAT')) {
        return { code: norm, label: norm, badgeClass: 'bg-slate-100 text-slate-800 ring-slate-300', dotClass: 'bg-rose-500' };
    }
    if (norm.includes('IDX') || norm.includes('ID')) {
        return { code: norm, label: norm, badgeClass: 'bg-slate-100 text-slate-800 ring-slate-300', dotClass: 'bg-orange-500' };
    }

    return {
        code: norm || '-',
        label: norm || '-',
        badgeClass: 'bg-slate-100 text-slate-700 ring-slate-300',
        dotClass: 'bg-slate-400',
    };
}

/**
 * Distinct ad platform pill styling for Daily Ad Analysis.
 */
export function adPlatformMeta(codeOrName?: string | null): PlatformMeta {
    const raw = String(codeOrName || '').trim().toLowerCase();

    if (raw.includes('meta') || raw.includes('fb') || raw.includes('instagram')) {
        return {
            code: 'meta_ads',
            label: 'Meta Ads',
            badgeClass: 'bg-blue-50 text-blue-800 ring-blue-600/30',
            dotClass: 'bg-blue-600',
        };
    }

    if (raw.includes('tiktok')) {
        return {
            code: 'tiktok_ads',
            label: 'TikTok Ads',
            badgeClass: 'bg-slate-900 text-white ring-slate-900/20',
            dotClass: 'bg-rose-400',
        };
    }

    if (raw.includes('google')) {
        return {
            code: 'google_ads',
            label: 'Google Ads',
            badgeClass: 'bg-teal-50 text-teal-800 ring-teal-600/30',
            dotClass: 'bg-teal-600',
        };
    }

    return {
        code: raw || 'other',
        label: codeOrName || 'Ads',
        badgeClass: 'bg-slate-100 text-slate-700 ring-slate-300',
        dotClass: 'bg-slate-500',
    };
}

const PRODUCT_BRAND_CATALOG: Array<{ pattern: RegExp; token: ProductBrandToken }> = [
    {
        pattern: /\bdvn\b/i,
        token: {
            key: 'dvn',
            label: 'DVN',
            badgeClass: 'bg-rose-100/85 text-rose-900 ring-rose-500/35',
            dotClass: 'bg-rose-500',
            rowBorderClass: 'border-l-rose-500',
            hex: '#e11d48',
        },
    },
    {
        pattern: /\bcoffiy\b/i,
        token: {
            key: 'coffiy',
            label: 'Coffiy',
            badgeClass: 'bg-[#efe4d6] text-[#4a2611] ring-[#8b5a2b]/40',
            dotClass: 'bg-[#7c4321]',
            rowBorderClass: 'border-l-[#7c4321]',
            hex: '#7c4321',
        },
    },
    {
        pattern: /\bsglow\b/i,
        token: {
            key: 'sglow',
            label: 'Sglow',
            badgeClass: 'bg-fuchsia-100/85 text-fuchsia-900 ring-fuchsia-500/35',
            dotClass: 'bg-fuchsia-500',
            rowBorderClass: 'border-l-fuchsia-500',
            hex: '#c026d3',
        },
    },
    {
        pattern: /\berojan\b/i,
        token: {
            key: 'erojan',
            label: 'Erojan',
            badgeClass: 'bg-indigo-100/85 text-indigo-900 ring-indigo-500/35',
            dotClass: 'bg-indigo-600',
            rowBorderClass: 'border-l-indigo-600',
            hex: '#4f46e5',
        },
    },
    {
        pattern: /\bnovia\b/i,
        token: {
            key: 'novia',
            label: 'Novia',
            badgeClass: 'bg-violet-100/85 text-violet-900 ring-violet-500/35',
            dotClass: 'bg-violet-600',
            rowBorderClass: 'border-l-violet-600',
            hex: '#7c3aed',
        },
    },
    {
        pattern: /\b(biolingzhi|blz)\b/i,
        token: {
            key: 'biolingzhi',
            label: 'Biolingzhi',
            badgeClass: 'bg-emerald-100/85 text-emerald-900 ring-emerald-500/35',
            dotClass: 'bg-emerald-600',
            rowBorderClass: 'border-l-emerald-600',
            hex: '#059669',
        },
    },
    {
        pattern: /\b(tumbler|scarf|merch)\b/i,
        token: {
            key: 'merch',
            label: 'Merch',
            badgeClass: 'bg-cyan-100/85 text-cyan-900 ring-cyan-500/35',
            dotClass: 'bg-cyan-600',
            rowBorderClass: 'border-l-cyan-600',
            hex: '#0891b2',
        },
    },
];

const DEFAULT_PRODUCT_TOKEN: ProductBrandToken = {
    key: 'base',
    label: 'Produk',
    badgeClass: 'bg-slate-100 text-slate-800 ring-slate-300',
    dotClass: 'bg-slate-500',
    rowBorderClass: 'border-l-slate-400',
    hex: '#475569',
};

/**
 * Extract distinct product brand color tokens from any SKU, bundle code, or order item label.
 * Supports combo bundles (e.g. "1 Botol Erojan + 1 Box Coffiy" -> [Erojan, Coffiy]).
 */
export function resolveProductBrands(labelOrCode?: string | null): ProductBrandToken[] {
    const normalized = String(labelOrCode || '').replace(/[-_]+/g, ' ');
    if (!normalized.trim()) {
        return [DEFAULT_PRODUCT_TOKEN];
    }

    const matched: ProductBrandToken[] = [];
    for (const entry of PRODUCT_BRAND_CATALOG) {
        if (entry.pattern.test(normalized)) {
            matched.push(entry.token);
        }
    }

    return matched.length > 0 ? matched : [DEFAULT_PRODUCT_TOKEN];
}

export function primaryProductBrand(labelOrCode?: string | null): ProductBrandToken {
    return resolveProductBrands(labelOrCode)[0];
}

