<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import MetaDateRangePicker from '@/Components/MetaDateRangePicker.vue';
import CsWaGuideCard from '@/Components/Wa/CsWaGuideCard.vue';
import CsWaSummaryCards from '@/Components/Wa/CsWaSummaryCards.vue';
import CsWaConnectionCard from '@/Components/Wa/CsWaConnectionCard.vue';
import CsWaGoogleContactsCard from '@/Components/Wa/CsWaGoogleContactsCard.vue';
import CsWaLeadsHistorySection from '@/Components/Wa/CsWaLeadsHistorySection.vue';
import { formatDate, todayJakartaYmd } from '@/utils/date';
import {
    notifyError,
    notifyWarning,
    notifySuccess,
    notifyInfo,
    toFriendlyErrorMessage,
} from '@/utils/notifications';
import {
    Wifi,
    RefreshCw,
    Download,
    Upload,
    FileText,
    Zap,
    Loader2,
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    ClipboardPaste,
    SlidersHorizontal,
} from 'lucide-vue-next';

const props = defineProps<{
    teams: any[];
    csList: any[];
    activeTeamId: string;
    filters: {
        start_date: string;
        end_date: string;
        cs_id: string;
    };
    waFilters: {
        tab: string;
        id_status: string;
        search: string;
        cs_phone?: string;
        source?: string;
        date_from?: string;
        date_to?: string;
        sort_by?: string;
        sort_dir?: 'asc' | 'desc';
        per_page?: number;
        today_date: string;
    };
    waSessions: Record<string, any>;
    waGoogleContacts?: {
        configured: boolean;
        redirect_uri?: string;
        name_presets?: Array<{ key: string; label: string; template: string; example: string }>;
        accounts: Record<string, any>;
        preferences?: Record<string, any>;
        recentItems: any[];
    };
    waCsPhones?: Array<{
        cs_phone: string;
        cs_name: string | null;
        label: string;
        is_connected?: boolean;
        session_status?: string;
        leads_count?: number;
        exports_count?: number;
    }>;
    waSummary: {
        totalLeads: number;
        withIdCount: number;
        withoutIdCount: number;
        uniqueIdCount: number;
    };
    waExports?: any[];
    waLeads?: {
        data: any[];
        from: number | null;
        to: number | null;
        total: number;
        per_page: number;
        current_page: number;
        last_page: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    waIgnoredLeads?: any[];
    aiConfig: {
        provider: string;
        default_model: string;
        has_api_key: boolean;
        curated_models: Array<{ id: string; label: string }>;
    };
    currentUserId: number;
    isManager: boolean;
    canManageWa: boolean;
    lockCsToSelf: boolean;
    canSyncReport?: boolean;
    waRouteName?: string;
}>();

const initialTeamId =
    props.activeTeamId && props.activeTeamId !== 'all' && props.activeTeamId !== 'none'
        ? Number(props.activeTeamId)
        : Number(props.teams[0]?.id || 0);

const selectedTeamId = ref<number>(initialTeamId);
const selectedCsUserId = ref<number>(
    props.lockCsToSelf
        ? props.currentUserId
        : Number(
              props.filters.cs_id !== 'all' && Number(props.filters.cs_id) > 0
                  ? props.filters.cs_id
                  : (props.csList[0]?.id || props.currentUserId)
          )
);

const selectedTeam = computed(() => props.teams.find((t: any) => Number(t.id) === Number(selectedTeamId.value)));

const csOptions = computed(() => {
    const members = selectedTeam.value?.active_members || [];
    const teamCs = members.filter((m: any) => m.pivot?.is_cs || m.pivot?.team_role === 'cs');
    const resolved = teamCs.length > 0 ? teamCs : props.csList;
    if (props.lockCsToSelf) {
        return resolved.filter((m: any) => Number(m.id) === props.currentUserId);
    }
    return resolved;
});

watch(
    () => [selectedTeam.value?.id, props.lockCsToSelf],
    () => {
        if (props.lockCsToSelf && props.currentUserId) {
            selectedCsUserId.value = props.currentUserId;
        } else if (csOptions.value.length > 0 && !csOptions.value.some((m: any) => Number(m.id) === Number(selectedCsUserId.value))) {
            selectedCsUserId.value = Number(csOptions.value[0].id);
        }
    },
    { immediate: true }
);

const bridgeReachable = ref<boolean>(true);
const bridgeError = ref<string | null>(null);
const pollingBusy = ref<boolean>(false);
const connectBusy = ref<boolean>(false);
const disconnectBusy = ref<boolean>(false);
const fetchHistoryBusy = ref<boolean>(false);
const fetchHistoryNotice = ref<string | null>(null);

const dbSession = computed(() => props.waSessions?.[String(selectedCsUserId.value)] || props.waSessions?.[selectedCsUserId.value] || null);
const liveSession = ref<{
    status: string;
    socket_open: boolean;
    cs_phone: string | null;
    cs_wa_name: string | null;
    database_file: string | null;
    qr_data_url: string | null;
    message_count_today: number;
    last_message_time_today: string | null;
    available_dates: Array<{ date: string; message_count: number; chat_count?: number; chats?: number; messages?: number }>;
    syncing_history: boolean;
    last_connected_at: string | null;
    last_synced_at: string | null;
    last_history_sync_at: string | null;
    last_checked_at: string | null;
    last_error: string | null;
}>({
    status: dbSession.value?.status || 'disconnected',
    socket_open: dbSession.value?.status === 'connected',
    cs_phone: dbSession.value?.cs_phone || null,
    cs_wa_name: dbSession.value?.cs_wa_name || null,
    database_file: dbSession.value?.cs_phone ? `phone-${dbSession.value.cs_phone}.sqlite` : null,
    qr_data_url: null,
    message_count_today: 0,
    last_message_time_today: null,
    available_dates: [],
    syncing_history: false,
    last_connected_at: dbSession.value?.last_connected_at || null,
    last_synced_at: dbSession.value?.last_synced_at || null,
    last_history_sync_at: null,
    last_checked_at: null,
    last_error: dbSession.value?.last_error || null,
});

watch(
    () => dbSession.value,
    (val) => {
        if (val) {
            if (!liveSession.value.qr_data_url) {
                liveSession.value.status = val.status || 'disconnected';
            }
            liveSession.value.cs_phone = val.cs_phone || liveSession.value.cs_phone;
            liveSession.value.cs_wa_name = val.cs_wa_name || liveSession.value.cs_wa_name;
        }
    },
    { immediate: true }
);

let pollTimer: ReturnType<typeof setInterval> | null = null;
let pollMode: 'fast' | 'live' | null = null;
let statusInFlight: Promise<void> | null = null;
let lastAlertedSessionError: string | null = null;
let postConnectFastPollUntilMs = 0;

function describeStatusForNotice(status: string, csPhone: string | null, lastMsgTime: string | null = null): { text: string; tone: 'info' | 'success' | 'warn' } {
    const timeSuffix = lastMsgTime ? ` Pesan terakhir terekam hari ini pukul ${lastMsgTime} WIB.` : '';
    switch (status) {
        case 'connected':
            return { text: (csPhone ? `WA Business terhubung (${csPhone}).` : 'WA Business sudah terhubung.') + timeSuffix, tone: 'success' };
        case 'qr':
            return { text: 'Siap scan QR. Arahkan kamera WA Business HP ke kode QR.', tone: 'info' };
        case 'connecting':
            return { text: 'Sedang menyambungkan WA Business dengan HP...', tone: 'info' };
        case 'error':
            return { text: 'Koneksi sempat terputus, mencoba sambung ulang otomatis atau klik Scan QR Baru.', tone: 'warn' };
        default:
            return { text: 'Belum terhubung. Klik Hubungkan WA Business.', tone: 'warn' };
    }
}

function stopPolling() {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
    pollMode = null;
}

function startPollingIfNeeded() {
    const inFastSyncWindow =
        liveSession.value.status === 'connected' &&
        (liveSession.value.syncing_history || Date.now() < postConnectFastPollUntilMs);
    const desiredMode =
        liveSession.value.status === 'qr' || liveSession.value.status === 'connecting' || inFastSyncWindow
            ? 'fast'
            : liveSession.value.status === 'connected'
              ? 'live'
              : null;

    if (!desiredMode) {
        stopPolling();
        return;
    }

    if (pollTimer && pollMode === desiredMode) {
        return;
    }

    stopPolling();
    pollMode = desiredMode;
    const intervalMs = desiredMode === 'fast' ? 2500 : 30000;
    pollTimer = setInterval(() => {
        refreshSessionStatus(true);
    }, intervalMs);
}

async function refreshSessionStatus(silent = false): Promise<void> {
    if (!props.canManageWa || !selectedTeamId.value || !selectedCsUserId.value) {
        if (!silent) notifyWarning('Akun CS atau tim belum siap.', 'WA Business');
        return;
    }
    if (silent && statusInFlight) return statusInFlight;
    if (!silent) pollingBusy.value = true;

    const wasReachable = bridgeReachable.value;
    const prevStatus = liveSession.value.status;

    const requestPromise = (async () => {
        try {
            const { data } = await axios.get(route('cs-activity.wa.status'), {
                params: {
                    team_id: selectedTeamId.value,
                    cs_user_id: selectedCsUserId.value,
                    ...(!silent ? { refresh: 1 } : {}),
                },
                silentError: silent,
            } as any);
            bridgeReachable.value = Boolean(data.reachable);
            const friendlyBridgeErr = !data.reachable ? toFriendlyErrorMessage(data.error, 'Koneksi QR otomatis sedang offline.') : null;
            bridgeError.value = friendlyBridgeErr;

            if (data.session) {
                const rawSessionErr = data.session.last_error || null;
                const friendlySessionErr = rawSessionErr ? toFriendlyErrorMessage(rawSessionErr, 'Koneksi WhatsApp bermasalah. Coba scan ulang.') : null;

                liveSession.value = {
                    status: data.session.status || 'disconnected',
                    socket_open: Boolean(data.session.socket_open ?? (data.session.status === 'connected')),
                    cs_phone: data.session.cs_phone || null,
                    cs_wa_name: data.session.cs_wa_name || null,
                    database_file: data.session.database_file || (data.session.cs_phone ? `phone-${data.session.cs_phone}.sqlite` : null),
                    qr_data_url: data.session.qr_data_url || null,
                    message_count_today: Number(data.session.message_count_today || 0),
                    last_message_time_today: data.session.last_message_time_today || null,
                    available_dates: Array.isArray(data.session.available_dates) ? data.session.available_dates : [],
                    syncing_history: Boolean(data.session.syncing_history),
                    last_connected_at: data.session.last_connected_at || null,
                    last_synced_at: data.session.last_synced_at || null,
                    last_history_sync_at: data.session.last_history_sync_at || null,
                    last_checked_at: data.session.last_checked_at || null,
                    last_error: friendlySessionErr,
                };

                if (friendlySessionErr && friendlySessionErr !== lastAlertedSessionError) {
                    lastAlertedSessionError = friendlySessionErr;
                    notifyError(friendlySessionErr, 'Kendala WA');
                } else if (!friendlySessionErr) {
                    lastAlertedSessionError = null;
                }

                if (prevStatus !== 'connected' && liveSession.value.status === 'connected') {
                    postConnectFastPollUntilMs = Date.now() + 35000;
                    notifySuccess(liveSession.value.cs_phone ? `WA Business terhubung (${liveSession.value.cs_phone}).` : 'WA Business berhasil terhubung.', 'WA Terhubung');
                    router.reload({ only: ['waCsPhones', 'waSessions'] });
                }
            }

            startPollingIfNeeded();

            if (!bridgeReachable.value && (!silent || wasReachable)) {
                notifyWarning(friendlyBridgeErr || 'Koneksi QR otomatis sedang offline.', 'WA Offline');
            } else if (!silent) {
                const info = describeStatusForNotice(liveSession.value.status, liveSession.value.cs_phone, liveSession.value.last_message_time_today);
                if (info.tone === 'success') notifySuccess(info.text, 'Status WA');
                else if (info.tone === 'warn') notifyWarning(info.text, 'Status WA');
                else notifyInfo(info.text, 'Status WA');
            }
        } catch (err: any) {
            const friendlyErr = toFriendlyErrorMessage(err, 'Gagal memeriksa status WA Business.');
            bridgeReachable.value = false;
            bridgeError.value = friendlyErr;
            stopPolling();
            if (!silent) notifyError(friendlyErr, 'Gagal Cek Status');
            else if (wasReachable) notifyWarning(friendlyErr, 'Koneksi WA Terputus');
        } finally {
            pollingBusy.value = false;
            statusInFlight = null;
        }
    })();

    statusInFlight = requestPromise;
    return requestPromise;
}

async function connectWhatsapp(forceQr = false) {
    if (!props.canManageWa || connectBusy.value) return;
    connectBusy.value = true;
    bridgeError.value = null;
    lastAlertedSessionError = null;
    try {
        const { data } = await axios.post(route('cs-activity.wa.connect'), {
            team_id: selectedTeamId.value,
            cs_user_id: selectedCsUserId.value,
            force_qr: forceQr,
        });
        bridgeReachable.value = Boolean(data.reachable);
        const friendlyErr = data.error ? toFriendlyErrorMessage(data.error) : null;
        bridgeError.value = friendlyErr;
        if (data.session) {
            liveSession.value = {
                ...liveSession.value,
                ...data.session,
                syncing_history: Boolean(data.session.syncing_history),
                last_error: data.session.last_error ? toFriendlyErrorMessage(data.session.last_error) : null,
                available_dates: Array.isArray(data.session.available_dates) ? data.session.available_dates : liveSession.value.available_dates,
            };
        }
        if (forceQr || liveSession.value.status === 'connected') {
            postConnectFastPollUntilMs = Date.now() + 35000;
        }
        startPollingIfNeeded();
        if (!data.reachable || !data.ok) {
            notifyError(friendlyErr || liveSession.value.last_error || 'Gagal menyiapkan QR WA Business.', 'Gagal Hubungkan WA');
        } else if (liveSession.value.status === 'connected') {
            notifySuccess(liveSession.value.cs_phone ? `WA Business terhubung (${liveSession.value.cs_phone}).` : 'WA Business terhubung.', 'WA Terhubung');
        } else if (liveSession.value.status === 'qr') {
            notifyInfo('QR Code siap. Scan lewat WA Business di HP.', 'Scan QR');
        }
    } catch (err: any) {
        const friendlyErr = toFriendlyErrorMessage(err, 'Gagal menghubungi layanan WA Business.');
        bridgeReachable.value = false;
        bridgeError.value = friendlyErr;
        notifyError(friendlyErr, 'Gagal Hubungkan WA');
    } finally {
        connectBusy.value = false;
    }
}

async function disconnectWhatsapp() {
    if (!props.canManageWa || disconnectBusy.value) return;
    disconnectBusy.value = true;
    stopPolling();
    try {
        const { data } = await axios.post(route('cs-activity.wa.disconnect'), {
            team_id: selectedTeamId.value,
            cs_user_id: selectedCsUserId.value,
        });
        lastAlertedSessionError = null;
        liveSession.value = {
            status: data.session?.status || 'disconnected',
            socket_open: false,
            cs_phone: null,
            cs_wa_name: null,
            database_file: null,
            qr_data_url: null,
            message_count_today: 0,
            last_message_time_today: null,
            available_dates: [],
            syncing_history: false,
            last_connected_at: null,
            last_synced_at: null,
            last_history_sync_at: null,
            last_checked_at: null,
            last_error: null,
        };
        postConnectFastPollUntilMs = 0;
        router.reload({ only: ['waCsPhones', 'waSessions'] });
        notifySuccess('Koneksi WA Business diputuskan.', 'WA Diputuskan');
    } catch (err: any) {
        const friendlyErr = toFriendlyErrorMessage(err, 'Gagal memutuskan sesi WA Business.');
        bridgeError.value = friendlyErr;
        notifyError(friendlyErr, 'Gagal Putuskan WA');
    } finally {
        disconnectBusy.value = false;
    }
}

async function fetchOlderWaHistory() {
    if (!props.canManageWa || fetchHistoryBusy.value) return;
    fetchHistoryBusy.value = true;
    fetchHistoryNotice.value = null;
    analyzeError.value = null;
    try {
        const { data } = await axios.post(route('cs-activity.wa.fetch-history'), {
            team_id: selectedTeamId.value,
            cs_user_id: selectedCsUserId.value,
            start_date: captureStartDate.value,
            end_date: captureEndDate.value,
            target_date: captureEndDate.value,
        });
        if (data.session) {
            liveSession.value = {
                ...liveSession.value,
                ...data.session,
                syncing_history: Boolean(data.session.syncing_history),
                available_dates: Array.isArray(data.session.available_dates) ? data.session.available_dates : liveSession.value.available_dates,
            };
        }
        postConnectFastPollUntilMs = Date.now() + 15000;
        startPollingIfNeeded();
        if (!data.ok && data.error) {
            const msg = toFriendlyErrorMessage(data.error, 'Gagal menarik riwayat chat WA.');
            analyzeError.value = msg;
            notifyError(msg, 'Gagal Tarik Riwayat');
        } else {
            fetchHistoryNotice.value = data.notice || 'Sinkronisasi riwayat selesai.';
            notifySuccess(fetchHistoryNotice.value || 'Riwayat chat selesai ditarik.', 'Tarik Riwayat');
        }
    } catch (err: any) {
        const msg = toFriendlyErrorMessage(err, 'Gagal menarik riwayat chat WA.');
        analyzeError.value = msg;
        notifyError(msg, 'Gagal Tarik Riwayat');
    } finally {
        fetchHistoryBusy.value = false;
    }
}

watch(
    () => [selectedTeamId.value, selectedCsUserId.value],
    () => {
        stopPolling();
        postConnectFastPollUntilMs = 0;
        lastAnalyzeResult.value = null;
        analyzeError.value = null;
        fetchHistoryNotice.value = null;
        showTxtPreview.value = false;
        refreshSessionStatus(true);
    }
);

onMounted(() => {
    if (props.canManageWa) refreshSessionStatus(true);
});

let searchTimeout: ReturnType<typeof setTimeout> | null = null;

onBeforeUnmount(() => {
    stopPolling();
    if (searchTimeout) clearTimeout(searchTimeout);
});

const initialTodayYmd = props.waFilters.today_date || todayJakartaYmd();
const captureStartDate = ref<string>(initialTodayYmd);
const captureEndDate = ref<string>(initialTodayYmd);
const captureRangeLabel = computed(() => {
    if (captureStartDate.value === captureEndDate.value || !captureEndDate.value) {
        return formatDate(captureStartDate.value);
    }
    return `${formatDate(captureStartDate.value)} – ${formatDate(captureEndDate.value)}`;
});

const downloadingLiveTxt = ref<boolean>(false);
const sourceType = ref<'wa_bridge' | 'txt_upload' | 'txt_paste'>('wa_bridge');
const analysisMode = ref<'ai' | 'local'>('ai');
const selectedModel = ref<string>(props.aiConfig.default_model || 'ag/gemini-2.5-flash');
const pasteRawText = ref<string>('');
const uploadedTxtFile = ref<File | null>(null);
const analyzingBusy = ref<boolean>(false);
const analyzeError = ref<string | null>(null);
const lastAnalyzeResult = ref<{
    export_id: number;
    export_date: string;
    cs_phone: string | null;
    analysis_source: string;
    used_fallback: boolean;
    model_used: string;
    ai_error: string | null;
    total_chats_in_txt: number;
    matched_id_count: number;
    unmatched_count: number;
    clean_txt_preview: string;
    download_txt_url: string;
} | null>(null);
const showTxtPreview = ref<boolean>(false);
const showAdvancedAi = ref<boolean>(false);
const showOtherSources = ref<boolean>(false);

const selectedCsMember = computed(() => csOptions.value.find((m: any) => Number(m.id) === Number(selectedCsUserId.value)) || null);

const statusHintDotClass = computed(() => {
    switch (liveSession.value.status) {
        case 'connected': return 'bg-emerald-500';
        case 'qr': return 'bg-amber-500';
        case 'connecting': return 'bg-sky-500 animate-pulse';
        case 'error': return 'bg-rose-500';
        default: return 'bg-slate-400';
    }
});

const sessionStatusMeta = computed(() => {
    switch (liveSession.value.status) {
        case 'connected': return { label: 'Terhubung', badgeClass: 'bg-emerald-50 text-emerald-800 border-emerald-300' };
        case 'qr': return { label: 'Siap Scan QR', badgeClass: 'bg-amber-50 text-amber-800 border-amber-300' };
        case 'connecting': return { label: 'Menghubungkan...', badgeClass: 'bg-sky-50 text-sky-800 border-sky-300' };
        case 'error': return { label: 'Perlu Scan Ulang', badgeClass: 'bg-rose-50 text-rose-800 border-rose-300' };
        default: return { label: 'Belum Terhubung', badgeClass: 'bg-slate-100 text-slate-600 border-slate-300' };
    }
});

function handleFileSelect(event: Event) {
    const target = event.target as HTMLInputElement;
    uploadedTxtFile.value = target.files?.[0] || null;
}

async function downloadLiveTxtFromBridge() {
    if (!props.canManageWa || downloadingLiveTxt.value) return;
    downloadingLiveTxt.value = true;
    analyzeError.value = null;
    try {
        const response = await axios.get(route('cs-activity.wa.preview-txt'), {
            params: {
                team_id: selectedTeamId.value,
                cs_user_id: selectedCsUserId.value,
                start_date: captureStartDate.value,
                end_date: captureEndDate.value,
                export_date: captureEndDate.value,
                download: 1,
                mode: analysisMode.value,
                model: selectedModel.value,
            },
            responseType: 'blob',
        });

        const disposition = String(response.headers['content-disposition'] || '');
        const match = /filename="?([^"]+)"?/i.exec(disposition);
        const fallbackSlug = captureStartDate.value === captureEndDate.value ? captureEndDate.value : `${captureStartDate.value}-sd-${captureEndDate.value}`;
        const blobUrl = window.URL.createObjectURL(new Blob([response.data], { type: 'text/plain;charset=utf-8' }));
        const link = document.createElement('a');
        link.href = blobUrl;
        link.download = match?.[1] || `wa-chat-mentah-${fallbackSlug}.txt`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(blobUrl);

        notifySuccess('File .txt arsip chat teks WA mentah (tanpa filter ID) berhasil diunduh.', 'Unduh Chat Mentah');
    } catch (err: any) {
        let serverError: string | null = null;
        if (err?.response?.data instanceof Blob) {
            try {
                const parsed = JSON.parse(await err.response.data.text());
                if (parsed?.error) serverError = String(parsed.error);
            } catch {
                // ignore non-json blob
            }
        }
        const msg = serverError || toFriendlyErrorMessage(err, 'Belum ada data chat teks WA untuk periode ini.');
        analyzeError.value = msg;
        notifyWarning(msg, 'Data Chat Kosong');
    } finally {
        downloadingLiveTxt.value = false;
    }
}

