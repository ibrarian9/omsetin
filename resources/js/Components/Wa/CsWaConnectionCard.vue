<script setup lang="ts">
import {
    AlertTriangle,
    CheckCircle2,
    Loader2,
    Lock,
    QrCode,
    RefreshCw,
    WifiOff,
} from 'lucide-vue-next';
import { formatDateTime } from '@/utils/date';

defineProps<{
    teams: any[];
    csOptions: any[];
    selectedTeam: any;
    selectedCsMember: any;
    selectedTeamId: number;
    selectedCsUserId: number;
    lockCsToSelf: boolean;
    bridgeReachable: boolean;
    liveSession: {
        status: string;
        socket_open?: boolean;
        cs_phone: string | null;
        cs_wa_name: string | null;
        database_file?: string | null;
        qr_data_url: string | null;
        message_count_today: number;
        last_message_time_today?: string | null;
        syncing_history?: boolean;
        last_connected_at?: string | null;
        last_synced_at?: string | null;
        last_history_sync_at?: string | null;
        last_checked_at?: string | null;
        last_error: string | null;
    };
    connectBusy: boolean;
    pollingBusy: boolean;
    disconnectBusy: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:selectedTeamId', val: number): void;
    (e: 'update:selectedCsUserId', val: number): void;
    (e: 'connect', forceQr: boolean): void;
    (e: 'refresh'): void;
    (e: 'disconnect'): void;
}>();
</script>

