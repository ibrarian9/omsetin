export const INDONESIA_PROVINCES: string[] = [
    'Aceh',
    'Sumatera Utara',
    'Sumatera Barat',
    'Riau',
    'Kepulauan Riau',
    'Jambi',
    'Sumatera Selatan',
    'Kepulauan Bangka Belitung',
    'Bengkulu',
    'Lampung',
    'DKI Jakarta',
    'Jawa Barat',
    'Banten',
    'Jawa Tengah',
    'DI Yogyakarta',
    'Jawa Timur',
    'Bali',
    'Nusa Tenggara Barat',
    'Nusa Tenggara Timur',
    'Kalimantan Barat',
    'Kalimantan Tengah',
    'Kalimantan Selatan',
    'Kalimantan Timur',
    'Kalimantan Utara',
    'Sulawesi Utara',
    'Gorontalo',
    'Sulawesi Tengah',
    'Sulawesi Barat',
    'Sulawesi Selatan',
    'Sulawesi Tenggara',
    'Maluku',
    'Maluku Utara',
    'Papua',
    'Papua Barat',
    'Papua Barat Daya',
    'Papua Tengah',
    'Papua Pegunungan',
    'Papua Selatan',
];

export function formatWhatsAppUrl(phone?: string | null): string | null {
    const trimmed = String(phone || '').trim();
    if (!trimmed) return null;
    const hasPlus = trimmed.startsWith('+');
    const digits = trimmed.replace(/\D/g, '');
    if (!digits) return null;
    if (!hasPlus && digits.startsWith('00') && digits.length >= 9) {
        return `https://wa.me/${digits.slice(2)}`;
    }
    if (digits.startsWith('0')) {
        return `https://wa.me/62${digits.slice(1)}`;
    }
    if (
        hasPlus
        || digits.startsWith('62')
        || !/^8[1235789]\d{6,10}$/.test(digits)
        || /^(?:852\d{8}|853\d{8}|855\d{8,9}|856\d{8,10}|886\d{8,9}|880\d{10})$/.test(digits)
    ) {
        return `https://wa.me/${digits}`;
    }
    return `https://wa.me/62${digits}`;
}