async function runExportAndAnalyze() {
    if (!props.canManageWa || analyzingBusy.value) return;
    analyzingBusy.value = true;
    analyzeError.value = null;

    try {
        let response;
        if (sourceType.value === 'txt_upload') {
            if (!uploadedTxtFile.value) {
                const msg = 'Pilih file .txt chat WhatsApp terlebih dahulu.';
                analyzeError.value = msg;
                notifyWarning(msg, 'File Belum Dipilih');
                return;
            }
            const formData = new FormData();
            formData.append('team_id', String(selectedTeamId.value));
            formData.append('cs_user_id', String(selectedCsUserId.value));
            formData.append('export_date', captureEndDate.value);
            formData.append('start_date', captureStartDate.value);
            formData.append('end_date', captureEndDate.value);
            formData.append('source_type', 'txt_upload');
            formData.append('mode', analysisMode.value);
            formData.append('model', selectedModel.value);
            if (liveSession.value.cs_phone) formData.append('cs_phone', liveSession.value.cs_phone);
            formData.append('txt_file', uploadedTxtFile.value);
            response = await axios.post(route('cs-activity.wa.analyze'), formData, { headers: { 'Content-Type': 'multipart/form-data' } });
        } else {
            if (sourceType.value === 'txt_paste' && !pasteRawText.value.trim()) {
                const msg = 'Tempel teks chat WA yang ingin diambil ID-nya dulu.';
                analyzeError.value = msg;
                notifyWarning(msg, 'Teks Masih Kosong');
                return;
            }
            response = await axios.post(route('cs-activity.wa.analyze'), {
                team_id: selectedTeamId.value,
                cs_user_id: selectedCsUserId.value,
                export_date: captureEndDate.value,
                start_date: captureStartDate.value,
                end_date: captureEndDate.value,
                source_type: sourceType.value,
                cs_phone: liveSession.value.cs_phone || null,
                raw_text: sourceType.value === 'txt_paste' ? pasteRawText.value : null,
                mode: analysisMode.value,
                model: selectedModel.value,
            });
        }

        lastAnalyzeResult.value = response.data;
        if (response.data?.cs_phone && !liveSession.value.cs_phone) {
            liveSession.value.cs_phone = response.data.cs_phone;
        }
        notifySuccess(`Selesai menyaring chat: ${response.data?.matched_id_count || 0} ID valid ditemukan.`, 'Analisis Chat Selesai');
        router.reload({ only: ['waLeads', 'waIgnoredLeads', 'waExports', 'waSummary', 'waSessions', 'waCsPhones'] });
    } catch (err: any) {
        const msg = toFriendlyErrorMessage(err, 'Gagal mengambil atau menyaring chat WA.');
        analyzeError.value = msg;
        notifyError(msg, 'Gagal Ambil ID Chat');
    } finally {
        analyzingBusy.value = false;
    }
}

