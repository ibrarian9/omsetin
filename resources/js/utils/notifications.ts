import { reactive } from 'vue';

export type NotificationTone = 'error' | 'warning' | 'success' | 'info';

export interface ScreenNotification {
    id: number;
    tone: NotificationTone;
    title: string;
    message: string;
    createdAt: number;
}

const DEFAULT_TITLES: Record<NotificationTone, string> = {
    error: 'Terjadi Kendala',
    warning: 'Perhatian',
    success: 'Berhasil',
    info: 'Info Sistem',
};

const state = reactive<{ items: ScreenNotification[] }>({
    items: [],
});

let nextId = 1;
const timers = new Map<number, ReturnType<typeof setTimeout>>();

export const screenNotifications = state.items;

export function dismissNotification(id: number): void {
    const timer = timers.get(id);
    if (timer) {
        clearTimeout(timer);
        timers.delete(id);
    }
    const idx = state.items.findIndex((item) => item.id === id);
    if (idx !== -1) {
        state.items.splice(idx, 1);
    }
}

export function pushNotification(
    tone: NotificationTone,
    message: string,
    title?: string,
    durationMs?: number
): number {
    const cleanMsg = String(message || '').trim();
    if (!cleanMsg) return 0;

    const cleanTitle = (title || DEFAULT_TITLES[tone]).trim();
    const now = Date.now();

    // Hindari notif duplikat berulang saat error muncul dari polling/klik beruntun
    const existing = state.items.find(
        (item) => item.tone === tone && item.message === cleanMsg && now - item.createdAt < 10000
    );
    if (existing) {
        existing.createdAt = now;
        scheduleDismiss(existing.id, durationMs ?? defaultDurationForTone(tone));
        return existing.id;
    }

    const id = nextId++;
    state.items.push({
        id,
        tone,
        title: cleanTitle,
        message: cleanMsg,
        createdAt: now,
    });

    while (state.items.length > 4) {
        const oldest = state.items[0];
        if (oldest) {
            dismissNotification(oldest.id);
        } else {
            break;
        }
    }

    scheduleDismiss(id, durationMs ?? defaultDurationForTone(tone));
    return id;
}

function defaultDurationForTone(tone: NotificationTone): number {
    if (tone === 'error') return 9000;
    if (tone === 'warning') return 7500;
    return 4500;
}

function scheduleDismiss(id: number, ms: number): void {
    const oldTimer = timers.get(id);
    if (oldTimer) {
        clearTimeout(oldTimer);
    }
    if (ms > 0) {
        const timer = setTimeout(() => dismissNotification(id), ms);
        timers.set(id, timer);
    }
}

export function notifyError(message: string, title = 'Kendala'): number {
    return pushNotification('error', message, title);
}

export function notifyWarning(message: string, title = 'Perhatian'): number {
    return pushNotification('warning', message, title);
}

export function notifySuccess(message: string, title = 'Berhasil'): number {
    return pushNotification('success', message, title);
}

export function notifyInfo(message: string, title = 'Informasi'): number {
    return pushNotification('info', message, title);
}

/**
 * Mengubah pesan error teknis (Axios/HTTP/cURL/Baileys) menjadi pesan singkat yang mudah dipahami user.
 */
