export function formatDate(val: string | null | undefined): string {
    if (!val) return '-';
    const cleanDate = typeof val === 'string' ? val.split('T')[0] : val;
    const parts = typeof cleanDate === 'string' ? cleanDate.split('-') : [];
    if (parts.length === 3) {
        const d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        }).format(d);
    }
    const d = new Date(val);
    if (isNaN(d.getTime())) return String(val);
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(d);
}

export function formatDayName(val: string | null | undefined): string {
    if (!val) return '';
    const cleanDate = typeof val === 'string' ? val.split('T')[0] : val;
    const parts = typeof cleanDate === 'string' ? cleanDate.split('-') : [];
    if (parts.length === 3) {
        const d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
        return new Intl.DateTimeFormat('id-ID', { weekday: 'long' }).format(d);
    }
    const d = new Date(val);
    if (isNaN(d.getTime())) return '';
    return new Intl.DateTimeFormat('id-ID', { weekday: 'long' }).format(d);
}

export function formatDateTime(val: string | null | undefined): string {
    if (!val) return '-';
    const d = new Date(val);
    if (isNaN(d.getTime())) return String(val);
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(d);
}