const waIdStatus = ref<string>(props.waFilters.id_status || 'all');
const waSearch = ref<string>(props.waFilters.search || '');
const waCsPhone = ref<string>(props.waFilters.cs_phone || 'all');
const waSource = ref<string>(props.waFilters.source || 'all');
const waDateFrom = ref<string>(props.waFilters.date_from || '');
const waDateTo = ref<string>(props.waFilters.date_to || '');
const waSortBy = ref<string>(props.waFilters.sort_by || 'export_date');
const waSortDir = ref<'asc' | 'desc'>(props.waFilters.sort_dir === 'asc' ? 'asc' : 'desc');
const waPerPage = ref<number>(Number(props.waFilters.per_page || 25));
const waCsId = ref<string>(props.filters.cs_id || 'all');
const waFilteringBusy = ref<boolean>(false);
const syncCountMode = ref<'matched_only' | 'all_chats'>('matched_only');
const syncingReport = ref<boolean>(false);

watch(
    () => [props.waFilters, props.filters.cs_id] as const,
    ([wf, headerCsId]) => {
        waIdStatus.value = wf.id_status || 'all';
        waSearch.value = wf.search || '';
        waCsPhone.value = wf.cs_phone || 'all';
        waSource.value = wf.source || 'all';
        waDateFrom.value = wf.date_from || '';
        waDateTo.value = wf.date_to || '';
        waSortBy.value = wf.sort_by || 'export_date';
        waSortDir.value = wf.sort_dir === 'asc' ? 'asc' : 'desc';
        waPerPage.value = Number(wf.per_page || 25);
        waCsId.value = headerCsId || 'all';
    },
    { deep: true }
);

