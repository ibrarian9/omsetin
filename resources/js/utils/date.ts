export const APP_TIMEZONE = 'Asia/Jakarta';

const YMD_PATTERN = /^(\d{4})-(\d{2})-(\d{2})$/;

export function todayJakartaYmd(date: Date = new Date()): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: APP_TIMEZONE,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(date);
}

export function shiftJakartaYmd(ymd: string, deltaDays: number): string {
    const match = YMD_PATTERN.exec(String(ymd || '').trim());
    if (!match) {
        return todayJakartaYmd();
    }
    const utcDate = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
    utcDate.setUTCDate(utcDate.getUTCDate() + deltaDays);
    return utcDate.toISOString().slice(0, 10);
}

export function formatDate(val: string | null | undefined): string {
    if (!val) return '-';
    const trimmed = typeof val === 'string' ? val.trim() : String(val);
    const ymdMatch = YMD_PATTERN.exec(trimmed);
    if (ymdMatch) {
        const d = new Date(Date.UTC(Number(ymdMatch[1]), Number(ymdMatch[2]) - 1, Number(ymdMatch[3])));
        return new Intl.DateTimeFormat('id-ID', {
            timeZone: 'UTC',
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        }).format(d);
    }
    const d = new Date(trimmed);
    if (isNaN(d.getTime())) return String(val);
    return new Intl.DateTimeFormat('id-ID', {
        timeZone: APP_TIMEZONE,
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(d);
}

export function formatDayName(val: string | null | undefined): string {
    if (!val) return '';
    const trimmed = typeof val === 'string' ? val.trim() : String(val);
    const ymdMatch = YMD_PATTERN.exec(trimmed);
    if (ymdMatch) {
        const d = new Date(Date.UTC(Number(ymdMatch[1]), Number(ymdMatch[2]) - 1, Number(ymdMatch[3])));
        return new Intl.DateTimeFormat('id-ID', { timeZone: 'UTC', weekday: 'long' }).format(d);
    }
    const d = new Date(trimmed);
    if (isNaN(d.getTime())) return '';
    return new Intl.DateTimeFormat('id-ID', { timeZone: APP_TIMEZONE, weekday: 'long' }).format(d);
}

export function formatDateTime(val: string | null | undefined, includeSeconds = false): string {
    if (!val) return '-';
    const d = new Date(val);
    if (isNaN(d.getTime())) return String(val);
    const formatted = new Intl.DateTimeFormat('id-ID', {
        timeZone: APP_TIMEZONE,
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        ...(includeSeconds ? { second: '2-digit' } : {}),
        hourCycle: 'h23',
    }).format(d);
    return `${formatted} WIB`;
}