export function toFriendlyErrorMessage(errOrText: any, fallback = 'Gagal memproses permintaan. Coba lagi sebentar.'): string {
    if (!errOrText) return fallback;

    const status: number | undefined = errOrText?.response?.status ?? errOrText?.status;
    const code: string = String(errOrText?.code || '').toUpperCase();
    const responseData = errOrText?.response?.data;

    let raw = '';
    if (typeof errOrText === 'string') {
        raw = errOrText;
    } else if (responseData?.errors && typeof responseData.errors === 'object') {
        const firstVal = Object.values(responseData.errors).flat()[0];
        if (firstVal) raw = String(firstVal);
    }

    if (!raw && typeof errOrText === 'object') {
        raw = String(
            responseData?.error
            || responseData?.message
            || errOrText?.message
            || ''
        );
    }

    const cleanRaw = raw.replace(/\s+/g, ' ').trim();
    const lower = cleanRaw.toLowerCase();

    if (
        lower.includes('curl error 7')
        || lower.includes('failed to connect to')
        || lower.includes('econnrefused')
        || lower.includes('wa bridge belum berjalan')
        || lower.includes('wa bridge belum aktif')
        || lower.includes('tidak dapat terhubung ke wa bridge')
        || lower.includes('layanan wa bridge')
    ) {
        return 'Layanan WA di server belum aktif. Hubungi admin atau pakai Upload .txt dulu.';
    }

    if (lower.includes('bridge') && lower.includes('dinonaktifkan')) {
        return 'Koneksi WA otomatis sedang dimatikan admin. Silakan pakai Upload .txt.';
    }

    if (
        code === 'ECONNABORTED'
        || lower.includes('timeout')
        || lower.includes('curl error 28')
        || lower.includes('timed out')
    ) {
        if (lower.includes('qr refs') || lower.includes('kedaluwarsa')) {
            return 'QR Code kedaluwarsa karena belum di-scan. Klik Hubungkan WA Business lagi.';
        }
        return 'Koneksi lambat atau melebihi batas waktu. Cek internet lalu coba lagi.';
    }

    if (code === 'ERR_NETWORK' || lower === 'network error' || lower.includes('failed to fetch')) {
        return 'Koneksi ke server terputus. Cek internet atau server lokal Anda.';
    }

    if (status === 419 || lower.includes('csrf') || lower.includes('token mismatch')) {
        return 'Sesi halaman kedaluwarsa. Muat ulang (refresh) halaman lalu coba lagi.';
    }

    if (status === 401 || lower.includes('unauthenticated')) {
        return 'Sesi login Anda berakhir. Silakan login kembali.';
    }

    if (status === 403 || lower.includes('dibatasi oleh super admin') || lower.includes('tidak memiliki izin')) {
        return cleanRaw && cleanRaw.length <= 120
            ? cleanRaw
            : 'Akun Anda belum diizinkan mengakses menu atau aksi ini.';
    }

    if (status === 429 || lower.includes('too many requests') || lower.includes('too many attempts')) {
        return 'Terlalu sering mencoba. Tunggu beberapa detik lalu ulangi.';
    }

    if (status && status >= 500) {
        return 'Terjadi gangguan di server. Coba lagi beberapa saat.';
    }

    if (lower.includes('qr') && (lower.includes('kedaluwarsa') || lower.includes('refs attempts ended'))) {
        return 'QR Code kedaluwarsa karena belum di-scan. Klik Hubungkan WA Business lagi.';
    }

    if (lower.includes('loggedout') || lower.includes('keluar/logout dari hp')) {
        return 'WA Business terputus dari HP. Klik Hubungkan WA Business lalu scan QR ulang.';
    }

    if (lower.includes('connectionreplaced') || lower.includes('digantikan sesi lain')) {
        return 'Sesi WA terbuka di perangkat lain. Klik Hubungkan WA Business lagi.';
    }

    if (lower.includes('passkey') || lower.includes('error 516') || lower.includes('menolak penautan')) {
        return cleanRaw.length > 180 ? `${cleanRaw.slice(0, 177)}...` : cleanRaw;
    }

    if (
        lower.includes('connection closed')
        || lower.includes('connection terminated')
        || lower.includes('stream errored')
        || lower.includes('kode ')
    ) {
        return 'Koneksi WhatsApp terputus. Pastikan internet HP lancar lalu coba lagi.';
    }

    if (cleanRaw && !lower.startsWith('request failed with status code')) {
        return cleanRaw.length > 160 ? `${cleanRaw.slice(0, 157)}...` : cleanRaw;
    }

    return fallback;
}