function applyWaFilters() {
    if (searchTimeout) {
        clearTimeout(searchTimeout);
        searchTimeout = null;
    }

    const targetRoute = props.waRouteName || 'cs-activity.index';
    const nextCsId = props.lockCsToSelf ? props.filters.cs_id : (waCsId.value || 'all');
    const csChanged = nextCsId !== props.filters.cs_id;
    const onlyProps = ['waLeads', 'waIgnoredLeads', 'waExports', 'waSummary', 'waFilters', 'waCsPhones', 'filters'];
    if (csChanged && targetRoute === 'cs-activity.index') {
        onlyProps.push('reports', 'summary');
    }

    const isDefaultSort = waSortBy.value === 'export_date' && waSortDir.value === 'desc';

    router.get(
        route(targetRoute),
        {
            start_date: props.filters.start_date,
            end_date: props.filters.end_date,
            cs_id: nextCsId,
            ...(targetRoute === 'cs-activity.index' ? { tab: 'whatsapp' } : {}),
            wa_id_status: waIdStatus.value !== 'all' ? waIdStatus.value : undefined,
            wa_cs_phone: waCsPhone.value !== 'all' ? waCsPhone.value : undefined,
            wa_source: waSource.value !== 'all' ? waSource.value : undefined,
            wa_date_from: waDateFrom.value || undefined,
            wa_date_to: waDateTo.value || undefined,
            wa_search: waSearch.value.trim() || undefined,
            wa_sort_by: !isDefaultSort ? waSortBy.value : undefined,
            wa_sort_dir: !isDefaultSort ? waSortDir.value : undefined,
            wa_per_page: waPerPage.value !== 25 ? waPerPage.value : undefined,
        },
        {
            only: onlyProps,
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                waFilteringBusy.value = true;
            },
            onFinish: () => {
                waFilteringBusy.value = false;
            },
        }
    );
}