<template>
    <div class="om-panel xl:col-span-5">
        <div class="om-panel-header border-l-4 border-l-emerald-600">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                    <QrCode class="w-4 h-4 text-emerald-600" />
                    Langkah 1: Hubungkan WA Business
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Scan QR dari WA Business di HP Anda.
                </p>
            </div>
        </div>

        <div class="p-5 space-y-4">
            <div
                v-if="lockCsToSelf"
                class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-3.5 py-2 flex items-center justify-between gap-2 text-xs text-slate-700 select-none"
            >
                <span class="truncate">
                    CS: <strong class="text-slate-900">{{ selectedCsMember?.name || 'CS' }}</strong>
                    <span v-if="selectedCsMember?.cs_code" class="ml-1 font-mono text-[11px] text-indigo-700">({{ selectedCsMember.cs_code }})</span>
                    <span v-if="selectedTeam" class="text-slate-500"> &bull; {{ selectedTeam.name }}</span>
                </span>
                <Lock class="w-3.5 h-3.5 text-slate-400 shrink-0" />
            </div>

            <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div v-if="teams.length > 1">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Tim</label>
                    <select
                        :value="selectedTeamId"
                        @change="emit('update:selectedTeamId', Number(($event.target as HTMLSelectElement).value))"
                        class="w-full text-xs rounded-xl border-slate-300 py-2"
                    >
                        <option v-for="t in teams" :key="t.id" :value="Number(t.id)">{{ t.name }}</option>
                    </select>
                </div>

                <div :class="teams.length <= 1 ? 'sm:col-span-2' : ''">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Akun CS</label>
                    <select
                        :value="selectedCsUserId"
                        @change="emit('update:selectedCsUserId', Number(($event.target as HTMLSelectElement).value))"
                        class="w-full text-xs rounded-xl border-slate-300 py-2"
                    >
                        <option v-for="cs in csOptions" :key="cs.id" :value="Number(cs.id)">
                            {{ cs.name }} {{ cs.cs_code ? `(${cs.cs_code})` : '' }}
                        </option>
                    </select>
                </div>
            </div>

            <div v-if="!bridgeReachable" class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 flex items-center gap-2">
                <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0" />
                <span>Scan QR sedang offline. Pakai <strong>Upload .txt</strong> atau <strong>Tempel Teks</strong> di sebelah kanan.</span>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 flex flex-col items-center text-center gap-3">
                <template v-if="liveSession.qr_data_url && liveSession.status === 'qr'">
                    <img
                        :src="liveSession.qr_data_url"
                        alt="QR Code WhatsApp Business"
                        class="w-48 h-48 rounded-xl border border-slate-300 bg-white p-2 shadow-xs"
                    />
                    <div class="text-xs text-slate-700 font-semibold max-w-xs">
                        Buka <strong>WA Business &rarr; Perangkat Tertaut &rarr; Tautkan Perangkat</strong> lalu scan QR ini.
                    </div>
                </template>

                <template v-else-if="liveSession.status === 'connected'">
                    <div class="p-3 rounded-full bg-emerald-100 text-emerald-700">
                        <CheckCircle2 class="w-7 h-7" />
                    </div>
                    <div class="select-none">
                        <div class="text-sm font-extrabold text-slate-900">
                            WA Business Terhubung {{ liveSession.cs_wa_name ? `(${liveSession.cs_wa_name})` : '' }}
                        </div>
                        <div class="text-xs font-mono text-emerald-700 font-bold mt-0.5">
                            {{ liveSession.cs_phone || '-' }}
                        </div>
                        <div v-if="liveSession.database_file" class="mt-1 inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-50 border border-emerald-200 text-[10px] font-mono font-semibold text-emerald-800">
                            DB Nomor Ini: {{ liveSession.database_file }}
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">
                            <strong>{{ liveSession.message_count_today }}</strong> pesan terekam hari ini
                            <template v-if="liveSession.last_message_time_today">
                                &bull; Pesan terakhir terekam pukul
                                <strong class="font-mono text-slate-800">{{ liveSession.last_message_time_today }} WIB</strong>
                            </template>
                        </div>
                        <div v-if="liveSession.last_connected_at" class="text-[10px] text-slate-500 mt-0.5">
                            Tersambung: <span class="font-mono text-slate-700">{{ formatDateTime(liveSession.last_connected_at) }}</span>
                        </div>
                        <div
                            v-if="liveSession.syncing_history"
                            class="mt-1.5 inline-flex items-center gap-1.5 rounded-lg bg-sky-50 border border-sky-200 px-2.5 py-0.5 text-[10px] font-semibold text-sky-800"
                        >
                            <Loader2 class="w-3 h-3 animate-spin" />
                            Sedang menyinkronkan riwayat chat terbaru dari HP...
                        </div>
                        <div
                            v-if="liveSession.socket_open === false"
                            class="mt-1.5 inline-flex items-center gap-1 rounded-lg bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] font-semibold text-amber-800"
                        >
                            Koneksi sempat tertahan &mdash; klik Cek Status untuk menyambung ulang.
                        </div>
                    </div>
                </template>

                <template v-else-if="liveSession.status === 'connecting'">
                    <div class="p-3 rounded-full bg-sky-100 text-sky-700">
                        <Loader2 class="w-7 h-7 animate-spin" />
                    </div>
                    <div class="text-xs text-slate-700 max-w-xs font-semibold">
                        Sedang menyambungkan dengan WA Business...
                    </div>
                </template>

                <template v-else>
                    <div class="p-3 rounded-full bg-slate-200/70 text-slate-500">
                        <QrCode class="w-7 h-7" />
                    </div>
                    <div class="text-xs text-slate-600 max-w-xs">
                        {{ liveSession.status === 'error'
                            ? 'Koneksi terputus. Klik Scan QR Baru untuk menyambungkan ulang.'
                            : 'Klik Hubungkan WA Business untuk menampilkan QR Code.' }}
                    </div>
                </template>

                <div
                    v-if="liveSession.last_error && (liveSession.status === 'error' || liveSession.status === 'disconnected')"
                    class="text-[11px] text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-3 py-1.5 font-medium"
                >
                    {{ liveSession.last_error }}
                </div>

                <div class="w-full pt-1 flex flex-wrap items-center justify-center gap-2">
                    <button
                        v-if="liveSession.status !== 'connected'"
                        type="button"
                        :disabled="connectBusy"
                        @click="emit('connect', liveSession.status === 'error' || liveSession.status === 'qr')"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-bold shadow-xs transition cursor-pointer"
                    >
                        <Loader2 v-if="connectBusy" class="w-3.5 h-3.5 animate-spin" />
                        <QrCode v-else class="w-3.5 h-3.5" />
                        {{ liveSession.status === 'qr' ? 'Buat QR Baru' : liveSession.status === 'error' ? 'Scan QR Baru' : liveSession.status === 'connecting' ? 'Muat Ulang Koneksi' : 'Hubungkan WA Business' }}
                    </button>

                    <button
                        v-if="liveSession.status === 'error'"
                        type="button"
                        :disabled="connectBusy"
                        @click="emit('connect', false)"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-sky-50 border-2 border-sky-300 hover:bg-sky-100 text-sky-800 text-xs font-bold shadow-xs transition cursor-pointer"
                    >
                        Sambung Ulang
                    </button>

                    <button
                        type="button"
                        :disabled="pollingBusy"
                        @click="emit('refresh')"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border-2 border-slate-300 hover:bg-slate-100 disabled:opacity-60 text-slate-700 text-xs font-bold shadow-xs transition cursor-pointer"
                    >
                        <RefreshCw class="w-3.5 h-3.5" :class="pollingBusy ? 'animate-spin' : ''" />
                        {{ pollingBusy ? 'Memeriksa...' : 'Cek Status' }}
                    </button>

                    <button
                        v-if="liveSession.status === 'connected'"
                        type="button"
                        :disabled="connectBusy || disconnectBusy"
                        @click="emit('connect', true)"
                        title="Buat QR baru tanpa menghapus data chat yang sudah tersimpan untuk menarik ulang pesan terbaru dari HP"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-amber-50 text-amber-800 border-2 border-amber-300 hover:bg-amber-100 disabled:opacity-50 text-xs font-bold shadow-xs transition cursor-pointer"
                    >
                        <Loader2 v-if="connectBusy" class="w-3.5 h-3.5 animate-spin" />
                        <QrCode v-else class="w-3.5 h-3.5" />
                        Scan QR Ulang
                    </button>

                    <button
                        v-if="liveSession.status !== 'disconnected' || Boolean(liveSession.cs_phone)"
                        type="button"
                        :disabled="disconnectBusy"
                        @click="emit('disconnect')"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-rose-50 text-rose-700 border-2 border-rose-300 hover:bg-rose-100 text-xs font-bold shadow-xs transition cursor-pointer"
                    >
                        <WifiOff class="w-3.5 h-3.5" />
                        Putuskan
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