function handleWaSearchInput(val: string) {
    waSearch.value = val;
    if (searchTimeout) clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => applyWaFilters(), 350);
}

function handleWaDateRangeApply(payload: { startDate: string; endDate: string }) {
    waDateFrom.value = payload.startDate || '';
    waDateTo.value = payload.endDate || '';
    applyWaFilters();
}

function handleWaSort(column: string) {
    if (waSortBy.value === column) {
        waSortDir.value = waSortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        waSortBy.value = column;
        waSortDir.value = column === 'export_date' ? 'desc' : 'asc';
    }
    applyWaFilters();
}

function handleWaPerPage(nextPerPage: number) {
    waPerPage.value = nextPerPage;
    applyWaFilters();
}

function resetWaFilters() {
    waIdStatus.value = 'all';
    waSearch.value = '';
    waCsPhone.value = 'all';
    waSource.value = 'all';
    waDateFrom.value = '';
    waDateTo.value = '';
    waSortBy.value = 'export_date';
    waSortDir.value = 'desc';
    waPerPage.value = 25;
    waCsId.value = 'all';
    applyWaFilters();
}

function syncLeadsToDailyReport() {
    if (!props.canManageWa || syncingReport.value) return;
    syncingReport.value = true;
    router.post(
        route('cs-activity.wa.sync-report'),
        {
            team_id: selectedTeamId.value,
            cs_user_id: selectedCsUserId.value,
            report_date: captureEndDate.value,
            count_mode: syncCountMode.value,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                notifyError(toFriendlyErrorMessage({ response: { data: { errors } } }, 'Gagal sinkronisasi ke Report Chat.'), 'Gagal Sinkron');
            },
            onFinish: () => {
                syncingReport.value = false;
            },
        }
    );
}
</script>

<template>
    <div class="space-y-5">
        <CsWaGuideCard :can-sync-report="canSyncReport" />

        <CsWaSummaryCards
            :session-status-meta="sessionStatusMeta"
            :status-hint-dot-class="statusHintDotClass"
            :cs-phone="liveSession.cs_phone"
            :wa-summary="waSummary"
            :filters="filters"
            :effective-start-date="waDateFrom || filters.start_date"
            :effective-end-date="waDateTo || filters.end_date"
        />

        <!-- Langkah 1 & Langkah 2 Side-by-Side -->
        <div v-if="canManageWa" class="grid grid-cols-1 xl:grid-cols-12 gap-5">
            <CsWaConnectionCard
                v-model:selected-team-id="selectedTeamId"
                v-model:selected-cs-user-id="selectedCsUserId"
                :teams="teams"
                :cs-options="csOptions"
                :selected-team="selectedTeam"
                :selected-cs-member="selectedCsMember"
                :lock-cs-to-self="lockCsToSelf"
                :bridge-reachable="bridgeReachable"
                :live-session="liveSession"
                :connect-busy="connectBusy"
                :polling-busy="pollingBusy"
                :disconnect-busy="disconnectBusy"
                @connect="connectWhatsapp"
                @refresh="refreshSessionStatus(false)"
                @disconnect="disconnectWhatsapp"
            />

            <!-- Langkah 2: Ambil Chat Teks & Analisis ID -->
            <div class="om-panel xl:col-span-7">
                <div class="om-panel-header border-l-4 border-l-indigo-600">
                    <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                        <FileText class="w-4 h-4 text-indigo-600" aria-hidden="true" />
                        2. Ambil Chat &amp; ID Pembeli
                    </h3>

                    <button
                        type="button"
                        @click="showAdvancedAi = !showAdvancedAi"
                        class="min-h-[40px] sm:min-h-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold transition cursor-pointer shrink-0"
                    >
                        <SlidersHorizontal class="w-3.5 h-3.5 text-slate-500" />
                        {{ showAdvancedAi ? 'Tutup Opsi AI' : 'Opsi AI' }}
                    </button>
                </div>

                <div class="p-4 sm:p-5 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Chat *</label>
                            <MetaDateRangePicker
                                v-model:start-date="captureStartDate"
                                v-model:end-date="captureEndDate"
                                :date-stats="liveSession.available_dates"
                                :show-date-stats-badge="sourceType === 'wa_bridge' && liveSession.status === 'connected'"
                                align="left"
                            />
                        </div>

                        <div v-if="liveSession.cs_phone" class="text-xs text-slate-500 sm:text-right pb-1 select-none">
                            No HP CS: <strong class="font-mono text-slate-800">{{ liveSession.cs_phone }}</strong>
                        </div>
                    </div>

                    <div v-show="showAdvancedAi" class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Mode Analisis</label>
                            <select v-model="analysisMode" class="w-full min-h-[42px] text-xs rounded-xl border-slate-300 py-2 font-semibold bg-white">
                                <option value="ai">9Router AI (Otomatis + Fallback)</option>
                                <option value="local">Parser Lokal Cepat (Tanpa AI)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Model AI (9Router)</label>
                            <select
                                v-model="selectedModel"
                                :disabled="analysisMode === 'local'"
                                class="w-full min-h-[42px] text-xs rounded-xl border-slate-300 py-2 bg-white disabled:bg-slate-100"
                            >
                                <option v-for="m in aiConfig.curated_models" :key="m.id" :value="m.id">
                                    {{ m.label }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <div v-if="fetchHistoryNotice && sourceType === 'wa_bridge'" class="rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-xs text-sky-900 font-medium">
                        {{ fetchHistoryNotice }}
                    </div>

                    <!-- Sumber Alternatif (.txt / Tempel Teks) agar pemula tidak bingung -->
                    <div v-if="showOtherSources || sourceType !== 'wa_bridge'" class="rounded-xl border border-slate-200 bg-slate-50/90 p-3.5 space-y-3">
                        <div class="inline-flex flex-wrap rounded-xl bg-white p-1 gap-1 border border-slate-200">
                            <button
                                type="button"
                                @click="sourceType = 'wa_bridge'"
                                class="min-h-[38px] inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="sourceType === 'wa_bridge' ? 'bg-indigo-600 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                            >
                                <Wifi class="w-3.5 h-3.5" /> Dari WA Terhubung
                            </button>
                            <button
                                type="button"
                                @click="sourceType = 'txt_upload'"
                                class="min-h-[38px] inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="sourceType === 'txt_upload' ? 'bg-indigo-600 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                            >
                                <Upload class="w-3.5 h-3.5" /> Upload File .txt
                            </button>
                            <button
                                type="button"
                                @click="sourceType = 'txt_paste'"
                                class="min-h-[38px] inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold transition cursor-pointer"
                                :class="sourceType === 'txt_paste' ? 'bg-indigo-600 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                            >
                                <ClipboardPaste class="w-3.5 h-3.5" /> Tempel Teks Chat
                            </button>
                        </div>

                        <div v-if="sourceType === 'wa_bridge'" class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                @click="downloadLiveTxtFromBridge"
                                :disabled="downloadingLiveTxt || !bridgeReachable || liveSession.status !== 'connected'"
                                class="min-h-[40px] inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 disabled:opacity-40 text-slate-700 text-xs font-bold transition cursor-pointer"
                            >
                                <Loader2 v-if="downloadingLiveTxt" class="w-3.5 h-3.5 animate-spin" />
                                <Download v-else class="w-3.5 h-3.5" />
                                {{ downloadingLiveTxt ? 'Menyiapkan Chat Mentah...' : 'Unduh Chat Mentah (.txt)' }}
                            </button>
                        </div>

                        <div v-else-if="sourceType === 'txt_upload'" class="rounded-xl border border-dashed border-slate-300 bg-white p-3.5 space-y-2">
                            <label class="block text-xs font-bold text-slate-700">Pilih File .txt Export Chat WhatsApp</label>
                            <input
                                type="file"
                                accept=".txt,text/plain"
                                @change="handleFileSelect"
                                class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-600 file:text-white hover:file:bg-indigo-700 file:cursor-pointer"
                            />
                        </div>

                        <div v-else class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700">Tempel Teks Chat</label>
                            <textarea
                                v-model="pasteRawText"
                                rows="5"
                                placeholder="Contoh:&#10;=== CHAT #1 ===&#10;CUSTOMER_PHONE: 6281311112222&#10;[09:15] Customer: 8900 Halo kak mau pesan DVN"
                                class="w-full text-xs font-mono rounded-xl border-slate-300 bg-white"
                            ></textarea>
                        </div>
                    </div>

                    <div v-if="analyzeError" class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700 font-semibold">
                        {{ analyzeError }}
                    </div>

                    <!-- Primary Action Bar -->
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 pt-2 border-t border-slate-200">
                        <button
                            v-if="sourceType === 'wa_bridge'"
                            type="button"
                            @click="fetchOlderWaHistory"
                            :disabled="fetchHistoryBusy || !bridgeReachable || liveSession.status !== 'connected'"
                            class="min-h-[44px] inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-sky-50 border border-sky-200 hover:bg-sky-100 disabled:opacity-40 text-sky-800 text-xs font-bold transition cursor-pointer"
                        >
                            <RefreshCw class="w-4 h-4" :class="fetchHistoryBusy ? 'animate-spin' : ''" />
                            {{ fetchHistoryBusy ? 'Menarik Chat...' : `Tarik Riwayat (${captureRangeLabel})` }}
                        </button>
                        <div v-else></div>

                        <button
                            type="button"
                            :disabled="analyzingBusy"
                            @click="runExportAndAnalyze"
                            class="min-h-[44px] inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-extrabold shadow-sm transition cursor-pointer"
                        >
                            <Loader2 v-if="analyzingBusy" class="w-4 h-4 animate-spin" />
                            <Zap v-else-if="analysisMode === 'local'" class="w-4 h-4" aria-hidden="true" />
                            <FileText v-else class="w-4 h-4" aria-hidden="true" />
                            {{ analyzingBusy ? 'Sedang Menyaring Chat...' : 'Ambil & Analisis ID Chat' }}
                        </button>
                    </div>

                    <div class="pt-0.5">
                        <button
                            type="button"
                            @click="showOtherSources = !showOtherSources"
                            class="min-h-[36px] inline-flex items-center gap-1 text-xs font-semibold text-slate-500 hover:text-indigo-700 cursor-pointer"
                        >
                            <ChevronUp v-if="showOtherSources || sourceType !== 'wa_bridge'" class="w-3.5 h-3.5" />
                            <ChevronDown v-else class="w-3.5 h-3.5" />
                            <span>{{ showOtherSources || sourceType !== 'wa_bridge' ? 'Tutup Sumber Lain' : 'Opsi Sumber Lain (Upload .txt, Tempel Teks & Unduh Mentah)' }}</span>
                        </button>
                    </div>

                    <div v-if="lastAnalyzeResult" class="rounded-xl border border-emerald-300 bg-emerald-50/70 p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="text-xs font-extrabold text-emerald-900 flex items-center gap-1.5">
                                <CheckCircle2 class="w-4 h-4 text-emerald-600" />
                                Selesai Dianalisis ({{ formatDate(lastAnalyzeResult.export_date) }})
                            </div>
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="showTxtPreview = !showTxtPreview"
                                    class="px-3 py-1 rounded-lg bg-white border-2 border-emerald-300 text-emerald-800 text-[11px] font-bold hover:bg-emerald-100 shadow-2xs cursor-pointer"
                                >
                                    {{ showTxtPreview ? 'Tutup Preview' : 'Lihat Preview .txt' }}
                                </button>
                                <a
                                    :href="lastAnalyzeResult.download_txt_url"
                                    class="inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-emerald-700 text-white text-[11px] font-bold hover:bg-emerald-800 shadow-xs"
                                >
                                    <Download class="w-3 h-3" /> Download Hasil ID (.txt)
                                </a>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px] select-none">
                            <div class="rounded-lg bg-white border border-emerald-200/80 px-2.5 py-1.5">
                                <span class="text-slate-500 block">Total Chat</span>
                                <strong class="font-mono text-slate-900 text-xs">{{ lastAnalyzeResult.total_chats_in_txt }}</strong>
                            </div>
                            <div class="rounded-lg bg-white border border-emerald-200/80 px-2.5 py-1.5">
                                <span class="text-slate-500 block">ID Valid (Terbaru)</span>
                                <strong class="font-mono text-indigo-700 text-xs">{{ lastAnalyzeResult.matched_id_count }}</strong>
                            </div>
                            <div class="rounded-lg bg-white border border-emerald-200/80 px-2.5 py-1.5">
                                <span class="text-slate-500 block">Diabaikan</span>
                                <strong class="font-mono text-amber-700 text-xs">{{ lastAnalyzeResult.unmatched_count }}</strong>
                            </div>
                            <div class="rounded-lg bg-white border border-emerald-200/80 px-2.5 py-1.5">
                                <span class="text-slate-500 block">No HP CS</span>
                                <strong class="font-mono text-emerald-700 text-xs">{{ lastAnalyzeResult.cs_phone || '-' }}</strong>
                            </div>
                        </div>

                        <div v-if="lastAnalyzeResult.ai_error" class="text-[11px] text-amber-800 bg-amber-100/80 rounded-lg px-2.5 py-1.5">
                            Catatan AI: {{ lastAnalyzeResult.ai_error }}
                        </div>

                        <pre
                            v-if="showTxtPreview"
                            class="max-h-56 overflow-auto rounded-lg bg-slate-900 text-slate-100 p-3 text-[11px] font-mono whitespace-pre-wrap"
                        >{{ lastAnalyzeResult.clean_txt_preview || '(Tidak ada ID valid ditemukan)' }}</pre>
                    </div>
                </div>
            </div>
        </div>

        <CsWaGoogleContactsCard
            :selected-team-id="selectedTeamId"
            :selected-cs-user-id="selectedCsUserId"
            :selected-cs-name="selectedCsMember?.name || 'CS'"
            :capture-start-date="captureStartDate"
            :capture-end-date="captureEndDate"
            :wa-connected="liveSession.status === 'connected'"
            :bridge-reachable="bridgeReachable"
            :can-manage-wa="canManageWa"
            :wa-route-name="waRouteName"
            :google-contacts-config="waGoogleContacts || { configured: false, accounts: {}, recentItems: [] }"
        />

        <CsWaLeadsHistorySection
            v-model:wa-id-status="waIdStatus"
            v-model:wa-cs-phone="waCsPhone"
            v-model:wa-source="waSource"
            v-model:wa-cs-id="waCsId"
            v-model:sync-count-mode="syncCountMode"
            :wa-search="waSearch"
            :wa-date-from="waDateFrom"
            :wa-date-to="waDateTo"
            :wa-sort-by="waSortBy"
            :wa-sort-dir="waSortDir"
            :wa-leads="waLeads"
            :wa-ignored-leads="waIgnoredLeads || []"
            :wa-exports="waExports"
            :wa-cs-phones="waCsPhones || []"
            :cs-list="csList"
            :lock-cs-to-self="lockCsToSelf"
            :filters="filters"
            :filtering-busy="waFilteringBusy"
            :syncing-report="syncingReport"
            :capture-end-date="captureEndDate"
            :current-user-id="currentUserId"
            :is-manager="isManager"
            :can-manage-wa="canManageWa"
            :can-sync-report="canSyncReport"
            @update:wa-search="handleWaSearchInput"
            @apply-date-range="handleWaDateRangeApply"
            @sort="handleWaSort"
            @per-page="handleWaPerPage"
            @reset="resetWaFilters"
            @filter="applyWaFilters"
            @sync="syncLeadsToDailyReport"
        />
    </div>
</template>
